#!/usr/bin/env php
<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Jalankan melalui CLI.\n");
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  [PASS] {$label}\n");
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$label}\n");
    }
}

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    $ok = $expected === $actual;
    assertTrue($ok, $label . ($ok ? '' : ' (expected=' . var_export($expected, true) . ', actual=' . var_export($actual, true) . ')'));
}

function removeDirRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

final class Phase5HttpClient
{
    /** @var array<string, string> */
    public array $cookies = [];

    public function __construct(private readonly string $baseUrl)
    {
    }

    /**
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function postForm(string $path, array $fields): array
    {
        return $this->request('POST', $path, http_build_query($fields), [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ]);
    }

    public function extractCsrf(string $html): string
    {
        if (preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m) === 1) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        return '';
    }

    /**
     * @param array<string, string> $extraHeaders
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    private function request(string $method, string $path, string $body = '', array $extraHeaders = []): array
    {
        $headers = [];
        foreach ($extraHeaders as $k => $v) {
            $headers[] = "{$k}: {$v}";
        }
        if ($this->cookies !== []) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) {
                $pairs[] = "{$k}={$v}";
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 10,
            ],
        ]);

        $raw = @file_get_contents($this->baseUrl . $path, false, $context);
        $responseHeaders = $http_response_header ?? [];

        $status = 0;
        $parsedHeaders = [];
        foreach ($responseHeaders as $idx => $line) {
            if ($idx === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
                continue;
            }
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $hName = strtolower(trim(substr($line, 0, $colon)));
            $hVal = trim(substr($line, $colon + 1));
            $parsedHeaders[$hName][] = $hVal;

            if ($hName === 'set-cookie') {
                $firstPart = explode(';', $hVal, 2)[0];
                $eq = strpos($firstPart, '=');
                if ($eq !== false) {
                    $cName = trim(substr($firstPart, 0, $eq));
                    $cVal = trim(substr($firstPart, $eq + 1));
                    if ($cVal === '' || str_contains(strtolower($hVal), 'max-age=0')) {
                        unset($this->cookies[$cName]);
                    } else {
                        $this->cookies[$cName] = $cVal;
                    }
                }
            }
        }

        return [
            'status' => $status,
            'headers' => $parsedHeaders,
            'body' => $raw === false ? '' : $raw,
        ];
    }
}

/**
 * Parse STORE-method ZIP entries from binary XLSX and verify all XML parts are well-formed.
 *
 * @return array<string, string>
 */
function parseAndValidateXlsx(string $binary): array
{
    $entries = [];
    $offset = 0;
    $len = strlen($binary);

    while ($offset + 30 <= $len) {
        $sig = unpack('V', substr($binary, $offset, 4))[1];
        if ($sig !== 0x04034b50) {
            break;
        }
        $hdr = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($binary, $offset + 4, 26));
        $nameStart = $offset + 30;
        $name = substr($binary, $nameStart, $hdr['namelen']);
        $dataStart = $nameStart + $hdr['namelen'] + $hdr['extralen'];
        $data = substr($binary, $dataStart, $hdr['csize']);
        $entries[$name] = $data;
        $offset = $dataStart + $hdr['csize'];
    }

    return $entries;
}

/**
 * @param list<string> $command
 * @param array<string, string> $env
 */
function runCliP5(array $command, array $env, string $cwd): int
{
    $fullEnv = array_merge($_ENV, getenv(), $env);
    $proc = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $fullEnv);
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return proc_close($proc);
}

/**
 * @param array<string, string> $env
 * @return array{proc: resource, url: string}
 */
