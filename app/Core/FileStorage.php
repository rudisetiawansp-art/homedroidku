<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class FileStorage
{
    /**
     * Allowed extensions => canonical MIME types.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain'],
        'md' => ['text/markdown', 'text/plain'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
    ];

    public function __construct(private readonly Config $config)
    {
    }

    public function uploadsBaseDir(): string
    {
        $dir = $this->config->storagePath('uploads');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori uploads: {$dir}");
        }
        return $dir;
    }

    /**
     * Validate and store an uploaded file outside the deployment directory.
     *
     * @param array<string, mixed> $file Entry from $_FILES
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   original_name?: string,
     *   stored_name?: string,
     *   storage_path?: string,
     *   mime_type?: string,
     *   size_bytes?: int,
     *   checksum_sha256?: string
     * }
     */
    public function storeUploadedFile(array $file): array
    {
        $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => $this->uploadErrorMessage($uploadError)];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $originalName = trim((string) ($file['name'] ?? ''));
        if ($tmpPath === '' || !is_file($tmpPath) || $originalName === '') {
            return ['ok' => false, 'error' => 'File unggahan tidak ditemukan.'];
        }

        $maxBytes = $this->config->getInt('upload_max_bytes', 10485760);
        $size = filesize($tmpPath);
        if ($size === false || $size <= 0) {
            return ['ok' => false, 'error' => 'File kosong tidak diperbolehkan.'];
        }
        if ($size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 1);
            return ['ok' => false, 'error' => "Ukuran file melebihi batas maksimal ({$maxMb} MB)."];
        }

        $cleanOriginal = basename(str_replace('\\', '/', $originalName));
        $ext = strtolower(pathinfo($cleanOriginal, PATHINFO_EXTENSION));
        if ($ext === '' || !isset(self::ALLOWED_TYPES[$ext])) {
            return [
                'ok' => false,
                'error' => 'Tipe file tidak diizinkan. Gunakan PDF, PNG, JPG, WebP, TXT, CSV, MD, DOCX, XLSX, atau PPTX.',
            ];
        }

        // Server-side MIME & magic-byte signature validation (never trust client Content-Type)
        $detectedMime = $this->detectAndVerifyMime($tmpPath, $ext);
        if ($detectedMime === null) {
            return [
                'ok' => false,
                'error' => 'Isi file tidak sesuai dengan ekstensi atau mengandung format yang tidak diizinkan.',
            ];
        }

        $subDir = gmdate('Y') . DIRECTORY_SEPARATOR . gmdate('m');
        $targetDir = $this->uploadsBaseDir() . DIRECTORY_SEPARATOR . $subDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException("Gagal membuat direktori penyimpanan: {$targetDir}");
        }

        $storedName = $this->uuidV4() . '.' . $ext;
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $subDir) . '/' . $storedName;
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $storedName;

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $destPath)
            : rename($tmpPath, $destPath);

        if (!$moved) {
            return ['ok' => false, 'error' => 'Gagal menyimpan file ke penyimpanan privat.'];
        }

        @chmod($destPath, 0640);
        $checksum = hash_file('sha256', $destPath) ?: null;

        return [
            'ok' => true,
            'original_name' => mb_substr($cleanOriginal, 0, 200),
            'stored_name' => $storedName,
            'storage_path' => $relativePath,
            'mime_type' => $detectedMime,
            'size_bytes' => $size,
            'checksum_sha256' => $checksum,
        ];
    }

    /**
     * Resolve a relative storage_path safely inside uploadsBaseDir (prevents path traversal).
     */
    public function resolveSafePath(string $relativePath): ?string
    {
        $base = realpath($this->uploadsBaseDir());
        if ($base === false) {
            return null;
        }
        $candidate = $base . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath), DIRECTORY_SEPARATOR);
        $real = realpath($candidate);
        if ($real === false || !is_file($real)) {
            return null;
        }
        $basePrefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($real, $basePrefix)) {
            return null;
        }
        return $real;
    }

    public function deleteFile(string $relativePath): void
    {
        $real = $this->resolveSafePath($relativePath);
        if ($real !== null && is_file($real)) {
            @unlink($real);
        }
    }

    /**
     * Detect canonical MIME type using finfo (when available) + strict magic-byte verification.
     */
    private function detectAndVerifyMime(string $path, string $ext): ?string
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return null;
        }
        $head = fread($fh, 512);
        fclose($fh);
        if ($head === false || $head === '') {
            return null;
        }

        // Verify finfo if extension is enabled
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $finfoMime = finfo_file($finfo, $path);
                finfo_close($finfo);
                if (is_string($finfoMime) && $finfoMime !== '' && $finfoMime !== 'application/octet-stream') {
                    $allowedMimes = self::ALLOWED_TYPES[$ext];
                    if (!in_array($finfoMime, $allowedMimes, true)) {
                        // Allow text/plain for csv/md and application/zip for OOXML
                        $isOoxml = in_array($ext, ['docx', 'xlsx', 'pptx'], true) && $finfoMime === 'application/zip';
                        if (!$isOoxml) {
                            return null;
                        }
                    }
                }
            }
        }

        return match ($ext) {
            'pdf' => str_starts_with($head, '%PDF-') ? 'application/pdf' : null,
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n") ? 'image/png' : null,
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF") ? 'image/jpeg' : null,
            'webp' => (strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP')
                ? 'image/webp'
                : null,
            'docx', 'xlsx', 'pptx' => $this->verifyOoxmlSignature($head, $ext),
            'txt', 'csv', 'md' => $this->verifyPlainText($path, $ext),
            default => null,
        };
    }

    private function verifyOoxmlSignature(string $head, string $ext): ?string
    {
        if (!str_starts_with($head, "PK\x03\x04")) {
            return null;
        }
        return self::ALLOWED_TYPES[$ext][0];
    }

    private function verifyPlainText(string $path, string $ext): ?string
    {
        $sample = file_get_contents($path, false, null, 0, 8192);
        if ($sample === false) {
            return null;
        }
        // Reject binary/executable files (NUL bytes, ELF, PE/MZ, Mach-O)
        if (str_contains($sample, "\x00")) {
            return null;
        }
        if (
            str_starts_with($sample, 'MZ')
            || str_starts_with($sample, "\x7FELF")
            || str_starts_with($sample, '%PDF-')
            || str_starts_with($sample, "PK\x03\x04")
        ) {
            return null;
        }
        // Reject disguised PHP/HTML script payloads
        if (preg_match('/<\?(php|=)|<!DOCTYPE\s+html|<html\b|<script\b/i', $sample) === 1) {
            return null;
        }

        return match ($ext) {
            'csv' => 'text/csv',
            'md' => 'text/markdown',
            default => 'text/plain',
        };
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas server.',
            UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian. Silakan coba lagi.',
            UPLOAD_ERR_NO_FILE => 'Silakan pilih file untuk diunggah.',
            default => 'Terjadi kesalahan saat mengunggah file.',
        };
    }
}
