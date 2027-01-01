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

/**
 * Lightweight HTTP client with cookie jar & multipart support.
 */
final class TestHttpClient
{
    /** @var array<string, string> */
    public array $cookies = [];
    public string $lastSetCookieHeader = '';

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
     * @param array<string, string> $fields
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function postForm(string $path, array $fields): array
    {
        $body = http_build_query($fields);
        return $this->request('POST', $path, $body, [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ]);
    }

    /**
     * @param array<string, string> $fields
     * @param array{field: string, filename: string, content: string, content_type: string} $file
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function postMultipart(string $path, array $fields, array $file): array
    {
        $boundary = '----MyWorkTestBoundary' . bin2hex(random_bytes(8));
        $eol = "\r\n";
        $payload = '';

        foreach ($fields as $k => $v) {
            $payload .= "--{$boundary}{$eol}";
            $payload .= "Content-Disposition: form-data; name=\"{$k}\"{$eol}{$eol}";
            $payload .= "{$v}{$eol}";
        }

        $payload .= "--{$boundary}{$eol}";
        $payload .= "Content-Disposition: form-data; name=\"{$file['field']}\"; filename=\"{$file['filename']}\"{$eol}";
        $payload .= "Content-Type: {$file['content_type']}{$eol}{$eol}";
        $payload .= $file['content'] . $eol;
        $payload .= "--{$boundary}--{$eol}";

        return $this->request('POST', $path, $payload, [
            'Content-Type' => "multipart/form-data; boundary={$boundary}",
        ]);
    }

    public function extractCsrf(string $html): string
    {
        if (preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m) === 1) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        return '';
    }

    public function cookieValue(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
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
        $this->lastSetCookieHeader = '';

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
                $this->lastSetCookieHeader = $hVal;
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
 * @return array{exit_code: int, stdout: string, stderr: string}
 */
function runCli(array $command, array $env, string $cwd): array
{
    $fullEnv = array_merge($_ENV, getenv(), $env);
    $desc = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($command, $desc, $pipes, $cwd, $fullEnv);
    if (!is_resource($proc)) {
        throw new RuntimeException('Gagal menjalankan perintah CLI.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    return ['exit_code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
}

function findFreePort(): int
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new RuntimeException("Gagal menemukan port bebas: {$errstr}");
    }
    $sockName = stream_socket_get_name($sock, false);
    fclose($sock);
    return (int) substr((string) $sockName, strrpos((string) $sockName, ':') + 1);
}

/**
 * @param array<string, string> $env
 * @return array{proc: resource, url: string}
 */
function startServer(string $root, array $env, int $port, string $logFile): array
{
    $fullEnv = array_merge($_ENV, getenv(), $env);
    $cmd = [
        PHP_BINARY,
        '-S',
        "127.0.0.1:{$port}",
        '-t',
        $root . DIRECTORY_SEPARATOR . 'public',
        $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'router.php',
    ];

    $desc = [
        0 => ['pipe', 'r'],
        1 => ['file', $logFile, 'a'],
        2 => ['file', $logFile, 'a'],
    ];
    $proc = proc_open($cmd, $desc, $pipes, $root, $fullEnv);
    if (!is_resource($proc)) {
        throw new RuntimeException('Gagal menjalankan PHP built-in server untuk pengujian.');
    }
    fclose($pipes[0]);

    $url = "http://127.0.0.1:{$port}";
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        usleep(100000);
        $ctx = stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]);
        $res = @file_get_contents($url . '/health', false, $ctx);
        if ($res !== false) {
            $ready = true;
            break;
        }
    }

    if (!$ready) {
        proc_terminate($proc);
        proc_close($proc);
        throw new RuntimeException('PHP test server gagal siap dalam batas waktu.');
    }

    return ['proc' => $proc, 'url' => $url];
}

/**
 * @param array{proc: resource, url: string} $server
 */
function stopServer(array $server): void
{
    @proc_terminate($server['proc']);
    @proc_close($server['proc']);
}

