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

final class RecipeController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly RecipeRepository $recipes,
        private readonly ProductRepository $products,
        private readonly IngredientRepository $ingredients,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $productId = $request->query('product_id');
        $search = $request->query('q');

        return Response::html(
            $this->view->render('bakery/recipes/index', [
                'title' => 'Resep Produk',
                'activeNav' => 'bakery_recipes',
                'recipes' => $this->recipes->listAll($productId, $search),
                'products' => $this->products->allActiveProducts(),
                'productFilter' => $productId,
                'searchQuery' => $search,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        return Response::html(
            $this->view->render('bakery/recipes/form', [
                'title' => 'Buat Versi Resep',
                'activeNav' => 'bakery_recipes',
                'products' => $this->products->allActiveProducts(),
                'ingredients' => $this->ingredients->allActive(),
                'recipe' => [
                    'product_id' => $request->query('product_id'),
                    'name' => '',
                    'output_quantity' => '1',
                    'instructions' => '',
                    'is_active' => '1',
                ],
                'items' => [
                    ['ingredient_id' => '', 'quantity' => '', 'notes' => ''],
                ],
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

        $productRaw = $request->postTrimmed('product_id');
        $name = $request->postTrimmed('name');
        $outputRaw = $request->postTrimmed('output_quantity', '1');
        $instructions = $request->postTrimmed('instructions');
        $isActive = $request->post('is_active') === '1' ? 1 : 0;

        $validator = new Validator();
        $validator
            ->required('product_id', $productRaw, 'Produk')
            ->required('name', $name, 'Nama resep')
            ->maxLength('name', $name, 140, 'Nama resep')
            ->maxLength('instructions', $instructions, 5000, 'Instruksi');

        $productId = 0;
        if ($productRaw !== '' && ctype_digit($productRaw) && $this->products->findProductById((int) $productRaw) !== null) {
            $productId = (int) $productRaw;
        } elseif ($productRaw !== '') {
            $validator->addError('product_id', 'Produk tidak ditemukan.');
        }

        $outputMilli = FormatHelper::parseQuantityToMilli($outputRaw);
        if ($outputMilli === null) {
            $validator->addError('output_quantity', 'Jumlah hasil (output) resep harus lebih dari 0.');
        }

        $ingIds = $request->postArray('ingredient_id');
        $qtys = $request->postArray('quantity');
        $notesList = $request->postArray('item_notes');
        $rowCount = max(count($ingIds), count($qtys), count($notesList));

        $formItems = [];
        $parsedItems = [];
        $seenIng = [];

        for ($i = 0; $i < $rowCount; $i++) {
            $iidRaw = trim($ingIds[$i] ?? '');
            $qRaw = trim($qtys[$i] ?? '');
            $nRaw = trim($notesList[$i] ?? '');
            if ($iidRaw === '' && $qRaw === '' && $nRaw === '') {
                continue;
            }
            $formItems[] = ['ingredient_id' => $iidRaw, 'quantity' => $qRaw, 'notes' => $nRaw];

            if (!ctype_digit($iidRaw) || $this->ingredients->findById((int) $iidRaw) === null) {
                $validator->addError('items', 'Pilih bahan baku yang valid pada setiap baris resep.');
                continue;
            }
            $iid = (int) $iidRaw;
            if (isset($seenIng[$iid])) {
                $validator->addError('items', 'Satu bahan baku tidak boleh duplikat dalam satu resep (gabungkan jumlahnya).');
                continue;
            }
            $seenIng[$iid] = true;

            $qMilli = FormatHelper::parseQuantityToMilli($qRaw);
            if ($qMilli === null) {
                $validator->addError('items', 'Kuantitas bahan harus lebih dari 0 (maks 3 desimal).');
                continue;
            }

            $parsedItems[] = [
                'ingredient_id' => $iid,
                'quantity_milli' => $qMilli,
                'notes' => mb_substr($nRaw, 0, 300),
            ];
        }

        if ($parsedItems === []) {
            $validator->addError('items', 'Tambahkan minimal satu bahan baku pada resep.');
        }
        if ($formItems === []) {
            $formItems[] = ['ingredient_id' => '', 'quantity' => '', 'notes' => ''];
        }

        if ($validator->fails()) {
            return Response::html(
                $this->view->render('bakery/recipes/form', [
                    'title' => 'Buat Versi Resep',
                    'activeNav' => 'bakery_recipes',
                    'products' => $this->products->allActiveProducts(),
                    'ingredients' => $this->ingredients->allActive(),
                    'recipe' => [
                        'product_id' => $productRaw,
                        'name' => $name,
                        'output_quantity' => $outputRaw,
                        'instructions' => $instructions,
                        'is_active' => (string) $isActive,
                    ],
                    'items' => $formItems,
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $created = $this->recipes->createVersion([
            'product_id' => $productId,
            'name' => $name,
            'output_quantity_milli' => $outputMilli ?? 1000,
            'instructions' => $instructions,
            'is_active' => $isActive,
            'created_by' => $actorId,
        ], $parsedItems);

        $this->audit->log($actorId, 'recipe.create', 'recipe', $created['id'], 'success', $request, [
            'product_id' => $productId,
            'version_no' => $created['version_no'],
        ]);

        $this->session->flash('success', "Resep versi v{$created['version_no']} berhasil disimpan.");
        return Response::redirect('/bakery/recipes');
    }

    /**
     * @param array<string, string> $params
     */
    public function activate(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);

        try {
            $this->recipes->activateVersion($id);
            $this->audit->log($actorId, 'recipe.activate', 'recipe', $id, 'success', $request);
            $this->session->flash('success', 'Versi resep aktif berhasil diperbarui.');
        } catch (\Throwable $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return Response::redirect('/bakery/recipes');
    }
}
