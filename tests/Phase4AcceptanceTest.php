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

final class Phase4HttpClient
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
function runCliP4(array $command, array $env, string $cwd): int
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

$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mywork_phase4_test_' . bin2hex(random_bytes(5));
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
    fwrite(STDOUT, "=== MyWork Tahap 4 — Bakery Inventory & Finance Acceptance Tests ===\n\n");

    assertSame(0, runCliP4([PHP_BINARY, 'bin/migrate.php'], $env, $root), 'Migrasi DB berhasil');
    assertSame(0, runCliP4([PHP_BINARY, 'bin/create-owner.php', '--name=Owner Inv', '--username=owner', '--password=OwnerInv123!'], $env, $root), 'Owner dibuat');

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
    assertTrue($ready, 'Server uji siap');

    // Login Owner + create Family Member
    $owner = new Phase4HttpClient($baseUrl);
    $loginPage = $owner->get('/login');
    $owner->postForm('/login', [
        '_csrf' => $owner->extractCsrf($loginPage['body']),
        'username' => 'owner',
        'password' => 'OwnerInv123!',
    ]);
    $usersPage = $owner->get('/users');
    $ownerCsrf = $owner->extractCsrf($usersPage['body']);

    $owner->postForm('/users', [
        '_csrf' => $ownerCsrf,
        'full_name' => 'Keluarga Stok',
        'username' => 'keluarga',
        'password' => 'KeluargaInv123!',
        'role' => 'family_member',
    ]);

    $family = new Phase4HttpClient($baseUrl);
    $fLoginPage = $family->get('/login');
    $family->postForm('/login', [
        '_csrf' => $family->extractCsrf($fLoginPage['body']),
        'username' => 'keluarga',
        'password' => 'KeluargaInv123!',
    ]);
    $famIngPage = $family->get('/bakery/ingredients');
    assertSame(200, $famIngPage['status'], 'Family Member dapat membuka /bakery/ingredients');
    $famCsrf = $family->extractCsrf($famIngPage['body']);

    $pdo = new PDO('sqlite:' . $dbPath);

    // 1. Ingredients & Stock Ledger + No Negative Stock + Mandatory Reason
    $family->postForm('/bakery/ingredients', [
        '_csrf' => $famCsrf,
        'name' => 'Tepung Terigu',
        'base_unit' => 'kg',
        'minimum_stock' => '2',
    ]);
    $family->postForm('/bakery/ingredients', [
        '_csrf' => $famCsrf,
        'name' => 'Cokelat Batang',
        'base_unit' => 'kg',
        'minimum_stock' => '1',
    ]);
    $tepungId = (int) $pdo->query("SELECT id FROM ingredients WHERE name = 'Tepung Terigu'")->fetchColumn();
    $cokelatId = (int) $pdo->query("SELECT id FROM ingredients WHERE name = 'Cokelat Batang'")->fetchColumn();
    assertTrue($tepungId > 0 && $cokelatId > 0, 'Dua bahan baku (Tepung & Cokelat) berhasil dibuat');

    // Attempt negative stock via waste_out on 0 balance -> rejected
    $family->postForm('/bakery/ingredients/adjust', [
        '_csrf' => $famCsrf,
        'ingredient_id' => (string) $tepungId,
        'movement_type' => 'waste_out',
        'quantity' => '1',
        'reason' => 'Uji stok negatif',
    ]);
    assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM stock_movements WHERE ingredient_id = {$tepungId}")->fetchColumn(), 'Mutasi stok keluar saat saldo 0 ditolak (stok tidak boleh negatif)');

    // Attempt adjustment without reason -> rejected
    $family->postForm('/bakery/ingredients/adjust', [
        '_csrf' => $famCsrf,
        'ingredient_id' => (string) $tepungId,
        'movement_type' => 'adjustment_in',
        'quantity' => '1',
        'unit_cost' => '12000',
        'reason' => '',
    ]);
    assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM stock_movements WHERE ingredient_id = {$tepungId}")->fetchColumn(), 'Penyesuaian stok tanpa alasan ditolak');

    // Valid adjustment_in 1 kg Tepung @ 12.000
    $family->postForm('/bakery/ingredients/adjust', [
        '_csrf' => $famCsrf,
        'ingredient_id' => (string) $tepungId,
        'movement_type' => 'adjustment_in',
        'quantity' => '1',
        'unit_cost' => '12000',
        'reason' => 'Stok awal opname',
    ]);
    assertSame(1000, (int) $pdo->query("SELECT COALESCE(SUM(quantity_delta_milli),0) FROM stock_movements WHERE ingredient_id = {$tepungId}")->fetchColumn(), 'Saldo stok Tepung terhitung dari SUM(quantity_delta_milli) = 1000 (1 kg)');

    // 2. Ingredient Purchase (draft -> receive -> stock_in + staged payment + overpayment guard + void)
    $nowInput = date('Y-m-d\TH:i');
    $family->postForm('/bakery/purchases/create', [
        '_csrf' => $famCsrf,
        'supplier_name' => 'TBK Makmur',
        'purchased_at' => $nowInput,
        'status' => 'draft',
        'ingredient_id' => [(string) $tepungId, (string) $cokelatId],
        'quantity' => ['5', '2'],
        'unit_cost' => ['14000', '60000'],
        'item_notes' => ['Tepung 5kg', 'Cokelat 2kg'],
    ]);
    $pur1 = $pdo->query('SELECT * FROM ingredient_purchases ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $pur1Id = (int) $pur1['id'];
    assertSame('draft', $pur1['status'], 'Pembelian draft tersimpan');
    assertSame(190000, (int) $pdo->query("SELECT SUM(line_total) FROM purchase_items WHERE purchase_id = {$pur1Id}")->fetchColumn(), 'Total pembelian dihitung server = Rp 190.000');
    assertSame(1000, (int) $pdo->query("SELECT COALESCE(SUM(quantity_delta_milli),0) FROM stock_movements WHERE ingredient_id = {$tepungId}")->fetchColumn(), 'Pembelian draft belum menambah stok');

    // Receive draft -> atomic stock_in
    $family->postForm("/bakery/purchases/{$pur1Id}/receive", ['_csrf' => $famCsrf]);
    assertSame('received', $pdo->query("SELECT status FROM ingredient_purchases WHERE id = {$pur1Id}")->fetchColumn(), 'Penerimaan pembelian berhasil (received)');
    assertSame(6000, (int) $pdo->query("SELECT COALESCE(SUM(quantity_delta_milli),0) FROM stock_movements WHERE ingredient_id = {$tepungId}")->fetchColumn(), 'Stok Tepung bertambah otomatis menjadi 6000 milli (6 kg)');
    assertSame(2000, (int) $pdo->query("SELECT COALESCE(SUM(quantity_delta_milli),0) FROM stock_movements WHERE ingredient_id = {$cokelatId}")->fetchColumn(), 'Stok Cokelat bertambah otomatis menjadi 2000 milli (2 kg)');

    // Staged payment 1: Rp 100.000
    $family->postForm("/bakery/purchases/{$pur1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '100000',
        'payment_method' => 'transfer',
        'paid_at' => $nowInput,
        'reference_note' => 'Termin 1',
    ]);
    assertSame(100000, (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM ingredient_purchase_payments WHERE purchase_id = {$pur1Id} AND status = 'valid'")->fetchColumn(), 'Pembayaran pembelian tahap 1 (Rp 100.000) tercatat');

    // Overpayment Rp 120.000 (> remaining 90.000) rejected
    $family->postForm("/bakery/purchases/{$pur1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '120000',
        'payment_method' => 'cash',
    ]);
    assertSame(100000, (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM ingredient_purchase_payments WHERE purchase_id = {$pur1Id} AND status = 'valid'")->fetchColumn(), 'Kelebihan pembayaran pembelian ditolak');

    // Wrong payment Rp 40.000 -> void with reversal
    $family->postForm("/bakery/purchases/{$pur1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '40000',
        'payment_method' => 'cash',
        'paid_at' => $nowInput,
    ]);
    $wrongPurPayId = (int) $pdo->query('SELECT MAX(id) FROM ingredient_purchase_payments')->fetchColumn();
    $owner->postForm("/bakery/purchase-payments/{$wrongPurPayId}/void", [
        '_csrf' => $ownerCsrf,
        'void_reason' => 'Salah metode bayar',
    ]);
    assertSame('voided', $pdo->query("SELECT status FROM ingredient_purchase_payments WHERE id = {$wrongPurPayId}")->fetchColumn(), 'Void pembayaran pembelian berhasil (histori tidak dihapus)');
    assertSame('in', $pdo->query("SELECT direction FROM cash_transactions WHERE source_key = 'purchase_payment_void:{$wrongPurPayId}'")->fetchColumn(), 'Void pembayaran pembelian mencatat jurnal pembalik kas (in)');

    // Final payment Rp 90.000 -> purchase paid off (net cash out = 190.000)
    $family->postForm("/bakery/purchases/{$pur1Id}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '90000',
        'payment_method' => 'transfer',
        'paid_at' => $nowInput,
        'reference_note' => 'Pelunasan TBK',
    ]);
    assertSame(190000, (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM ingredient_purchase_payments WHERE purchase_id = {$pur1Id} AND status = 'valid'")->fetchColumn(), 'Pembelian bahan lunas Rp 190.000');

    // 3. Multi-version Recipes (v1 -> v2 active)
    $owner->postForm('/bakery/products/create', [
        '_csrf' => $ownerCsrf,
        'name' => 'Brownies Cokelat',
        'unit_name' => 'loyang',
        'selling_price' => '90000',
    ]);
    $prodId = (int) $pdo->query("SELECT id FROM products WHERE name = 'Brownies Cokelat'")->fetchColumn();

    $family->postForm('/bakery/recipes/create', [
        '_csrf' => $famCsrf,
        'product_id' => (string) $prodId,
        'name' => 'Resep Awal',
        'output_quantity' => '1',
        'is_active' => '1',
        'ingredient_id' => [(string) $tepungId, (string) $cokelatId],
        'quantity' => ['0.5', '0.3'],
        'item_notes' => ['', ''],
    ]);
    $family->postForm('/bakery/recipes/create', [
        '_csrf' => $famCsrf,
        'product_id' => (string) $prodId,
        'name' => 'Resep Hemat v2',
        'output_quantity' => '1',
        'is_active' => '1',
        'ingredient_id' => [(string) $tepungId, (string) $cokelatId],
        'quantity' => ['0.4', '0.25'],
        'item_notes' => ['', ''],
    ]);
    $activeRec = $pdo->query("SELECT version_no, name FROM recipes WHERE product_id = {$prodId} AND is_active = 1")->fetchAll(PDO::FETCH_ASSOC);
    assertSame(1, count($activeRec), 'Hanya 1 versi resep aktif per produk');
    assertSame(2, (int) $activeRec[0]['version_no'], 'Versi resep bertambah otomatis menjadi v2');

    // 4. Production Consumption (draft from v2 + no negative stock + atomic stock out + immutable HPP snapshot)
    $family->postForm('/bakery/orders/create', [
        '_csrf' => $famCsrf,
        'customer_id' => '',
        'new_customer_name' => 'Pelanggan Brownies',
        'pickup_at' => $nowInput,
        'status' => 'confirmed',
        'product_id' => [(string) $prodId],
        'quantity' => ['2'],
        'unit_price' => ['90000'],
        'item_notes' => [''],
    ]);
    $orderId = (int) $pdo->query('SELECT MAX(id) FROM orders')->fetchColumn();
    $taskId = (int) $pdo->query("SELECT id FROM production_tasks WHERE order_id = {$orderId} LIMIT 1")->fetchColumn();

    $consPage = $family->get("/bakery/production/{$taskId}/consumption");
    assertSame(200, $consPage['status'], 'Halaman draft konsumsi produksi terbuka (200)');
    assertTrue(str_contains($consPage['body'], 'Resep Hemat v2') && str_contains($consPage['body'], 'value="0.8"') && str_contains($consPage['body'], 'value="0.5"'), 'Draft konsumsi otomatis menskalakan resep v2 (2x -> 0.8 kg Tepung, 0.5 kg Cokelat)');

    // Reject consumption exceeding available stock (10 kg Cokelat > 2 kg)
    $family->postForm("/bakery/production/{$taskId}/consumption", [
        '_csrf' => $famCsrf,
        'ingredient_id' => [(string) $cokelatId],
        'quantity_used' => ['10'],
    ]);
    assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM production_consumptions WHERE production_task_id = {$taskId}")->fetchColumn(), 'Konsumsi melebihi stok tersedia ditolak (stok tidak boleh negatif)');

    // Commit valid consumption: 0.8 kg Tepung (@14.000 = 11.200) + 0.5 kg Cokelat (@60.000 = 30.000) = 41.200
    $family->postForm("/bakery/production/{$taskId}/consumption", [
        '_csrf' => $famCsrf,
        'ingredient_id' => [(string) $tepungId, (string) $cokelatId],
        'quantity_used' => ['0.8', '0.5'],
    ]);
    $hppRecorded = (int) $pdo->query("SELECT COALESCE(SUM(total_cost),0) FROM production_consumptions WHERE production_task_id = {$taskId}")->fetchColumn();
    assertSame(41200, $hppRecorded, 'Konsumsi produksi mencatat snapshot HPP akurat = Rp 41.200');
    assertSame(5200, (int) $pdo->query("SELECT COALESCE(SUM(quantity_delta_milli),0) FROM stock_movements WHERE ingredient_id = {$tepungId}")->fetchColumn(), 'Stok Tepung berkurang atomik menjadi 5200 milli (5,2 kg)');
    assertSame(1500, (int) $pdo->query("SELECT COALESCE(SUM(quantity_delta_milli),0) FROM stock_movements WHERE ingredient_id = {$cokelatId}")->fetchColumn(), 'Stok Cokelat berkurang atomik menjadi 1500 milli (1,5 kg)');

    // New purchase at higher price (Cokelat @ 80.000/kg) must NOT mutate past HPP snapshot
    $family->postForm('/bakery/purchases/create', [
        '_csrf' => $famCsrf,
        'supplier_name' => 'TBK Lain',
        'purchased_at' => $nowInput,
        'status' => 'received',
        'ingredient_id' => [(string) $cokelatId],
        'quantity' => ['1'],
        'unit_cost' => ['80000'],
        'item_notes' => ['Harga naik'],
    ]);
    $oldSnap = (int) $pdo->query("SELECT unit_cost_snapshot FROM production_consumptions WHERE production_task_id = {$taskId} AND ingredient_id = {$cokelatId}")->fetchColumn();
    assertSame(60000, $oldSnap, 'Kenaikan harga beli bahan baru tidak mengubah snapshot HPP konsumsi produksi lama');

    // 5. Operational Expense + Customer Payment -> Cash Ledger Reconciliation
    $todayDate = date('Y-m-d');
    $family->postForm('/bakery/expenses', [
        '_csrf' => $famCsrf,
        'expense_date' => $todayDate,
        'category' => 'Listrik & Gas',
        'description' => 'Gas LPG 12kg',
        'amount' => '55000',
        'payment_method' => 'cash',
        'paid_at' => $nowInput,
    ]);
    assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM expenses')->fetchColumn(), 'Pengeluaran operasional tercatat');

    // Customer pays full Rp 180.000
    $family->postForm("/bakery/orders/{$orderId}/payments", [
        '_csrf' => $famCsrf,
        'amount' => '180000',
        'payment_method' => 'qris',
        'paid_at' => $nowInput,
    ]);

    // Net cash ledger check: +180.000 (order) - 190.000 (purchase) - 55.000 (expense) = -65.000
    $netCash = (int) $pdo->query("SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END),0) FROM cash_transactions")->fetchColumn();
    assertSame(-65000, $netCash, 'Rekonsiliasi ledger cash_transactions akurat (+180k − 190k − 55k = −Rp 65.000)');

    // 6. Reports, Expenses, Recipes, Purchases, Summary, and Security checks
    $repPage = $family->get('/bakery/reports');
    assertSame(200, $repPage['status'], 'Halaman Laporan & Arus Kas (/bakery/reports) tampil normal (200)');
    assertTrue(str_contains($repPage['body'], 'Rp 41.200') && str_contains($repPage['body'], 'Rp 180.000') && str_contains($repPage['body'], 'Gas LPG 12kg'), 'Laporan menampilkan HPP tercatat, penjualan bruto, dan transaksi kas');

    assertSame(200, $family->get('/bakery/recipes')['status'], 'Family Member dapat membuka /bakery/recipes (200)');
    assertSame(200, $family->get('/bakery/purchases')['status'], 'Family Member dapat membuka /bakery/purchases (200)');
    assertSame(200, $family->get('/bakery/expenses')['status'], 'Family Member dapat membuka /bakery/expenses (200)');
    assertSame(200, $family->get('/bakery')['status'], 'Ringkasan Bakery tampil normal (200)');
    assertSame(200, $owner->get('/')['status'], 'Dashboard utama tampil normal (200)');
    assertSame(403, $family->get('/teaching')['status'], 'Family Member tetap menerima 403 di /teaching');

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