// Create isolated external storage outside codebase
$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mywork_phase1_test_' . bin2hex(random_bytes(5));
$storageDir = $tmpBase . DIRECTORY_SEPARATOR . 'persistent_storage';
$backupTargetDir = $tmpBase . DIRECTORY_SEPARATOR . 'external_backups';
$restoreDir = $tmpBase . DIRECTORY_SEPARATOR . 'restore_verify';
$dbPath = $storageDir . DIRECTORY_SEPARATOR . 'mywork.sqlite';
mkdir($storageDir, 0750, true);

$env = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_TIMEZONE' => 'Asia/Jakarta',
    'APP_STORAGE_PATH' => $storageDir,
    'DB_PATH' => $dbPath,
    'SESSION_NAME' => 'mywork_session',
    'SESSION_LIFETIME' => '7200',
    'LOGIN_MAX_ATTEMPTS' => '5',
    'LOGIN_WINDOW_SECONDS' => '900',
];

$server = null;

try {
    fwrite(STDOUT, "=== MyWork Tahap 1 — Acceptance Tests ===\n\n");

    // 1. Migration runner idempotency
    $mig1 = runCli([PHP_BINARY, 'bin/migrate.php'], $env, $root);
    assertSame(0, $mig1['exit_code'], 'Migrasi pertama berhasil (exit 0)');
    assertTrue(str_contains($mig1['stdout'], '001_foundation') && str_contains($mig1['stdout'], '006_login_rate_limits'), 'Seluruh migrasi 000..006 diterapkan');

    $mig2 = runCli([PHP_BINARY, 'bin/migrate.php'], $env, $root);
    assertSame(0, $mig2['exit_code'], 'Migrasi kedua idempoten (exit 0)');
    assertTrue(str_contains($mig2['stdout'], 'Tidak ada migrasi baru'), 'Migrasi kedua tidak menerapkan ulang versi yang sudah ada');

    // 2. One-time CLI owner creation (no default password)
    $ownerPass = 'OwnerRahasia!2027';
    $ownerCli = runCli(
        [PHP_BINARY, 'bin/create-owner.php', '--name=Ibu Guru', '--username=owner', '--password=' . $ownerPass],
        $env,
        $root
    );
    assertSame(0, $ownerCli['exit_code'], 'CLI create-owner berhasil membuat Owner pertama');

    $ownerCli2 = runCli(
        [PHP_BINARY, 'bin/create-owner.php', '--name=Owner Kedua', '--username=owner2', '--password=PasswordLain123!'],
        $env,
        $root
    );
    assertTrue($ownerCli2['exit_code'] !== 0, 'CLI create-owner menolak dijalankan dua kali');

    // Verify password is never stored in plaintext
    $pdo = new PDO('sqlite:' . $dbPath);
    $hashRow = $pdo->query("SELECT password_hash FROM users WHERE username = 'owner'")->fetchColumn();
    assertTrue(is_string($hashRow) && $hashRow !== $ownerPass && password_verify($ownerPass, $hashRow), 'Password Owner disimpan sebagai hash aman (bukan plaintext)');
    $pdo = null;

    // Pick a free ephemeral port
    $serverLog = $tmpBase . DIRECTORY_SEPARATOR . 'server.log';
    $port = findFreePort();
    $server = startServer($root, $env, $port, $serverLog);
    $baseUrl = $server['url'];

    // 3. Health check (minimal, no sensitive info)
    $anon = new TestHttpClient($baseUrl);
    $health = $anon->get('/health');
    assertSame(200, $health['status'], 'GET /health mengembalikan HTTP 200');
    $healthJson = json_decode($health['body'], true);
    assertSame('ok', $healthJson['status'] ?? null, 'Health status = ok');
    assertSame('ok', $healthJson['database'] ?? null, 'Health database = ok');
    assertTrue(!str_contains($health['body'], $storageDir) && !str_contains($health['body'], 'mywork.sqlite'), 'GET /health tidak membocorkan path atau konfigurasi sensitif');

    // Unauthenticated access to private route redirects to /login
    $redir = $anon->get('/');
    assertSame(302, $redir['status'], 'Pengguna belum login diarahkan dari /');
    assertSame('/login', $redir['headers']['location'][0] ?? '', 'Redirect mengarah ke /login');

    // 4. Owner login + session regeneration + cookie flags + security headers
    $ownerClient = new TestHttpClient($baseUrl);
    $loginPage = $ownerClient->get('/login');
    assertSame(200, $loginPage['status'], 'GET /login berhasil (200)');
    assertTrue(str_contains($ownerClient->lastSetCookieHeader, 'HttpOnly'), 'Session cookie memiliki flag HttpOnly');
    assertTrue(str_contains($ownerClient->lastSetCookieHeader, 'SameSite=Lax'), 'Session cookie memiliki SameSite=Lax');
    assertSame('nosniff', $loginPage['headers']['x-content-type-options'][0] ?? '', 'Header X-Content-Type-Options: nosniff aktif');
    assertSame('DENY', $loginPage['headers']['x-frame-options'][0] ?? '', 'Header X-Frame-Options: DENY aktif');

    $preLoginSid = $ownerClient->cookieValue('mywork_session');
    $csrf = $ownerClient->extractCsrf($loginPage['body']);
    assertTrue($csrf !== '', 'Form login menyertakan CSRF token');

    // Missing CSRF rejected on POST
    $noCsrfRes = $ownerClient->postForm('/login', ['username' => 'owner', 'password' => $ownerPass]);
    assertSame(403, $noCsrfRes['status'], 'POST tanpa CSRF token ditolak (HTTP 403)');

    // Valid Owner login
    $loginRes = $ownerClient->postForm('/login', ['_csrf' => $csrf, 'username' => 'owner', 'password' => $ownerPass]);
    assertSame(302, $loginRes['status'], 'Owner berhasil login (302)');
    $postLoginSid = $ownerClient->cookieValue('mywork_session');
    assertTrue($preLoginSid !== null && $postLoginSid !== null && $preLoginSid !== $postLoginSid, 'Session ID berubah (regenerate) setelah login');

    $dash = $ownerClient->get('/');
    assertSame(200, $dash['status'], 'Owner dapat membuka Dashboard (/)');
    assertTrue(
        str_contains($dash['body'], 'Teaching Workspace')
        && (str_contains($dash['body'], 'Bakery Workspace') || str_contains($dash['body'], 'Pesanan Mendekati Pengambilan')),
        'Owner melihat widget Teaching dan Bakery'
    );

    // 5. Owner creates Family Member account
    $usersPage = $ownerClient->get('/users');
    assertSame(200, $usersPage['status'], 'Owner dapat membuka /users');
    $ownerCsrf = $ownerClient->extractCsrf($usersPage['body']);

    $familyPass = 'KeluargaAman!2027';
    $createFamily = $ownerClient->postForm('/users', [
        '_csrf' => $ownerCsrf,
        'full_name' => 'Anggota Keluarga',
        'username' => 'keluarga1',
        'password' => $familyPass,
        'role' => 'family_member',
    ]);
    assertSame(302, $createFamily['status'], 'Owner berhasil membuat akun Family Member');

    // 6. Owner creates Private & Shared Calendar Events and Tasks
    $calForm = $ownerClient->get('/calendar/create');
    $ownerCsrf = $ownerClient->extractCsrf($calForm['body']);

    $evPriv = $ownerClient->postForm('/calendar/create', [
        '_csrf' => $ownerCsrf,
        'title' => 'Rapat Guru Privat',
        'starts_at' => '2027-02-01T09:00',
        'ends_at' => '2027-02-01T10:30',
        'module' => 'teaching',
        'visibility' => 'private',
        'location' => 'Ruang Guru',
    ]);
    assertSame(302, $evPriv['status'], 'Owner berhasil membuat agenda privat Teaching');

    $evShared = $ownerClient->postForm('/calendar/create', [
        '_csrf' => $ownerCsrf,
        'title' => 'Ambil Bahan Kue Bersama',
        'starts_at' => '2027-02-02T14:00',
        'ends_at' => '2027-02-02T15:00',
        'module' => 'bakery',
        'visibility' => 'shared',
        'location' => 'Pasar Bahan',
    ]);
    assertSame(302, $evShared['status'], 'Owner berhasil membuat agenda bersama Bakery');

    $taskPriv = $ownerClient->postForm('/tasks/create', [
        '_csrf' => $ownerCsrf,
        'title' => 'Susun RPP Rahasia',
        'module' => 'teaching',
        'visibility' => 'private',
        'status' => 'open',
        'priority' => 'high',
    ]);
    assertSame(302, $taskPriv['status'], 'Owner berhasil membuat tugas privat Teaching');

    $taskShared = $ownerClient->postForm('/tasks/create', [
        '_csrf' => $ownerCsrf,
        'title' => 'Cek Stok Mentega Bersama',
        'module' => 'bakery',
        'visibility' => 'shared',
        'status' => 'open',
        'priority' => 'normal',
    ]);
    assertSame(302, $taskShared['status'], 'Owner berhasil membuat tugas bersama Bakery');

    // 7. Document Upload: reject bad extension & disguised MIME, accept valid PDF stored outside codebase
    $upForm = $ownerClient->get('/documents/upload');
    $ownerCsrf = $ownerClient->extractCsrf($upForm['body']);

    $badExt = $ownerClient->postMultipart('/documents/upload', [
        '_csrf' => $ownerCsrf,
        'module' => 'personal',
        'visibility' => 'private',
    ], [
        'field' => 'document_file',
        'filename' => 'shell.php',
        'content' => '<?php echo "evil"; ?>',
        'content_type' => 'application/x-php',
    ]);
    assertSame(422, $badExt['status'], 'Upload file .php ditolak (HTTP 422)');

    $fakePng = $ownerClient->postMultipart('/documents/upload', [
        '_csrf' => $ownerCsrf,
        'module' => 'personal',
        'visibility' => 'private',
    ], [
        'field' => 'document_file',
        'filename' => 'disguised.png',
        'content' => '<?php system($_GET["c"]); ?>',
        'content_type' => 'image/png',
    ]);
    assertSame(422, $fakePng['status'], 'Upload file PHP yang disamarkan sebagai .png ditolak verifikasi MIME/magic-byte (HTTP 422)');

    $validPdfContent = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    $goodPdf = $ownerClient->postMultipart('/documents/upload', [
        '_csrf' => $ownerCsrf,
        'module' => 'teaching',
        'visibility' => 'private',
        'description' => 'Silabus Semester Genap',
    ], [
        'field' => 'document_file',
        'filename' => 'silabus_guru.pdf',
        'content' => $validPdfContent,
        'content_type' => 'application/pdf',
    ]);
    assertSame(302, $goodPdf['status'], 'Upload dokumen PDF valid berhasil (302)');

    // Verify stored outside deployment dir with UUID filename
    $pdo = new PDO('sqlite:' . $dbPath);
    $docRow = $pdo->query("SELECT id, original_name, stored_name, storage_path FROM documents ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $privEventId = (int) $pdo->query("SELECT id FROM calendar_events WHERE visibility = 'private' LIMIT 1")->fetchColumn();
    $privTaskId = (int) $pdo->query("SELECT id FROM tasks WHERE visibility = 'private' LIMIT 1")->fetchColumn();
    $pdo = null;

    assertTrue(is_array($docRow) && $docRow['stored_name'] !== 'silabus_guru.pdf', 'Nama file fisik menggunakan UUID acak, bukan nama asli');
    $physicalPath = $storageDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $docRow['storage_path']);
    assertTrue(is_file($physicalPath) && !str_starts_with(realpath($physicalPath) ?: '', realpath($root) ?: '___'), 'File tersimpan di luar direktori kode/deployment');

    // Owner can download own document
    $ownerDl = $ownerClient->get('/documents/' . (int) $docRow['id'] . '/download');
    assertSame(200, $ownerDl['status'], 'Owner dapat mengunduh dokumen privatnya (200)');
    assertSame($validPdfContent, $ownerDl['body'], 'Konten unduhan dokumen sesuai aslinya');

    // 8. Family Member login, authorization checks (403), visibility isolation, and logout
    $famClient = new TestHttpClient($baseUrl);
    $famLoginPage = $famClient->get('/login');
    $famCsrf = $famClient->extractCsrf($famLoginPage['body']);

    $famLogin = $famClient->postForm('/login', [
        '_csrf' => $famCsrf,
        'username' => 'keluarga1',
        'password' => $familyPass,
    ]);
    assertSame(302, $famLogin['status'], 'Family Member berhasil login');
    assertSame('/profile/password', $famLogin['headers']['location'][0] ?? '', 'Akun baru dengan must_change_password diarahkan ke ubah password');

    // Family Member forbidden on all Owner-only routes (HTTP 403)
    foreach (['/users', '/settings', '/documents', '/documents/upload', '/teaching', '/teaching/plans'] as $ownerRoute) {
        $res = $famClient->get($ownerRoute);
        assertSame(403, $res['status'], "Family Member menerima HTTP 403 pada route Owner-only {$ownerRoute}");
    }

    // Family Member cannot download Owner's private document by guessing ID
    $guessDoc1 = $famClient->get('/documents/' . (int) $docRow['id'] . '/download');
    assertSame(403, $guessDoc1['status'], 'Family Member ditolak (403) saat mengunduh dokumen privat Owner');
    $guessDoc2 = $famClient->get('/documents/99999/download');
    assertSame(403, $guessDoc2['status'], 'Family Member ditolak (403) saat menebak ID dokumen yang tidak ada');

    // Family Member sees shared event/task, does NOT see private event/task
    $famCal = $famClient->get('/calendar');
    assertTrue(str_contains($famCal['body'], 'Ambil Bahan Kue Bersama'), 'Family Member dapat melihat agenda shared');
    assertTrue(!str_contains($famCal['body'], 'Rapat Guru Privat'), 'Family Member tidak dapat melihat agenda privat Owner');
    assertSame(403, $famClient->get("/calendar/{$privEventId}/edit")['status'], 'Family Member menerima 403 saat membuka langsung edit agenda privat');

    $famTasks = $famClient->get('/tasks');
    assertTrue(str_contains($famTasks['body'], 'Cek Stok Mentega Bersama'), 'Family Member dapat melihat tugas shared');
    assertTrue(!str_contains($famTasks['body'], 'Susun RPP Rahasia'), 'Family Member tidak dapat melihat tugas privat Owner');
    assertSame(403, $famClient->get("/tasks/{$privTaskId}/edit")['status'], 'Family Member menerima 403 saat membuka langsung edit tugas privat');

    // Family Member logout via POST + CSRF
    $famLogoutCsrf = $famClient->extractCsrf($famTasks['body']);
    $famLogoutNoCsrf = $famClient->postForm('/logout', []);
    assertSame(403, $famLogoutNoCsrf['status'], 'Logout tanpa CSRF ditolak (403)');
    $famLogout = $famClient->postForm('/logout', ['_csrf' => $famLogoutCsrf]);
    assertSame(302, $famLogout['status'], 'Family Member berhasil logout via POST + CSRF');
    assertSame(302, $famClient->get('/')['status'], 'Setelah logout, akses / diarahkan kembali ke /login');

    // 9. Login rate limiting
    $bruteClient = new TestHttpClient($baseUrl);
    $brutePage = $bruteClient->get('/login');
    $bruteCsrf = $bruteClient->extractCsrf($brutePage['body']);
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $failRes = $bruteClient->postForm('/login', [
            '_csrf' => $bruteCsrf,
            'username' => 'owner',
            'password' => 'PasswordSalah' . $attempt,
        ]);
        assertSame(401, $failRes['status'], "Percobaan login gagal ke-{$attempt} mengembalikan 401");
    }
    $throttledRes = $bruteClient->postForm('/login', [
        '_csrf' => $bruteCsrf,
        'username' => 'owner',
        'password' => 'PasswordSalah6',
    ]);
    assertSame(429, $throttledRes['status'], 'Percobaan login gagal ke-6 dibatasi oleh rate limiter (HTTP 429)');

    // Audit log never contains plaintext passwords
    $pdo = new PDO('sqlite:' . $dbPath);
    $auditDump = json_encode($pdo->query('SELECT action, result, metadata_json FROM audit_logs')->fetchAll(PDO::FETCH_ASSOC));
    $pdo = null;
    assertTrue(
        is_string($auditDump)
        && !str_contains($auditDump, $ownerPass)
        && !str_contains($auditDump, $familyPass)
        && !str_contains($auditDump, 'PasswordSalah'),
        'Audit log tidak pernah menyimpan password plaintext'
    );

    // 10. Backup & Restore verification (CLI)
    $bkCli = runCli(
        [PHP_BINARY, 'bin/backup.php', $backupTargetDir],
        $env,
        $root
    );
    assertSame(0, $bkCli['exit_code'], 'CLI bin/backup.php berhasil dijalankan');

    $backupFolders = glob($backupTargetDir . DIRECTORY_SEPARATOR . 'mywork_backup_*');
    assertTrue(is_array($backupFolders) && count($backupFolders) === 1, 'Folder backup terbentuk pada direktori tujuan');
    $backupFolder = $backupFolders[0];

    $restoreCli = runCli(
        [PHP_BINARY, 'bin/restore.php', $backupFolder, $restoreDir],
        $env,
        $root
    );
    assertSame(0, $restoreCli['exit_code'], 'CLI bin/restore.php berhasil memulihkan dan memverifikasi integritas backup');
    assertTrue(str_contains($restoreCli['stdout'], 'Integrity check : ok'), 'Hasil restore lulus PRAGMA integrity_check');
    assertTrue(str_contains($restoreCli['stdout'], 'FK issues       : 0'), 'Hasil restore lulus PRAGMA foreign_key_check');

    $restoredPdo = new PDO('sqlite:' . $restoreDir . DIRECTORY_SEPARATOR . 'mywork.sqlite');
    $restoredUserCount = (int) $restoredPdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $restoredDocCount = (int) $restoredPdo->query('SELECT COUNT(*) FROM documents')->fetchColumn();
    $restoredPdo = null;
    assertSame(2, $restoredUserCount, 'Database hasil restore memuat seluruh akun pengguna (2)');
    assertSame(1, $restoredDocCount, 'Database hasil restore memuat metadata dokumen (1)');

    $restoredPdfPath = $restoreDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $docRow['storage_path']);
    assertTrue(is_file($restoredPdfPath) && file_get_contents($restoredPdfPath) === $validPdfContent, 'File unggahan hasil restore identik dengan file asli');

    // 11. Restart persistence test: restart PHP server using same external storage
    stopServer($server);
    $server = null;
    $port2 = findFreePort();
    $server = startServer($root, $env, $port2, $serverLog);

    $ownerRestartClient = new TestHttpClient($server['url']);
    $ownerRestartClient->cookies = $ownerClient->cookies;
    $ownerCheck = $ownerRestartClient->get('/documents/' . (int) $docRow['id'] . '/download');
    assertSame(200, $ownerCheck['status'], 'Setelah restart server, sesi/database/uploads persisten tetap dapat diakses');
    assertSame($validPdfContent, $ownerCheck['body'], 'Konten dokumen tetap utuh setelah restart server');

    // Owner logout
    $ownerDash = $ownerRestartClient->get('/');
    $logoutRes = $ownerRestartClient->postForm('/logout', ['_csrf' => $ownerRestartClient->extractCsrf($ownerDash['body'])]);
    assertSame(302, $logoutRes['status'], 'Owner berhasil logout dengan aman');

    fwrite(STDOUT, "\nRingkasan: {$passed} PASS, {$failed} FAIL\n");
} finally {
    if ($server !== null) {
        stopServer($server);
    }
    removeDirRecursive($tmpBase);
}

exit($failed === 0 ? 0 : 1);
