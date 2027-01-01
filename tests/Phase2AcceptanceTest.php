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

final class Phase2HttpClient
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
 * @param list<string> $command
 * @param array<string, string> $env
 */
function runCliCmd(array $command, array $env, string $cwd): int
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

$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mywork_phase2_test_' . bin2hex(random_bytes(5));
$storageDir = $tmpBase . DIRECTORY_SEPARATOR . 'storage';
$dbPath = $storageDir . DIRECTORY_SEPARATOR . 'mywork.sqlite';
$serverLog = $tmpBase . DIRECTORY_SEPARATOR . 'server.log';
mkdir($storageDir, 0750, true);

$env = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_TIMEZONE' => 'Asia/Jakarta',
    'APP_STORAGE_PATH' => $storageDir,
    'DB_PATH' => $dbPath,
    'SESSION_NAME' => 'mywork_session',
    'SESSION_LIFETIME' => '7200',
];

$serverProc = null;

try {
    fwrite(STDOUT, "=== MyWork Tahap 2 — Bakery Core Acceptance Tests ===\n\n");

    assertSame(0, runCliCmd([PHP_BINARY, 'bin/migrate.php'], $env, $root), 'Migrasi DB berhasil');
    assertSame(0, runCliCmd([PHP_BINARY, 'bin/create-owner.php', '--name=Owner Bakery', '--username=owner', '--password=OwnerPass123!'], $env, $root), 'Owner dibuat');

    // Start ephemeral test server
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $sockName = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int) substr((string) $sockName, strrpos((string) $sockName, ':') + 1);

    $fullEnv = array_merge($_ENV, getenv(), $env);
    $serverProc = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . DIRECTORY_SEPARATOR . 'public', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
        $pipes,
        $root,
        $fullEnv
    );
    fclose($pipes[0]);

    $baseUrl = "http://127.0.0.1:{$port}";
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        usleep(100000);
        if (@file_get_contents($baseUrl . '/health') !== false) {
            $ready = true;
            break;
        }
    }
    assertTrue($ready, 'Server uji lokal siap menerima permintaan');

    // Login Owner
    $owner = new Phase2HttpClient($baseUrl);
    $loginPage = $owner->get('/login');
    $owner->postForm('/login', [
        '_csrf' => $owner->extractCsrf($loginPage['body']),
        'username' => 'owner',
        'password' => 'OwnerPass123!',
    ]);
    $usersPage = $owner->get('/users');
    $ownerCsrf = $owner->extractCsrf($usersPage['body']);

    // Owner creates Family Member
    $owner->postForm('/users', [
        '_csrf' => $ownerCsrf,
        'full_name' => 'Keluarga Bakery',
        'username' => 'keluarga',
        'password' => 'KeluargaPass123!',
        'role' => 'family_member',
    ]);

    // Owner creates Category, 2 Products, and 1 Customer
    $catRes = $owner->postForm('/bakery/categories', [
        '_csrf' => $ownerCsrf,
        'category_name' => 'Cake & Brownies',
        'category_description' => 'Kue panggang spesial',
    ]);
    assertSame(302, $catRes['status'], 'Owner membuat kategori produk');

    $pdo = new PDO('sqlite:' . $dbPath);
    $catId = (int) $pdo->query("SELECT id FROM product_categories WHERE name = 'Cake & Brownies'")->fetchColumn();

    $p1Res = $owner->postForm('/bakery/products/create', [
        '_csrf' => $ownerCsrf,
        'name' => 'Brownies Fudgy',
        'sku' => 'BRW-01',
        'category_id' => (string) $catId,
        'unit_name' => 'loyang',
        'selling_price' => '85000',
        'description' => 'Brownies cokelat panggang',
    ]);
    assertSame(302, $p1Res['status'], 'Produk 1 (Brownies Fudgy Rp 85.000) berhasil dibuat');

    $p2Res = $owner->postForm('/bakery/products/create', [
        '_csrf' => $ownerCsrf,
        'name' => 'Cake Ulang Tahun 20cm',
        'sku' => 'CAK-20',
        'category_id' => (string) $catId,
        'unit_name' => 'pcs',
        'selling_price' => '200000',
    ]);
    assertSame(302, $p2Res['status'], 'Produk 2 (Cake Rp 200.000) berhasil dibuat');

    $c1Res = $owner->postForm('/bakery/customers/create', [
        '_csrf' => $ownerCsrf,
        'name' => 'Bu Sari',
        'phone' => '08123456789',
        'notes' => 'Suka kurang manis',
    ]);
    assertSame(302, $c1Res['status'], 'Pelanggan Bu Sari berhasil dibuat');

    $prod1Id = (int) $pdo->query("SELECT id FROM products WHERE sku = 'BRW-01'")->fetchColumn();
    $prod2Id = (int) $pdo->query("SELECT id FROM products WHERE sku = 'CAK-20'")->fetchColumn();
    $cust1Id = (int) $pdo->query("SELECT id FROM customers WHERE name = 'Bu Sari'")->fetchColumn();

    // Login Family Member
    $family = new Phase2HttpClient($baseUrl);
    $fLoginPage = $family->get('/login');
    $family->postForm('/login', [
        '_csrf' => $family->extractCsrf($fLoginPage['body']),
        'username' => 'keluarga',
        'password' => 'KeluargaPass123!',
    ]);

    // Verify Family Member still blocked from Teaching (403) but allowed on Bakery (200)
    assertSame(403, $family->get('/teaching')['status'], 'Family Member tetap ditolak (403) di /teaching');
    $famBakery = $family->get('/bakery');
    assertSame(200, $famBakery['status'], 'Family Member dapat membuka Ringkasan Bakery (/bakery)');
    $famCsrf = $family->extractCsrf($famBakery['body']);

    // CSRF protection check on Bakery mutation
    assertSame(403, $family->postForm('/bakery/customers/create', ['name' => 'Tanpa CSRF'])['status'], 'POST Bakery tanpa CSRF ditolak (403)');

    // Family Member creates Draft Order with fractional qty (1.5 loyang Brownies + 1 pcs Cake = 127.500 + 200.000 = 327.500)
    $ordCreate = $family->postForm('/bakery/orders/create', [
        '_csrf' => $famCsrf,
        'customer_id' => (string) $cust1Id,
        'pickup_at' => '2027-02-10T10:00',
        'status' => 'draft',
        'notes' => 'Ambil pagi hari',
        'product_id' => [(string) $prod1Id, (string) $prod2Id],
        'quantity' => ['1.5', '1'],
        'unit_price' => ['', ''], // empty -> server pulls catalog selling_price
        'item_notes' => ['Potong 16', 'Ucapan Selamat Ulang Tahun'],
    ]);
    assertSame(302, $ordCreate['status'], 'Family Member berhasil membuat Draft pesanan (302)');

    $order1 = $pdo->query('SELECT * FROM orders ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $order1Id = (int) $order1['id'];
    assertTrue(str_starts_with((string) $order1['order_no'], 'ORD-'), 'Nomor pesanan otomatis unik terbentuk (' . $order1['order_no'] . ')');
    assertSame('draft', $order1['status'], 'Status awal pesanan = draft');

    $order1Total = (int) $pdo->query("SELECT SUM(line_total) FROM order_items WHERE order_id = {$order1Id}")->fetchColumn();
    $browniesQtyMilli = (int) $pdo->query("SELECT quantity_milli FROM order_items WHERE order_id = {$order1Id} AND product_id = {$prod1Id}")->fetchColumn();
    assertSame(1500, $browniesQtyMilli, 'Kuantitas 1.5 tersimpan sebagai fixed-point integer quantity_milli = 1500');
    assertSame(327500, $order1Total, 'Server menghitung total pesanan akurat = Rp 327.500');
    assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM production_tasks WHERE order_id = {$order1Id}")->fetchColumn(), 'Draft belum membuat pekerjaan produksi');

    // Cross-account collaboration: Owner sees the order immediately
    $ownerOrders = $owner->get('/bakery/orders');
    assertTrue(str_contains($ownerOrders['body'], (string) $order1['order_no']), 'Owner langsung melihat pesanan yang dibuat Family Member');

    // Catalog immutability test: Owner edits product name & selling_price
    $owner->postForm("/bakery/products/{$prod1Id}/edit", [
        '_csrf' => $ownerCsrf,
        'name' => 'Brownies Premium Baru',
        'sku' => 'BRW-01',
        'category_id' => (string) $catId,
        'unit_name' => 'box',
        'selling_price' => '120000',
    ]);

    $snapRow = $pdo->query("SELECT product_name_snapshot, unit_name_snapshot, unit_price, line_total FROM order_items WHERE order_id = {$order1Id} AND product_id = {$prod1Id}")->fetch(PDO::FETCH_ASSOC);
    assertSame('Brownies Fudgy', $snapRow['product_name_snapshot'], 'Perubahan katalog tidak mengubah snapshot nama produk pada pesanan lama');
    assertSame('loyang', $snapRow['unit_name_snapshot'], 'Perubahan katalog tidak mengubah snapshot satuan pada pesanan lama');
    assertSame(85000, (int) $snapRow['unit_price'], 'Perubahan katalog tidak mengubah snapshot harga satuan pada pesanan lama');
    assertSame(127500, (int) $snapRow['line_total'], 'Perubahan katalog tidak mengubah subtotal pesanan lama');

    // Confirm order -> auto-creates 2 production tasks
    $confRes = $owner->postForm("/bakery/orders/{$order1Id}/status", [
        '_csrf' => $ownerCsrf,
        'status' => 'confirmed',
    ]);
    assertSame(302, $confRes['status'], 'Konfirmasi pesanan berhasil');
    $prodTasks = $pdo->query("SELECT * FROM production_tasks WHERE order_id = {$order1Id} ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    assertSame(2, count($prodTasks), 'Konfirmasi pesanan otomatis membuat 2 pekerjaan produksi (1 per item)');
    assertSame('queued', $prodTasks[0]['status'], 'Status awal produksi = queued');

    // Payments: DP Rp 150.000
    $dpRes = $family->postForm("/bakery/orders/{$order1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '150000',
        'payment_method' => 'transfer',
        'paid_at' => '2027-02-05T11:00',
        'reference_note' => 'DP Transfer BCA',
    ]);
    assertSame(302, $dpRes['status'], 'DP Rp 150.000 berhasil dicatat');

    $paidValid = (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE order_id = {$order1Id} AND status = 'valid'")->fetchColumn();
    assertSame(150000, $paidValid, 'Total pembayaran valid = Rp 150.000 (sisa Rp 177.500)');
    $cashInCount = (int) $pdo->query("SELECT COUNT(*) FROM cash_transactions WHERE direction = 'in' AND source_type = 'order_payment'")->fetchColumn();
    assertSame(1, $cashInCount, 'Ledger cash_transactions otomatis bertambah 1 baris masuk');

    // Overpayment rejected (trying 200.000 when remaining is 177.500)
    $family->postForm("/bakery/orders/{$order1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '200000',
        'payment_method' => 'cash',
        'reference_note' => 'Kelebihan bayar',
    ]);
    $paidAfterOver = (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE order_id = {$order1Id} AND status = 'valid'")->fetchColumn();
    assertSame(150000, $paidAfterOver, 'Pembayaran melebihi sisa tagihan ditolak');

    // Record wrong payment Rp 50.000 then VOID it (never delete history + opposite ledger entry)
    $family->postForm("/bakery/orders/{$order1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '50000',
        'payment_method' => 'cash',
        'reference_note' => 'Salah input',
    ]);
    $wrongPayId = (int) $pdo->query('SELECT MAX(id) FROM order_payments')->fetchColumn();

    $voidRes = $owner->postForm("/bakery/payments/{$wrongPayId}/void", [
        '_csrf' => $ownerCsrf,
        'void_reason' => 'Salah ketik nominal',
    ]);
    assertSame(302, $voidRes['status'], 'Void pembayaran berhasil');

    $voidRow = $pdo->query("SELECT status, void_reason FROM order_payments WHERE id = {$wrongPayId}")->fetch(PDO::FETCH_ASSOC);
    assertSame('voided', $voidRow['status'], 'Baris pembayaran yang salah berstatus voided (tidak dihapus)');
    $revCash = $pdo->query("SELECT direction, amount FROM cash_transactions WHERE source_key = 'order_payment_void:{$wrongPayId}'")->fetch(PDO::FETCH_ASSOC);
    assertSame('out', $revCash['direction'] ?? null, 'Void mencatat jurnal pembalik kas (direction = out)');
    assertSame(50000, (int) ($revCash['amount'] ?? 0), 'Nominal jurnal pembalik kas sesuai (Rp 50.000)');

    // Final pelunasan Rp 177.500
    $family->postForm("/bakery/orders/{$order1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '177500',
        'payment_method' => 'qris',
        'reference_note' => 'Pelunasan QRIS',
    ]);
    $finalPaid = (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE order_id = {$order1Id} AND status = 'valid'")->fetchColumn();
    $netCash = (int) $pdo->query("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM cash_transactions WHERE source_type='order_payment'")->fetchColumn();
    assertSame(327500, $finalPaid, 'Sisa tagihan menjadi Rp 0 (lunas tepat Rp 327.500)');
    assertSame(327500, $netCash, 'Saldo bersih ledger kas cocok persis Rp 327.500');

    // Production progress -> auto-sync order status (confirmed -> in_production -> ready)
    $pt1Id = (int) $prodTasks[0]['id'];
    $pt2Id = (int) $prodTasks[1]['id'];

    $family->postForm("/bakery/production/{$pt1Id}/update", [
        '_csrf' => $famCsrf,
        'status' => 'in_progress',
        'completed_quantity' => '0.5',
        'notes' => 'Sedang dipanggang',
    ]);
    assertSame('in_production', $pdo->query("SELECT status FROM orders WHERE id = {$order1Id}")->fetchColumn(), 'Mulai produksi otomatis mengubah status pesanan menjadi in_production');

    $family->postForm("/bakery/production/{$pt1Id}/update", [
        '_csrf' => $famCsrf,
        'status' => 'done',
        'completed_quantity' => '1.5',
        'notes' => 'Brownies matang',
    ]);
    assertSame('in_production', $pdo->query("SELECT status FROM orders WHERE id = {$order1Id}")->fetchColumn(), 'Pesanan tetap in_production selama masih ada item belum selesai');

    $family->postForm("/bakery/production/{$pt2Id}/update", [
        '_csrf' => $famCsrf,
        'status' => 'done',
        'completed_quantity' => '0', // auto fills planned 1000
        'notes' => 'Cake selesai didekor',
    ]);
    assertSame('ready', $pdo->query("SELECT status FROM orders WHERE id = {$order1Id}")->fetchColumn(), 'Semua produksi selesai otomatis mengubah pesanan menjadi ready');
    assertSame(1000, (int) $pdo->query("SELECT completed_quantity_milli FROM production_tasks WHERE id = {$pt2Id}")->fetchColumn(), 'Menandai done otomatis melengkapi completed_quantity_milli');

    // Complete order
    $owner->postForm("/bakery/orders/{$order1Id}/status", ['_csrf' => $ownerCsrf, 'status' => 'completed']);
    assertSame('completed', $pdo->query("SELECT status FROM orders WHERE id = {$order1Id}")->fetchColumn(), 'Pesanan selesai (completed)');

    // Order #2: inline new customer + confirmed + DP + cancel (must require reason & preserve payments)
    $ord2Res = $owner->postForm('/bakery/orders/create', [
        '_csrf' => $ownerCsrf,
        'customer_id' => '',
        'new_customer_name' => 'Pak Budi Baru',
        'new_customer_phone' => '089999999',
        'pickup_at' => '2027-02-15T15:00',
        'status' => 'confirmed',
        'product_id' => [(string) $prod2Id],
        'quantity' => ['1'],
        'unit_price' => ['200000'],
        'item_notes' => [''],
    ]);
    assertSame(302, $ord2Res['status'], 'Pesanan #2 dengan pembuatan pelanggan inline berhasil');
    $order2Id = (int) $pdo->query('SELECT MAX(id) FROM orders')->fetchColumn();
    assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM production_tasks WHERE order_id = {$order2Id}")->fetchColumn(), 'Pesanan langsung confirmed otomatis membuat production task');

    // Record DP on Order #2
    $owner->postForm("/bakery/orders/{$order2Id}/payments", [
        '_csrf' => $ownerCsrf,
        'amount' => '50000',
        'payment_method' => 'cash',
    ]);

    // Cancel without reason must fail
    $owner->postForm("/bakery/orders/{$order2Id}/status", [
        '_csrf' => $ownerCsrf,
        'status' => 'cancelled',
        'cancellation_reason' => '',
    ]);
    assertSame('confirmed', $pdo->query("SELECT status FROM orders WHERE id = {$order2Id}")->fetchColumn(), 'Pembatalan tanpa alasan ditolak');

    // Cancel with reason succeeds, cancels production task, preserves payment history
    $owner->postForm("/bakery/orders/{$order2Id}/status", [
        '_csrf' => $ownerCsrf,
        'status' => 'cancelled',
        'cancellation_reason' => 'Acara dibatalkan pelanggan',
    ]);
    assertSame('cancelled', $pdo->query("SELECT status FROM orders WHERE id = {$order2Id}")->fetchColumn(), 'Pembatalan dengan alasan berhasil');
    assertSame('cancelled', $pdo->query("SELECT status FROM production_tasks WHERE order_id = {$order2Id}")->fetchColumn(), 'Pembatalan pesanan otomatis membatalkan pekerjaan produksi terkait');
    assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM order_payments WHERE order_id = {$order2Id}")->fetchColumn(), 'Pembatalan pesanan tidak menghapus histori pembayaran');

    // New payment on cancelled order rejected
    $owner->postForm("/bakery/orders/{$order2Id}/payments", [
        '_csrf' => $ownerCsrf,
        'amount' => '25000',
        'payment_method' => 'cash',
    ]);
    assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM order_payments WHERE order_id = {$order2Id}")->fetchColumn(), 'Pembayaran baru pada pesanan batal ditolak');

    // Dashboard & Summary render cleanly with live numbers (HTTP 200)
    assertSame(200, $owner->get('/')['status'], 'Dashboard utama dengan widget Bakery live tampil normal (200)');
    assertSame(200, $family->get('/bakery/payments')['status'], 'Halaman Pembayaran tampil normal (200)');
    assertSame(200, $family->get('/bakery/production')['status'], 'Halaman Produksi tampil normal (200)');

    $pdo = null;

    fwrite(STDOUT, "\nRingkasan: {$passed} PASS, {$failed} FAIL\n");
} finally {
    if (is_resource($serverProc)) {
        @proc_terminate($serverProc);
        @proc_close($serverProc);
    }
    removeDirRecursive($tmpBase);
}

exit($failed === 0 ? 0 : 1);