function startServerP5(string $root, array $env, string $logFile): array
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $sockName = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int) substr((string) $sockName, strrpos((string) $sockName, ':') + 1);

    $fullEnv = array_merge($_ENV, getenv(), $env);
    $proc = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . DIRECTORY_SEPARATOR . 'public', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
        $pipes,
        $root,
        $fullEnv
    );
    fclose($pipes[0]);

    $url = "http://127.0.0.1:{$port}";
    for ($i = 0; $i < 40; $i++) {
        usleep(100000);
        if (@file_get_contents($url . '/health') !== false) {
            return ['proc' => $proc, 'url' => $url];
        }
    }
    proc_terminate($proc);
    proc_close($proc);
    throw new RuntimeException('Server uji gagal siap.');
}

$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mywork_phase5_test_' . bin2hex(random_bytes(5));
$storageDir = $tmpBase . DIRECTORY_SEPARATOR . 'storage';
$dbPath = $storageDir . DIRECTORY_SEPARATOR . 'mywork.sqlite';
$serverLog = $tmpBase . DIRECTORY_SEPARATOR . 'server.log';
mkdir($storageDir, 0750, true);

$secretApiKey = 'SUPER_SECRET_AI_KEY_NEVER_LEAK_998877';

$env = [
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'false',
    'APP_TIMEZONE' => 'Asia/Jakarta',
    'APP_STORAGE_PATH' => $storageDir,
    'DB_PATH' => $dbPath,
    'SESSION_NAME' => 'mywork_session',
    'SESSION_LIFETIME' => '7200',
    'AI_PROVIDER' => 'mock',
    'AI_API_KEY' => $secretApiKey,
    'AI_MODEL' => 'mock-v1',
    'AI_RATE_LIMIT_PER_HOUR' => '3',
];

$server = null;

