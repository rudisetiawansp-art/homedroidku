<?php

declare(strict_types=1);

namespace App\Shared;

final class Navigation
{
    /**
     * @param array<string, mixed>|null $user
     * @return list<array{label: string, href: string, key: string, section: string, badge?: string}>
     */
    public static function sidebarItems(?array $user): array
    {
        if ($user === null) {
            return [];
        }

        $isOwner = ($user['role'] ?? '') === 'owner';

        $items = [
            ['label' => 'Beranda', 'href' => '/', 'key' => 'dashboard', 'section' => 'utama'],
            ['label' => 'Agenda & Kalender', 'href' => '/calendar', 'key' => 'calendar', 'section' => 'utama'],
            ['label' => 'Tugas', 'href' => '/tasks', 'key' => 'tasks', 'section' => 'utama'],
            ['label' => 'AI Assistant', 'href' => '/ai', 'key' => 'ai', 'section' => 'utama'],
        ];

        if ($isOwner) {
            $items[] = ['label' => 'Ringkasan', 'href' => '/teaching', 'key' => 'teaching', 'section' => 'teaching'];
            $items[] = ['label' => 'Jadwal Mengajar', 'href' => '/teaching/schedules', 'key' => 'teaching_schedules', 'section' => 'teaching'];
            $items[] = ['label' => 'Perencanaan', 'href' => '/teaching/plans', 'key' => 'teaching_plans', 'section' => 'teaching'];
            $items[] = ['label' => 'Jurnal', 'href' => '/teaching/journals', 'key' => 'teaching_journals', 'section' => 'teaching'];
            $items[] = ['label' => 'Arsip & Template', 'href' => '/teaching/archive', 'key' => 'teaching_archive', 'section' => 'teaching'];
            $items[] = ['label' => 'Periode, Mapel & Kelas', 'href' => '/teaching/master', 'key' => 'teaching_master', 'section' => 'teaching'];
        }

        // Bakery Workspace (Owner + Family Member)
        $items[] = ['label' => 'Ringkasan', 'href' => '/bakery', 'key' => 'bakery', 'section' => 'bakery'];
        $items[] = ['label' => 'Pelanggan', 'href' => '/bakery/customers', 'key' => 'bakery_customers', 'section' => 'bakery'];
        $items[] = ['label' => 'Produk & Kategori', 'href' => '/bakery/products', 'key' => 'bakery_products', 'section' => 'bakery'];
        $items[] = ['label' => 'Pesanan', 'href' => '/bakery/orders', 'key' => 'bakery_orders', 'section' => 'bakery'];
        $items[] = ['label' => 'Pembayaran', 'href' => '/bakery/payments', 'key' => 'bakery_payments', 'section' => 'bakery'];
        $items[] = ['label' => 'Produksi', 'href' => '/bakery/production', 'key' => 'bakery_production', 'section' => 'bakery'];
        $items[] = ['label' => 'Resep', 'href' => '/bakery/recipes', 'key' => 'bakery_recipes', 'section' => 'bakery'];
        $items[] = ['label' => 'Bahan & Stok', 'href' => '/bakery/ingredients', 'key' => 'bakery_ingredients', 'section' => 'bakery'];
        $items[] = ['label' => 'Pembelian Bahan', 'href' => '/bakery/purchases', 'key' => 'bakery_purchases', 'section' => 'bakery'];
        $items[] = ['label' => 'Pengeluaran', 'href' => '/bakery/expenses', 'key' => 'bakery_expenses', 'section' => 'bakery'];
        $items[] = ['label' => 'Laporan', 'href' => '/bakery/reports', 'key' => 'bakery_reports', 'section' => 'bakery'];

        if ($isOwner) {
            $items[] = ['label' => 'Dokumen Privat', 'href' => '/documents', 'key' => 'documents', 'section' => 'admin'];
            $items[] = ['label' => 'Pengguna', 'href' => '/users', 'key' => 'users', 'section' => 'admin'];
            $items[] = ['label' => 'Pengaturan', 'href' => '/settings', 'key' => 'settings', 'section' => 'admin'];
        }

        return $items;
    }

    /**
     * Compact bottom nav for mobile (<=768px).
     *
     * @param array<string, mixed>|null $user
     * @return list<array{label: string, href: string, key: string}>
     */
    public static function mobileBottomItems(?array $user): array
    {
        if ($user === null) {
            return [];
        }

        $isOwner = ($user['role'] ?? '') === 'owner';

        $items = [
            ['label' => 'Beranda', 'href' => '/', 'key' => 'dashboard'],
            ['label' => 'Agenda', 'href' => '/calendar', 'key' => 'calendar'],
            ['label' => 'Pesanan', 'href' => '/bakery/orders', 'key' => 'bakery_orders'],
            ['label' => 'Produksi', 'href' => '/bakery/production', 'key' => 'bakery_production'],
        ];

        if ($isOwner) {
            $items[] = ['label' => 'Pengaturan', 'href' => '/settings', 'key' => 'settings'];
        } else {
            $items[] = ['label' => 'Bakery', 'href' => '/bakery', 'key' => 'bakery'];
        }

        return $items;
    }
}
