<?php

declare(strict_types=1);

namespace App\Modules\Ai;

use App\Core\Config;
use App\Core\DateTimeHelper;

final class AiService
{
    /** @var array<string, array{label: string, workspace: string, system: string}> */
    public const FEATURES = [
        // Teaching Assistant (Owner-only)
        'lesson_outline' => [
            'label' => 'Outline Rencana Pembelajaran',
            'workspace' => 'teaching',
            'system' => 'Anda adalah asisten guru berbahasa Indonesia. Susun draft outline perencanaan pembelajaran yang ringkas, terstruktur (Tujuan, Materi, Aktivitas Pendahuluan/Inti/Penutup, Rencana Asesmen). Jangan meminta atau mencantumkan data pribadi siswa. Output hanya berupa draft.',
        ],
        'activity_variations' => [
            'label' => 'Variasi Aktivitas & Pertanyaan Pemantik',
            'workspace' => 'teaching',
            'system' => 'Anda adalah asisten guru berbahasa Indonesia. Berikan 3 variasi aktivitas belajar yang aplikatif dan 5 pertanyaan pemantik untuk kelas. Tanpa data pribadi siswa. Output berupa draft.',
        ],
        'assessment_clarifier' => [
            'label' => 'Perjelas Tujuan & Asesmen',
            'workspace' => 'teaching',
            'system' => 'Anda adalah asisten guru berbahasa Indonesia. Bantu merumuskan tujuan pembelajaran yang terukur dan rubrik asesmen singkat yang jelas. Output berupa draft.',
        ],
        'notes_summary' => [
            'label' => 'Ringkas Catatan Mengajar',
            'workspace' => 'teaching',
            'system' => 'Anda adalah asisten guru berbahasa Indonesia. Ringkas catatan atau refleksi pembelajaran yang diberikan menjadi poin-poin tindak lanjut yang rapi. Output berupa draft.',
        ],

        // Bakery Assistant (Owner + Family Member)
        'product_description' => [
            'label' => 'Draft Deskripsi Produk',
            'workspace' => 'bakery',
            'system' => 'Anda adalah asisten toko kue rumahan (made-to-order) berbahasa Indonesia. Buat draft deskripsi produk yang hangat, jelas, dan informatif untuk katalog/WhatsApp (versi singkat dan versi lengkap). Jangan mengarang klaim kesehatan. Output berupa draft.',
        ],
        'production_grouping' => [
            'label' => 'Saran Pengelompokan Produksi',
            'workspace' => 'bakery',
            'system' => 'Anda adalah asisten operasional bakery berbahasa Indonesia. Analisis daftar antrean produksi anonim berikut dan sarankan pengelompokan batch produksi berdasarkan jenis produk dan urutan batas waktu pengambilan. Jangan membuat perubahan otomatis. Output berupa draft.',
        ],
        'order_summary' => [
            'label' => 'Ringkasan Pesanan Aktif',
            'workspace' => 'bakery',
            'system' => 'Anda adalah asisten operasional bakery berbahasa Indonesia. Buat ringkasan harian yang mudah dibaca dari daftar pesanan aktif anonim (prioritas pengambilan, pesanan yang masih ada sisa tagihan). Output berupa draft.',
        ],
        'sales_report_summary' => [
            'label' => 'Ringkasan Tren Penjualan & Kas',
            'workspace' => 'bakery',
            'system' => 'Anda adalah analis bisnis bakery rumahan berbahasa Indonesia. Berikan ringkasan objektif dari angka agregat penjualan bruto, arus kas aktual, piutang, pengeluaran, dan HPP tercatat. Jangan menyamakan omzet dengan laba bersih. Output berupa draft.',
        ],
    ];

    public function __construct(
        private readonly Config $config,
        private readonly AiProviderInterface $provider,
        private readonly AiUsageRepository $usage
    ) {
    }

    public function provider(): AiProviderInterface
    {
        return $this->provider;
    }

