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

final class CustomerController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly CustomerRepository $repo,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $search = $request->query('q');
        $activeFilter = $request->query('active', '1');
        if (!in_array($activeFilter, ['1', '0', 'all'], true)) {
            $activeFilter = '1';
        }

        return Response::html(
            $this->view->render('bakery/customers/index', [
                'title' => 'Pelanggan Bakery',
                'activeNav' => 'bakery_customers',
                'customers' => $this->repo->list($search, $activeFilter === 'all' ? '' : $activeFilter),
                'searchQuery' => $search,
                'activeFilter' => $activeFilter,
            ])
        );
    }

    public function createForm(Request $request): Response
    {
        return Response::html(
            $this->view->render('bakery/customers/form', [
                'title' => 'Tambah Pelanggan',
                'activeNav' => 'bakery_customers',
                'mode' => 'create',
                'action' => '/bakery/customers/create',
                'customer' => [
                    'name' => '',
                    'phone' => '',
                    'email' => '',
                    'address' => '',
                    'notes' => '',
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

        [$data, $errors] = $this->validateInput($request);
        if ($errors !== []) {
            return Response::html(
                $this->view->render('bakery/customers/form', [
                    'title' => 'Tambah Pelanggan',
                    'activeNav' => 'bakery_customers',
                    'mode' => 'create',
                    'action' => '/bakery/customers/create',
                    'customer' => $data,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $data['created_by'] = $actorId;
        $id = $this->repo->create($data);
        $this->audit->log($actorId, 'customer.create', 'customer', $id, 'success', $request);

        $this->session->flash('success', 'Data pelanggan berhasil ditambahkan.');
        return Response::redirect('/bakery/customers');
    }

    /**
     * @param array<string, string> $params
     */
    public function editForm(Request $request, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            return $this->notFound();
        }

        return Response::html(
            $this->view->render('bakery/customers/form', [
                'title' => 'Edit Pelanggan',
                'activeNav' => 'bakery_customers',
                'mode' => 'edit',
                'action' => '/bakery/customers/' . $id . '/edit',
                'customer' => $customer,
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
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            return $this->notFound();
        }

        [$data, $errors] = $this->validateInput($request);
        if ($errors !== []) {
            $data['id'] = $id;
            return Response::html(
                $this->view->render('bakery/customers/form', [
                    'title' => 'Edit Pelanggan',
                    'activeNav' => 'bakery_customers',
                    'mode' => 'edit',
                    'action' => '/bakery/customers/' . $id . '/edit',
                    'customer' => $data,
                    'errors' => $errors,
                ]),
                422
            );
        }

        $this->repo->update($id, $data);
        $this->audit->log($actorId, 'customer.update', 'customer', $id, 'success', $request);

        $this->session->flash('success', 'Data pelanggan berhasil diperbarui.');
        return Response::redirect('/bakery/customers');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleStatus(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $id = (int) ($params['id'] ?? 0);
        $customer = $this->repo->findById($id);
        if ($customer === null) {
            $this->session->flash('error', 'Pelanggan tidak ditemukan.');
            return Response::redirect('/bakery/customers');
        }

        $next = (int) $customer['is_active'] !== 1;
        $this->repo->setActive($id, $next);
        $this->audit->log($actorId, 'customer.status_change', 'customer', $id, 'success', $request, [
            'is_active' => $next,
        ]);

        $this->session->flash('success', 'Status pelanggan berhasil diperbarui.');
        return Response::redirect('/bakery/customers');
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function validateInput(Request $request): array
    {
        $data = [
            'name' => $request->postTrimmed('name'),
            'phone' => $request->postTrimmed('phone'),
            'email' => $request->postTrimmed('email'),
            'address' => $request->postTrimmed('address'),
            'notes' => $request->postTrimmed('notes'),
        ];

        $validator = new Validator();
        $validator
            ->required('name', $data['name'], 'Nama pelanggan')
            ->maxLength('name', $data['name'], 140, 'Nama pelanggan')
            ->maxLength('phone', $data['phone'], 40, 'Nomor kontak')
            ->maxLength('email', $data['email'], 140, 'Email')
            ->maxLength('address', $data['address'], 400, 'Alamat')
            ->maxLength('notes', $data['notes'], 1000, 'Catatan');

        if ($data['email'] !== '' && filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            $validator->addError('email', 'Format email tidak valid.');
        }

        return [$data, $validator->errors()];
    }

    private function notFound(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '404 — Pelanggan Tidak Ditemukan',
                'code' => 404,
                'heading' => 'Pelanggan Tidak Ditemukan',
                'message' => 'Data pelanggan yang dicari tidak tersedia.',
            ]),
            404
        );
    }
}
