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

final class ProductController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly ProductRepository $repo,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $search = $request->query('q');
        $categoryId = $request->query('category_id');
        $activeFilter = $request->query('active', '1');
        if (!in_array($activeFilter, ['1', '0', 'all'], true)) {
            $activeFilter = '1';
        }

        return Response::html(
            $this->view->render('bakery/products/index', [
                'title' => 'Produk & Kategori',
                'activeNav' => 'bakery_products',
                'products' => $this->repo->listProducts($search, $categoryId, $activeFilter === 'all' ? '' : $activeFilter),
                'categories' => $this->repo->listCategories(false),
                'searchQuery' => $search,
                'categoryFilter' => $categoryId,
                'activeFilter' => $activeFilter,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        return Response::html(
            $this->view->render('bakery/products/form', [
                'title' => 'Tambah Produk',
                'activeNav' => 'bakery_products',
                'mode' => 'create',
                'action' => '/bakery/products/create',
                'product' => [
                    'name' => '',
                    'sku' => '',
                    'category_id' => '',
                    'unit_name' => 'pcs',
                    'selling_price' => '',
                    'description' => '',
                ],
                'categories' => $this->repo->listCategories(true),
                'errors' => [],
            ])
        );
    }

    public function store(Request $request): Response
    {
        $actorId = $this->auth->id();
        if ($actorId === null) {
            return Response::redirect('/login');
        }

        [$data, $errors, $form] = $this->validateProductInput($request, null);
        if ($errors !== []) {
            return Response::html(
                $this->view->render('bakery/products/form', [
                    'title' => 'Tambah Produk',
                    'activeNav' => 'bakery_products',
                    'mode' => 'create',
                    'action' => '/bakery/products/create',
                    'product' => $form,
                    'categories' => $this->repo->listCategories(true),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $data['created_by'] = $actorId;
        $id = $this->repo->createProduct($data);
        $this->audit->log($actorId, 'product.create', 'product', $id, 'success', $request, [
            'selling_price' => $data['selling_price'],
        ]);

        $this->session->flash('success', 'Produk baru berhasil ditambahkan ke katalog.');
        return Response::redirect('/bakery/products');
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $product = $this->repo->findProductById($id);
        if ($product === null) {
            return $this->notFound();
        }

        return Response::html(
            $this->view->render('bakery/products/form', [
                'title' => 'Edit Produk',
                'activeNav' => 'bakery_products',
                'mode' => 'edit',
                'action' => '/bakery/products/' . $id . '/edit',
                'product' => $product,
                'categories' => $this->repo->listCategories(false),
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
        $product = $this->repo->findProductById($id);
        if ($product === null) {
            return $this->notFound();
        }

        [$data, $errors, $form] = $this->validateProductInput($request, $id);
        if ($errors !== []) {
            $form['id'] = $id;
            return Response::html(
                $this->view->render('bakery/products/form', [
                    'title' => 'Edit Produk',
                    'activeNav' => 'bakery_products',
                    'mode' => 'edit',
                    'action' => '/bakery/products/' . $id . '/edit',
                    'product' => $form,
                    'categories' => $this->repo->listCategories(false),
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->repo->updateProduct($id, $data);
        $this->audit->log($actorId, 'product.update', 'product', $id, 'success', $request, [
            'old_price' => (int) $product['selling_price'],
            'new_price' => (int) $data['selling_price'],
        ]);

        $this->session->flash('success', 'Produk berhasil diperbarui (harga pesanan lama tetap terjaga sebagai snapshot).');
        return Response::redirect('/bakery/products');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleStatus(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $product = $this->repo->findProductById($id);
        if ($product === null) {
            $this->session->flash('error', 'Produk tidak ditemukan.');
            return Response::redirect('/bakery/products');
        }

        $next = (int) $product['is_active'] !== 1;
        $this->repo->setProductActive($id, $next);
        $this->audit->log($actorId, 'product.status_change', 'product', $id, 'success', $request, ['is_active' => $next]);

        $this->session->flash('success', 'Status produk berhasil diperbarui.');
        return Response::redirect('/bakery/products');
    }

    public function storeCategory(Request $request): Response
    {
        $actorId = $this->auth->id();
        $name = $request->postTrimmed('category_name');
        $desc = $request->postTrimmed('category_description');

        if ($name === '' || mb_strlen($name) > 80) {
            $this->session->flash('error', 'Nama kategori wajib diisi (maks 80 karakter).');
            return Response::redirect('/bakery/products');
        }

        if ($this->repo->findCategoryByName($name) !== null) {
            $this->session->flash('error', 'Nama kategori sudah ada.');
            return Response::redirect('/bakery/products');
        }

        $id = $this->repo->createCategory($name, $desc);
        $this->audit->log($actorId, 'product_category.create', 'product_category', $id, 'success', $request);

        $this->session->flash('success', "Kategori \"{$name}\" berhasil ditambahkan.");
        return Response::redirect('/bakery/products');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleCategoryStatus(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $cat = $this->repo->findCategoryById($id);
        if ($cat === null) {
            $this->session->flash('error', 'Kategori tidak ditemukan.');
            return Response::redirect('/bakery/products');
        }

        $next = (int) $cat['is_active'] !== 1;
        $this->repo->setCategoryActive($id, $next);
        $this->audit->log($actorId, 'product_category.status_change', 'product_category', $id, 'success', $request, ['is_active' => $next]);

        $this->session->flash('success', 'Status kategori berhasil diperbarui.');
        return Response::redirect('/bakery/products');
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    private function validateProductInput(Request $request, ?int $excludeId): array
    {
        $name = $request->postTrimmed('name');
        $sku = $request->postTrimmed('sku');
        $catRaw = $request->postTrimmed('category_id');
        $unitName = $request->postTrimmed('unit_name', 'pcs');
        $priceRaw = $request->postTrimmed('selling_price');
        $description = $request->postTrimmed('description');

        $validator = new Validator();
        $validator
            ->required('name', $name, 'Nama produk')
            ->maxLength('name', $name, 140, 'Nama produk')
            ->maxLength('sku', $sku, 50, 'SKU')
            ->required('unit_name', $unitName, 'Satuan')
            ->maxLength('unit_name', $unitName, 30, 'Satuan')
            ->required('selling_price', $priceRaw, 'Harga jual')
            ->maxLength('description', $description, 1500, 'Deskripsi');

        $price = FormatHelper::parseRupiah($priceRaw);
        if ($priceRaw !== '' && $price === null) {
            $validator->addError('selling_price', 'Harga jual harus berupa angka Rupiah bulat (>= 0).');
        }

        if ($sku !== '' && $this->repo->findProductBySku($sku, $excludeId) !== null) {
            $validator->addError('sku', 'SKU sudah digunakan produk lain.');
        }

        $catId = null;
        if ($catRaw !== '' && ctype_digit($catRaw)) {
            if ($this->repo->findCategoryById((int) $catRaw) !== null) {
                $catId = (int) $catRaw;
            } else {
                $validator->addError('category_id', 'Kategori tidak ditemukan.');
            }
        }

        $form = [
            'name' => $name,
            'sku' => $sku,
            'category_id' => $catRaw,
            'unit_name' => $unitName,
            'selling_price' => $priceRaw,
            'description' => $description,
        ];

        $data = [
            'name' => $name,
            'sku' => $sku,
            'category_id' => $catId,
            'unit_name' => $unitName,
            'selling_price' => $price ?? 0,
            'description' => $description,
        ];

        return [$data, $validator->errors(), $form];
    }

    private function notFound(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Produk Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Produk Tidak Ditemukan',
                'message' => 'Produk yang dicari tidak tersedia.',
            ]),
            404
        );
    }
}