    /**
     * @param array<string, mixed> $user
     * @return array{ok: bool, status_code: int, draft?: string, error?: string, error_code?: string}
     */
    public function generateDraft(array $user, string $workspace, string $featureKey, string $promptText): array
    {
        $userId = (int) $user['id'];
        $isOwner = ($user['role'] ?? '') === 'owner';

        if (!isset(self::FEATURES[$featureKey]) || self::FEATURES[$featureKey]['workspace'] !== $workspace) {
            return [
                'ok' => false,
                'status_code' => 422,
                'error_code' => 'INVALID_FEATURE',
                'error' => 'Fitur AI yang dipilih tidak valid.',
            ];
        }

        // Strict backend authorization: Teaching AI is Owner-only
        if ($workspace === 'teaching' && !$isOwner) {
            $this->usage->record(
                $userId,
                'teaching',
                $featureKey,
                $this->provider->providerKey(),
                $this->provider->modelKey(),
                'blocked',
                0,
                0,
                0,
                'FORBIDDEN_WORKSPACE'
            );
            return [
                'ok' => false,
                'status_code' => 403,
                'error_code' => 'FORBIDDEN_WORKSPACE',
                'error' => 'Akses ditolak. Teaching AI Assistant hanya untuk Owner.',
            ];
        }

        $trimmedPrompt = trim($promptText);
        if ($trimmedPrompt === '') {
            return [
                'ok' => false,
                'status_code' => 422,
                'error_code' => 'EMPTY_PROMPT',
                'error' => 'Masukkan konteks atau catatan yang ingin dibantu oleh AI.',
            ];
        }

        if (mb_strlen($trimmedPrompt) > 4000) {
            $trimmedPrompt = mb_substr($trimmedPrompt, 0, 4000);
        }

        // Per-user hourly rate limit
        $limitPerHour = $this->config->getInt('ai_rate_limit_per_hour', 20);
        $sinceUtc = DateTimeHelper::utcFromOffsetSeconds(-3600);
        $recentCalls = $this->usage->countUserCallsSince($userId, $sinceUtc);
        if ($recentCalls >= $limitPerHour) {
            $this->usage->record(
                $userId,
                $workspace,
                $featureKey,
                $this->provider->providerKey(),
                $this->provider->modelKey(),
                'blocked',
                mb_strlen($trimmedPrompt),
                0,
                0,
                'RATE_LIMITED'
            );
            return [
                'ok' => false,
                'status_code' => 429,
                'error_code' => 'RATE_LIMITED',
                'error' => "Batas penggunaan AI ({$limitPerHour} permintaan/jam) tercapai. Silakan coba lagi nanti.",
            ];
        }

        $system = self::FEATURES[$featureKey]['system'];
        $startMs = (int) round(microtime(true) * 1000);
        $result = $this->provider->generate($system, $trimmedPrompt);
        $durationMs = max(0, ((int) round(microtime(true) * 1000)) - $startMs);

        if (!$result['ok']) {
            $errCode = (string) ($result['error_code'] ?? 'PROVIDER_ERROR');
            $this->usage->record(
                $userId,
                $workspace,
                $featureKey,
                $this->provider->providerKey(),
                $this->provider->modelKey(),
                'error',
                mb_strlen($trimmedPrompt),
                0,
                $durationMs,
                $errCode
            );
            return [
                'ok' => false,
                'status_code' => 503,
                'error_code' => $errCode,
                'error' => (string) ($result['error_message'] ?? 'Provider AI sedang tidak tersedia.'),
            ];
        }

        $draft = (string) ($result['text'] ?? '');
        $this->usage->record(
            $userId,
            $workspace,
            $featureKey,
            $this->provider->providerKey(),
            $this->provider->modelKey(),
            'success',
            mb_strlen($trimmedPrompt),
            mb_strlen($draft),
            $durationMs,
            null
        );

        return [
            'ok' => true,
            'status_code' => 200,
            'draft' => $draft,
        ];
    }
}
