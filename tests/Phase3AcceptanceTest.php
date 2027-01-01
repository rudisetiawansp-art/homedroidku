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

final class Phase3HttpClient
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

    /**
     * @param array<string, string> $fields
     * @param array{field: string, filename: string, content: string, content_type: string} $file
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function postMultipart(string $path, array $fields, array $file): array
    {
        $boundary = '----MyWorkP3Boundary' . bin2hex(random_bytes(8));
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
function runCliP3(array $command, array $env, string $cwd): int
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

$tmpBase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mywork_phase3_test_' . bin2hex(random_bytes(5));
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
    fwrite(STDOUT, "=== MyWork Tahap 3 — Teaching Planner Acceptance Tests ===\n\n");

    assertSame(0, runCliP3([PHP_BINARY, 'bin/migrate.php'], $env, $root), 'Migrasi DB (termasuk 007_lesson_plan_documents) berhasil');
    assertSame(0, runCliP3([PHP_BINARY, 'bin/create-owner.php', '--name=Ibu Guru', '--username=owner', '--password=OwnerTeach123!'], $env, $root), 'Owner dibuat');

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

    // Login Owner & create Family Member
    $owner = new Phase3HttpClient($baseUrl);
    $loginPage = $owner->get('/login');
    $owner->postForm('/login', [
        '_csrf' => $owner->extractCsrf($loginPage['body']),
        'username' => 'owner',
        'password' => 'OwnerTeach123!',
    ]);
    $usersPage = $owner->get('/users');
    $ownerCsrf = $owner->extractCsrf($usersPage['body']);

    $owner->postForm('/users', [
        '_csrf' => $ownerCsrf,
        'full_name' => 'Anggota Keluarga',
        'username' => 'keluarga',
        'password' => 'KeluargaTeach123!',
        'role' => 'family_member',
    ]);

    $pdo = new PDO('sqlite:' . $dbPath);

    // 1. Academic Periods (only 1 active at a time)
    $owner->postForm('/teaching/periods', [
        '_csrf' => $ownerCsrf,
        'label' => 'TA 2026/2027 Ganjil',
        'academic_year' => '2026/2027',
        'semester' => 'ganjil',
        'starts_on' => '2026-07-15',
        'ends_on' => '2026-12-20',
        'is_active' => '1',
    ]);
    $owner->postForm('/teaching/periods', [
        '_csrf' => $ownerCsrf,
        'label' => 'TA 2026/2027 Genap',
        'academic_year' => '2026/2027',
        'semester' => 'genap',
        'starts_on' => '2027-01-05',
        'ends_on' => '2027-06-20',
        'is_active' => '1',
    ]);
    $activePeriods = $pdo->query('SELECT label FROM academic_periods WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN);
    assertSame(['TA 2026/2027 Genap'], $activePeriods, 'Hanya satu periode akademik aktif (Genap menggantikan Ganjil)');
    $periodId = (int) $pdo->query('SELECT id FROM academic_periods WHERE is_active = 1 LIMIT 1')->fetchColumn();

    // 2. Subjects & Classes (with duplicate guard)
    $owner->postForm('/teaching/subjects', ['_csrf' => $ownerCsrf, 'name' => 'Matematika', 'code' => 'MTK']);
    $owner->postForm('/teaching/subjects', ['_csrf' => $ownerCsrf, 'name' => 'Matematika', 'code' => 'MTK2']);
    assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn(), 'Duplikat mata pelajaran ditolak');
    $subjectId = (int) $pdo->query('SELECT id FROM subjects LIMIT 1')->fetchColumn();

    $owner->postForm('/teaching/classes', ['_csrf' => $ownerCsrf, 'name' => 'VII-A', 'grade_level' => 'Kelas 7', 'academic_year' => '2026/2027']);
    $owner->postForm('/teaching/classes', ['_csrf' => $ownerCsrf, 'name' => 'VII-A', 'grade_level' => 'Kelas 7', 'academic_year' => '2026/2027']);
    assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn(), 'Duplikat kelas pada tahun pelajaran sama ditolak');
    $classId = (int) $pdo->query('SELECT id FROM classes LIMIT 1')->fetchColumn();

    // 3. Teaching Schedule (reject invalid time range, accept valid)
    $badSched = $owner->postForm('/teaching/schedules/create', [
        '_csrf' => $ownerCsrf,
        'academic_period_id' => (string) $periodId,
        'subject_id' => (string) $subjectId,
        'class_id' => (string) $classId,
        'weekday' => '1',
        'start_time' => '10:00',
        'end_time' => '09:00',
    ]);
    assertSame(422, $badSched['status'], 'Jadwal dengan jam selesai <= jam mulai ditolak (422)');

    $goodSched = $owner->postForm('/teaching/schedules/create', [
        '_csrf' => $ownerCsrf,
        'academic_period_id' => (string) $periodId,
        'subject_id' => (string) $subjectId,
        'class_id' => (string) $classId,
        'weekday' => '1',
        'start_time' => '07:30',
        'end_time' => '09:00',
        'room' => 'Ruang 12',
    ]);
    assertSame(302, $goodSched['status'], 'Jadwal mengajar valid berhasil disimpan');
    $schedId = (int) $pdo->query('SELECT id FROM teaching_schedules LIMIT 1')->fetchColumn();

    // 4. Lesson Plan (auto-fills subject & class from schedule_id + search + attachment + template duplicate)
    $planRes = $owner->postForm('/teaching/plans/create', [
        '_csrf' => $ownerCsrf,
        'teaching_schedule_id' => (string) $schedId,
        'plan_date' => '2027-01-11',
        'title' => 'Pertemuan 1 — Persamaan Linear Satu Variabel',
        'topic' => 'Konsep PLSV dan pemodelan soal cerita',
        'learning_objectives' => 'Peserta didik memahami konsep persamaan linear satu variabel.',
        'learning_materials' => 'Buku Paket Bab 4 & LKPD PLSV',
        'learning_activities' => 'Apersepsi 10 menit, diskusi kelompok 40 menit, refleksi 10 menit.',
        'assessment_plan' => 'Kuis formatif 5 soal uraian singkat.',
        'status' => 'ready',
    ]);
    assertSame(302, $planRes['status'], 'Rencana pembelajaran berhasil dibuat');

    $planRow = $pdo->query('SELECT * FROM lesson_plans ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $planId = (int) $planRow['id'];
    assertSame($subjectId, (int) $planRow['subject_id'], 'Mapel otomatis terisi dari jadwal mengajar yang ditautkan');
    assertSame($classId, (int) $planRow['class_id'], 'Kelas otomatis terisi dari jadwal mengajar yang ditautkan');

    // Search lesson plan
    $searchRes = $owner->get('/teaching/plans?q=Linear');
    assertSame(200, $searchRes['status'], 'Pencarian rencana pembelajaran berhasil (200)');
    assertTrue(str_contains($searchRes['body'], 'Persamaan Linear Satu Variabel'), 'Hasil pencarian menemukan rencana pembelajaran yang dicari');

    // Upload & attach private Teaching PDF directly to Lesson Plan
    $pdfBytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    $upAttach = $owner->postMultipart("/teaching/plans/{$planId}/documents/upload", [
        '_csrf' => $ownerCsrf,
        'description' => 'LKPD Pertemuan 1',
    ], [
        'field' => 'document_file',
        'filename' => 'lkpd_plsv.pdf',
        'content' => $pdfBytes,
        'content_type' => 'application/pdf',
    ]);
    assertSame(302, $upAttach['status'], 'Unggah & lampirkan dokumen PDF ke rencana pembelajaran berhasil');

    $docId = (int) $pdo->query("SELECT document_id FROM lesson_plan_documents WHERE lesson_plan_id = {$planId} LIMIT 1")->fetchColumn();
    assertTrue($docId > 0, 'Relasi lesson_plan_documents tercatat di database');
    $docMeta = $pdo->query("SELECT module, visibility FROM documents WHERE id = {$docId}")->fetch(PDO::FETCH_ASSOC);
    assertSame('teaching', $docMeta['module'], 'Dokumen lampiran tersimpan sebagai module = teaching');
    assertSame('private', $docMeta['visibility'], 'Dokumen lampiran dikunci sebagai visibility = private');

    $ownerDl = $owner->get("/documents/{$docId}/download");
    assertSame(200, $ownerDl['status'], 'Owner dapat mengunduh dokumen lampiran rencana pembelajaran');
    assertSame($pdfBytes, $ownerDl['body'], 'Isi unduhan lampiran PDF sesuai');

    // Duplicate plan as template
    $dupRes = $owner->postForm("/teaching/plans/{$planId}/duplicate", ['_csrf' => $ownerCsrf]);
    assertSame(302, $dupRes['status'], 'Duplikasi rencana pembelajaran sebagai template berhasil');
    assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM lesson_plans')->fetchColumn(), 'Salinan draft template tersimpan');

    // 5. Teaching Journal (auto-marks linked lesson plan as used)
    $jourRes = $owner->postForm('/teaching/journals/create', [
        '_csrf' => $ownerCsrf,
        'lesson_plan_id' => (string) $planId,
        'teaching_date' => '2027-01-11',
        'actual_topic' => 'PLSV dan latihan pemodelan',
        'implementation_notes' => 'Diskusi berjalan aktif, waktu cukup.',
        'learning_outcomes' => 'Sebagian besar memahami konsep pindah ruas.',
        'reflection' => 'Perlu tambahan latihan soal cerita pada pertemuan berikutnya.',
        'mark_plan_used' => '1',
    ]);
    assertSame(302, $jourRes['status'], 'Jurnal pelaksanaan berhasil dicatat');
    assertSame('used', $pdo->query("SELECT status FROM lesson_plans WHERE id = {$planId}")->fetchColumn(), 'Mencatat jurnal otomatis menandai rencana pembelajaran menjadi used');

    $jourList = $owner->get('/teaching/journals?q=pindah');
    assertTrue(str_contains($jourList['body'], 'PLSV dan latihan pemodelan'), 'Pencarian jurnal menemukan catatan pelaksanaan');

    // 6. Overview, Archive, & Owner Dashboard render cleanly
    assertSame(200, $owner->get('/teaching')['status'], 'Ringkasan Teaching (/teaching) tampil normal (200)');
    assertSame(200, $owner->get('/teaching/archive')['status'], 'Arsip & Template Teaching (/teaching/archive) tampil normal (200)');
    assertSame(200, $owner->get('/teaching/master')['status'], 'Master Data Teaching (/teaching/master) tampil normal (200)');
    assertSame(200, $owner->get("/teaching/plans/{$planId}")['status'], 'Detail Rencana Pembelajaran tampil normal (200)');
    assertSame(404, $owner->get('/teaching/tidak-ada')['status'], 'Owner menerima 404 pada sub-route Teaching yang tidak ada');
    $ownerDash = $owner->get('/');
    assertTrue(str_contains($ownerDash['body'], 'TA 2026/2027 Genap'), 'Dashboard Owner menampilkan periode akademik aktif Teaching');

    // 7. STRICT Family Member Isolation on ALL Teaching endpoints & attached files
    $family = new Phase3HttpClient($baseUrl);
    $fLoginPage = $family->get('/login');
    $family->postForm('/login', [
        '_csrf' => $family->extractCsrf($fLoginPage['body']),
        'username' => 'keluarga',
        'password' => 'KeluargaTeach123!',
    ]);
    $famDash = $family->get('/');
    assertSame(200, $famDash['status'], 'Family Member membuka Dashboard');
    assertTrue(!str_contains($famDash['body'], 'TA 2026/2027 Genap') && !str_contains($famDash['body'], '/teaching/plans'), 'Dashboard Family Member tidak memuat data atau tautan Teaching');
    $famCsrf = $family->extractCsrf($famDash['body']);

    $teachingGetRoutes = [
        '/teaching',
        '/teaching/master',
        '/teaching/schedules',
        '/teaching/schedules/create',
        '/teaching/plans',
        '/teaching/plans/create',
        "/teaching/plans/{$planId}",
        "/teaching/plans/{$planId}/edit",
        '/teaching/journals',
        '/teaching/journals/create',
        '/teaching/archive',
        '/teaching/tidak-ada',
    ];
    foreach ($teachingGetRoutes as $route) {
        assertSame(403, $family->get($route)['status'], "Family Member menerima HTTP 403 pada GET {$route}");
    }

    // Even with valid CSRF, Family Member POST to Teaching endpoints must be 403
    assertSame(403, $family->postForm('/teaching/subjects', ['_csrf' => $famCsrf, 'name' => 'Ilegal'])['status'], 'Family Member ditolak (403) pada POST /teaching/subjects');
    assertSame(403, $family->postForm('/teaching/plans/create', ['_csrf' => $famCsrf, 'title' => 'Ilegal'])['status'], 'Family Member ditolak (403) pada POST /teaching/plans/create');
    assertSame(403, $family->postForm('/teaching/journals/create', ['_csrf' => $famCsrf, 'teaching_date' => '2027-01-12', 'actual_topic' => 'Ilegal'])['status'], 'Family Member ditolak (403) pada POST /teaching/journals/create');
    assertSame(403, $family->get("/documents/{$docId}/download")['status'], 'Family Member ditolak (403) saat mencoba mengunduh lampiran dokumen Teaching');

    // Verify 0 unauthorized rows inserted
    assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn(), 'Tidak ada data mapel yang bocor dari percobaan POST Family Member');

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