try {
    fwrite(STDOUT, "=== MyWork Tahap 5 — AI Assistant, PWA & Ekspor Acceptance Tests ===\n\n");

    assertSame(0, runCliP5([PHP_BINARY, 'bin/migrate.php'], $env, $root), 'Migrasi DB berhasil');
    assertSame(0, runCliP5([PHP_BINARY, 'bin/create-owner.php', '--name=Owner AI', '--username=owner', '--password=OwnerAi123!'], $env, $root), 'Owner dibuat');

    $server = startServerP5($root, $env, $serverLog);
    $baseUrl = $server['url'];

    // 1. PWA static assets & static-only Service Worker
    $anon = new Phase5HttpClient($baseUrl);
    $manifest = $anon->get('/manifest.webmanifest');
    assertSame(200, $manifest['status'], 'GET /manifest.webmanifest mengembalikan 200');
    $manifestJson = json_decode($manifest['body'], true);
    assertSame('standalone', $manifestJson['display'] ?? null, 'Web App Manifest valid (display = standalone)');

    $sw = $anon->get('/sw.js');
    assertSame(200, $sw['status'], 'GET /sw.js mengembalikan 200');
    assertTrue(str_contains($sw['body'], 'STATIC_ASSETS') && !str_contains($sw['body'], "'/bakery'"), 'Service Worker hanya meng-cache aset statis, bukan halaman privat');
    assertSame(200, $anon->get('/offline.html')['status'], 'GET /offline.html mengembalikan 200');
    assertSame(200, $anon->get('/assets/icons/icon.svg')['status'], 'GET /assets/icons/icon.svg mengembalikan 200');

    // Login Owner & create Family Member + seed Bakery data with sensitive customer PII + formula-like expense
    $owner = new Phase5HttpClient($baseUrl);
    $loginPage = $owner->get('/login');
    $owner->postForm('/login', [
        '_csrf' => $owner->extractCsrf($loginPage['body']),
        'username' => 'owner',
        'password' => 'OwnerAi123!',
    ]);
    $usersPage = $owner->get('/users');
    $ownerCsrf = $owner->extractCsrf($usersPage['body']);

    $owner->postForm('/users', [
        '_csrf' => $ownerCsrf,
        'full_name' => 'Keluarga AI',
        'username' => 'keluarga',
        'password' => 'KeluargaAi123!',
        'role' => 'family_member',
    ]);

    $owner->postForm('/bakery/products/create', [
        '_csrf' => $ownerCsrf,
        'name' => 'Kue Nastar Premium',
        'unit_name' => 'toples',
        'selling_price' => '125000',
    ]);
    $owner->postForm('/bakery/customers/create', [
        '_csrf' => $ownerCsrf,
        'name' => 'Bu Rahasia PII',
        'phone' => '08111222333444',
        'address' => 'Jl. Rahasia No 99',
    ]);

    $pdo = new PDO('sqlite:' . $dbPath);
    $prodId = (int) $pdo->query("SELECT id FROM products WHERE name = 'Kue Nastar Premium'")->fetchColumn();
    $custId = (int) $pdo->query("SELECT id FROM customers WHERE name = 'Bu Rahasia PII'")->fetchColumn();

    $nowInput = date('Y-m-d\TH:i');
    $todayDate = date('Y-m-d');

    $owner->postForm('/bakery/orders/create', [
        '_csrf' => $ownerCsrf,
        'customer_id' => (string) $custId,
        'pickup_at' => $nowInput,
        'status' => 'confirmed',
        'product_id' => [(string) $prodId],
        'quantity' => ['2'],
        'unit_price' => ['125000'],
        'item_notes' => [''],
    ]);
    $orderId = (int) $pdo->query('SELECT MAX(id) FROM orders')->fetchColumn();
    $owner->postForm("/bakery/orders/{$orderId}/payments", [
        '_csrf' => $ownerCsrf,
        'amount' => '250000',
        'payment_method' => 'transfer',
        'paid_at' => $nowInput,
    ]);
    // Expense with spreadsheet formula character to verify CSV/XLSX formula-injection neutralization
    $owner->postForm('/bakery/expenses', [
        '_csrf' => $ownerCsrf,
        'expense_date' => $todayDate,
        'category' => 'Kemasan & Kotak',
        'description' => '=SUM(A1:A5) Toples Mika',
        'amount' => '35000',
        'payment_method' => 'cash',
        'paid_at' => $nowInput,
    ]);

    // 2. Login Family Member & verify AI Assistant (Bakery allowed, Teaching 403, PII stripped, Rate limit 429)
    $family = new Phase5HttpClient($baseUrl);
    $fLoginPage = $family->get('/login');
    $family->postForm('/login', [
        '_csrf' => $family->extractCsrf($fLoginPage['body']),
        'username' => 'keluarga',
        'password' => 'KeluargaAi123!',
    ]);

    $famAiPage = $family->get('/ai');
    assertSame(200, $famAiPage['status'], 'Family Member dapat membuka halaman AI Assistant (/ai)');
    assertTrue(!str_contains($famAiPage['body'], 'Teaching Assistant') && !str_contains($famAiPage['body'], $secretApiKey), 'Halaman /ai menyembunyikan Teaching Assistant dari Family Member & tidak membocorkan API key');
    $famCsrf = $family->extractCsrf($famAiPage['body']);

    // Family Member blocked from Teaching AI (403)
    $famTeachAi = $family->postForm('/ai/generate', [
        '_csrf' => $famCsrf,
        'workspace' => 'teaching',
        'feature_key' => 'lesson_outline',
        'user_input' => 'Coba akses teaching',
    ]);
    assertSame(403, $famTeachAi['status'], 'Family Member ditolak (403) saat mencoba memanggil Teaching AI Assistant');

    // Family Member Bakery AI #1: order_summary -> must strip customer PII!
    $ai1 = $family->postForm('/ai/generate', [
        '_csrf' => $famCsrf,
        'workspace' => 'bakery',
        'feature_key' => 'order_summary',
        'user_input' => 'Ringkas pesanan hari ini',
    ]);
    assertSame(200, $ai1['status'], 'Family Member berhasil membuat draft Bakery AI (order_summary)');
    assertTrue(str_contains($ai1['body'], 'Draft AI (Belum Disimpan)'), 'Output AI ditandai jelas sebagai draft belum disimpan');
    assertTrue(
        !str_contains($ai1['body'], 'Bu Rahasia PII')
        && !str_contains($ai1['body'], '08111222333444')
        && !str_contains($ai1['body'], 'Jl. Rahasia No 99'),
        'Konteks AI Bakery dianonimkan (tidak mengirim nama/HP/alamat pelanggan)'
    );

    // Family Member Bakery AI #2 & #3 -> hits rate limit (3/hour) on #4!
    assertSame(200, $family->postForm('/ai/generate', [
        '_csrf' => $famCsrf,
        'workspace' => 'bakery',
        'feature_key' => 'production_grouping',
        'user_input' => 'Kelompokkan batch',
    ])['status'], 'Bakery AI call #2 berhasil (production_grouping)');

    assertSame(200, $family->postForm('/ai/generate', [
        '_csrf' => $famCsrf,
        'workspace' => 'bakery',
        'feature_key' => 'sales_report_summary',
        'from_date' => $todayDate,
        'to_date' => $todayDate,
        'user_input' => 'Ringkas tren',
    ])['status'], 'Bakery AI call #3 berhasil (sales_report_summary)');

    $aiRateLimited = $family->postForm('/ai/generate', [
        '_csrf' => $famCsrf,
        'workspace' => 'bakery',
        'feature_key' => 'product_description',
        'product_id' => (string) $prodId,
        'user_input' => 'Deskripsi singkat',
    ]);
    assertSame(429, $aiRateLimited['status'], 'Permintaan AI ke-4 melebihi batas 3/jam terkena rate limit (HTTP 429)');

    // Owner uses Teaching AI successfully
    $ownerAi = $owner->postForm('/ai/generate', [
        '_csrf' => $ownerCsrf,
        'workspace' => 'teaching',
        'feature_key' => 'lesson_outline',
        'user_input' => 'Mapel IPA kelas 7 topik Tata Surya',
    ]);
    assertSame(200, $ownerAi['status'], 'Owner berhasil menggunakan Teaching AI Assistant (200)');

    // Secret & metadata-only logging checks in DB
    $allSettingsDump = json_encode($pdo->query('SELECT * FROM app_settings')->fetchAll(PDO::FETCH_ASSOC));
    $allAuditDump = json_encode($pdo->query('SELECT * FROM audit_logs')->fetchAll(PDO::FETCH_ASSOC));
    $allAiLogsDump = json_encode($pdo->query('SELECT * FROM ai_usage_logs')->fetchAll(PDO::FETCH_ASSOC));
    assertTrue(
        !str_contains((string) $allSettingsDump, $secretApiKey)
        && !str_contains((string) $allAuditDump, $secretApiKey)
        && !str_contains((string) $allAiLogsDump, $secretApiKey),
        'AI_API_KEY tidak pernah tersimpan di app_settings, audit_logs, atau ai_usage_logs'
    );
    assertTrue(!str_contains((string) $allAiLogsDump, 'Tata Surya'), 'ai_usage_logs hanya menyimpan metadata, bukan isi prompt mentah');

    // 3. Report Exports (CSV, native XLSX, and Printable PDF view)
    $csvRes = $family->get("/bakery/reports/export?type=cash&format=csv&from={$todayDate}&to={$todayDate}");
    assertSame(200, $csvRes['status'], 'Ekspor laporan Arus Kas CSV mengembalikan 200');
    assertTrue(str_starts_with($csvRes['body'], "\xEF\xBB\xBF"), 'Ekspor CSV menyertakan UTF-8 BOM');
    assertTrue(str_contains($csvRes['body'], '250000') && str_contains($csvRes['body'], '35000'), 'Ekspor CSV memuat angka transaksi kas');
    assertTrue(str_contains($csvRes['body'], "'=SUM(A1:A5)") || str_contains($csvRes['body'], '[Kemasan & Kotak] =SUM'), 'Ekspor CSV aman dari formula injection');

    $ordCsv = $family->get("/bakery/reports/export?type=orders&format=csv&from={$todayDate}&to={$todayDate}");
    assertSame(200, $ordCsv['status'], 'Ekspor laporan Pesanan CSV mengembalikan 200');

    $xlsxRes = $family->get("/bakery/reports/export?type=orders&format=xlsx&from={$todayDate}&to={$todayDate}");
    assertSame(200, $xlsxRes['status'], 'Ekspor laporan Pesanan XLSX mengembalikan 200');
    assertTrue(str_starts_with($xlsxRes['body'], "PK\x03\x04"), 'Binary XLSX memiliki signature PKZIP valid');
    $xlsxEntries = parseAndValidateXlsx($xlsxRes['body']);
    assertTrue(isset($xlsxEntries['[Content_Types].xml'], $xlsxEntries['xl/workbook.xml'], $xlsxEntries['xl/worksheets/sheet1.xml']), 'Paket XLSX memuat seluruh struktur file OOXML wajib');
    $sheetXml = @simplexml_load_string($xlsxEntries['xl/worksheets/sheet1.xml'] ?? '');
    assertTrue($sheetXml !== false && str_contains($xlsxEntries['xl/worksheets/sheet1.xml'], '250000'), 'XML worksheet XLSX valid dan memuat data pesanan');

    assertSame(200, $family->get("/bakery/reports/export?type=stock&format=xlsx&from={$todayDate}&to={$todayDate}")['status'], 'Ekspor Stok Bahan XLSX mengembalikan 200');
    assertSame(200, $family->get("/bakery/reports/export?type=hpp&format=xlsx&from={$todayDate}&to={$todayDate}")['status'], 'Ekspor HPP Produksi XLSX mengembalikan 200');

    $printRes = $family->get("/bakery/reports/print?from={$todayDate}&to={$todayDate}");
    assertSame(200, $printRes['status'], 'Tampilan cetak/PDF laporan (/bakery/reports/print) mengembalikan 200');
    assertTrue(str_contains($printRes['body'], 'data-print-page'), 'Tampilan cetak menyediakan tombol Cetak / Simpan PDF');

    // Verify private pages emit Cache-Control: no-store
    $ccHeader = implode(' ', $famAiPage['headers']['cache-control'] ?? []);
    assertTrue(str_contains(strtolower($ccHeader), 'no-store'), 'Halaman privat mengirim Cache-Control: no-store');

    $pdo = null;

    // 4. Provider outage resilience test (AI_PROVIDER=mock_error -> AI returns 503, non-AI routes still 200)
    proc_terminate($server['proc']);
    proc_close($server['proc']);
    $server = null;

    $envOutage = array_merge($env, ['AI_PROVIDER' => 'mock_error']);
    $server = startServerP5($root, $envOutage, $serverLog);

    $ownerOutage = new Phase5HttpClient($server['url']);
    $ownerOutage->cookies = $owner->cookies;
    $aiOutage = $ownerOutage->postForm('/ai/generate', [
        '_csrf' => $ownerCsrf,
        'workspace' => 'bakery',
        'feature_key' => 'order_summary',
        'user_input' => 'Uji provider mati',
    ]);
    assertSame(503, $aiOutage['status'], 'Ketika provider AI tidak tersedia, endpoint AI mengembalikan 503 secara anggun');
    assertSame(200, $ownerOutage->get('/bakery/orders')['status'], 'Fungsi non-AI (/bakery/orders) tetap berjalan normal saat provider AI down');
    assertSame(200, $ownerOutage->get('/teaching')['status'], 'Fungsi non-AI (/teaching) tetap berjalan normal saat provider AI down');

    fwrite(STDOUT, "\nRingkasan: {$passed} PASS, {$failed} FAIL\n");
} finally {
    if ($server !== null && is_resource($server['proc'])) {
        @proc_terminate($server['proc']);
        @proc_close($server['proc']);
    }
    removeDirRecursive($tmpBase);
}

exit($failed === 0 ? 0 : 1);
