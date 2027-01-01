<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Shared\FormatHelper;

final class IngredientController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly IngredientRepository $repo,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $search = $request->query('q');
        $active = $request->query('active', '1');
        $lowOnly = $request->query('low') === '1';
        if (!in_array($active, ['1', '0', 'all'], true)) {
            $active = '1';
        }

        $ingParam = $request->query('ingredient_id');
        $movIngId = ($ingParam !== '' && ctype_digit($ingParam)) ? (int) $ingParam : null;

        return Response::html(
            $this->view->render('bakery/ingredients/index', [
                'title' => 'Bahan & Stok',
                'activeNav' => 'bakery_ingredients',
                'ingredients' => $this->repo->listWithStock($search, $active === 'all' ? '' : $active, $lowOnly),
                'allActive' => $this->repo->allActive(),
                'movements' => $this->repo->listMovements($movIngId, 60),
                'searchQuery' => $search,
                'activeFilter' => $active,
                'lowOnly' => $lowOnly,
                'movementIngredientId' => $ingParam,
            ])
        );
    }

    public function store(Request $request): Response
    {
        $actorId = $this->auth->id();
        $name = $request->postTrimmed('name');
        $baseUnit = $request->postTrimmed('base_unit', 'gram');
        $minRaw = $request->postTrimmed('minimum_stock', '0');
        $notes = $request->postTrimmed('notes');

        $minMilli = FormatHelper::parseNonNegativeQuantityToMilli($minRaw);

        if ($name === '' || mb_strlen($name) > 120) {
            $this->session->flash('error', 'Nama bahan wajib diisi (maks 120 karakter).');
            return Response::redirect('/bakery/ingredients');
        }
        if ($baseUnit === '' || mb_strlen($baseUnit) > 30) {
            $this->session->flash('error', 'Satuan dasar bahan wajib diisi (mis. gram, ml, pcs).');
            return Response::redirect('/bakery/ingredients');
        }
        if ($minMilli === null) {
            $this->session->flash('error', 'Stok minimum harus angka >= 0 (maks 3 desimal).');
            return Response::redirect('/bakery/ingredients');
        }
        if ($this->repo->nameExists($name)) {
            $this->session->flash('error', "Bahan \"{$name}\" sudah terdaftar.");
            return Response::redirect('/bakery/ingredients');
        }

        $id = $this->repo->create([
            'name' => $name,
            'base_unit' => $baseUnit,
            'minimum_stock_milli' => $minMilli,
            'notes' => mb_substr($notes, 0, 500),
        ]);
        $this->audit->log($actorId, 'ingredient.create', 'ingredient', $id, 'success', $request);
        $this->session->flash('success', "Bahan \"{$name}\" berhasil ditambahkan.");
        return Response::redirect('/bakery/ingredients');
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $ingredient = $this->repo->findById($id);
        if ($ingredient === null) {
            return Response::html($this->view->render('errors/error', [
                'title' => '404 — Bahan Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Bahan Tidak Ditemukan',
                'message' => 'Data bahan baku tidak tersedia.',
            ]), 404);
        }

        return Response::html(
            $this->view->render('bakery/ingredients/edit', [
                'title' => 'Edit Bahan Baku',
                'activeNav' => 'bakery_ingredients',
                'ingredient' => $ingredient,
                'errors' => [],
            ])
        );
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $ingredient = $this->repo->findById($id);
        if ($ingredient === null) {
            $this->session->flash('error', 'Bahan tidak ditemukan.');
            return Response::redirect('/bakery/ingredients');
        }

        $name = $request->postTrimmed('name');
        $baseUnit = $request->postTrimmed('base_unit');
        $minRaw = $request->postTrimmed('minimum_stock', '0');
        $notes = $request->postTrimmed('notes');

        $validator = new Validator();
        $validator
            ->required('name', $name, 'Nama bahan')
            ->maxLength('name', $name, 120, 'Nama bahan')
            ->required('base_unit', $baseUnit, 'Satuan dasar')
            ->maxLength('base_unit', $baseUnit, 30, 'Satuan dasar')
            ->maxLength('notes', $notes, 500, 'Catatan');

        $minMilli = FormatHelper::parseNonNegativeQuantityToMilli($minRaw);
        if ($minMilli === null) {
            $validator->addError('minimum_stock', 'Stok minimum harus angka >= 0.');
        }
        if (!$validator->fails() && $this->repo->nameExists($name, $id)) {
            $validator->addError('name', 'Nama bahan sudah digunakan bahan lain.');
        }

        if ($validator->fails()) {
            return Response::html(
                $this->view->render('bakery/ingredients/edit', [
                    'title' => 'Edit Bahan Baku',
                    'activeNav' => 'bakery_ingredients',
                    'ingredient' => array_merge($ingredient, [
                        'name' => $name,
                        'base_unit' => $baseUnit,
                        'minimum_stock_input' => $minRaw,
                        'notes' => $notes,
                    ]),
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $this->repo->update($id, [
            'name' => $name,
            'base_unit' => $baseUnit,
            'minimum_stock_milli' => $minMilli ?? 0,
            'notes' => $notes,
        ]);
        $this->audit->log($actorId, 'ingredient.update', 'ingredient', $id, 'success', $request);
        $this->session->flash('success', 'Data bahan baku berhasil diperbarui.');
        return Response::redirect('/bakery/ingredients');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleStatus(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $ing = $this->repo->findById($id);
        if ($ing === null) {
            $this->session->flash('error', 'Bahan tidak ditemukan.');
            return Response::redirect('/bakery/ingredients');
        }

        $next = (int) $ing['is_active'] !== 1;
        $this->repo->setActive($id, $next);
        $this->audit->log($actorId, 'ingredient.status_change', 'ingredient', $id, 'success', $request, ['is_active' => $next]);
        $this->session->flash('success', 'Status bahan baku berhasil diperbarui.');
        return Response::redirect('/bakery/ingredients');
    }

    public function adjustStock(Request $request): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        $ingRaw = $request->postTrimmed('ingredient_id');
        $type = $request->postTrimmed('movement_type');
        $qtyRaw = $request->postTrimmed('quantity');
        $costRaw = $request->postTrimmed('unit_cost');
        $reason = $request->postTrimmed('reason');

        if (!ctype_digit($ingRaw)) {
            $this->session->flash('error', 'Pilih bahan baku yang valid.');
            return Response::redirect('/bakery/ingredients');
        }

        $qtyMilli = FormatHelper::parseQuantityToMilli($qtyRaw);
        if ($qtyMilli === null) {
            $this->session->flash('error', 'Kuantitas mutasi harus lebih dari 0 (maks 3 desimal).');
            return Response::redirect('/bakery/ingredients');
        }

        $unitCost = null;
        if ($costRaw !== '') {
            $parsedCost = FormatHelper::parseRupiah($costRaw);
            if ($parsedCost === null) {
                $this->session->flash('error', 'Harga satuan harus berupa angka Rupiah >= 0.');
                return Response::redirect('/bakery/ingredients');
            }
            $unitCost = $parsedCost;
        }

        try {
            $moveId = $this->repo->recordManualMovement((int) $ingRaw, $type, $qtyMilli, $unitCost, $reason, $actorId);
            $this->audit->log($actorId, 'stock.manual_adjustment', 'stock_movement', $moveId, 'success', $request, [
                'ingredient_id' => (int) $ingRaw,
                'movement_type' => $type,
                'quantity_milli' => $qtyMilli,
                'reason' => $reason,
            ]);
            $this->session->flash('success', 'Mutasi stok berhasil dicatat ke ledger stok.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/ingredients');
    }
}
