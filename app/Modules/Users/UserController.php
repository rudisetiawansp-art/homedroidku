<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class UserController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly UserRepository $repo,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::html(
            $this->view->render('users/index', [
                'title' => 'Manajemen Pengguna',
                'activeNav' => 'users',
                'users' => $this->repo->all(),
                'form' => ['full_name' => '', 'username' => '', 'role' => 'family_member'],
                'errors' => [],
            ])
        );
    }

    public function store(Request $request): Response
    {
        $actorId = $this->auth->id();
        $fullName = $request->postTrimmed('full_name');
        $username = $request->postTrimmed('username');
        $password = $request->post('password');
        $role = $request->postTrimmed('role', 'family_member');

        $validator = new Validator();
        $validator
            ->required('full_name', $fullName, 'Nama lengkap')
            ->maxLength('full_name', $fullName, 120, 'Nama lengkap')
            ->required('username', $username, 'Username')
            ->username('username', $username)
            ->required('password', $password, 'Password sementara')
            ->minLength('password', $password, 8, 'Password sementara')
            ->inList('role', $role, ['family_member', 'owner'], 'Peran');

        if (!$validator->fails() && $this->repo->findByUsername($username) !== null) {
            $validator->addError('username', 'Username sudah digunakan.');
        }

        if ($validator->fails()) {
            return Response::html(
                $this->view->render('users/index', [
                    'title' => 'Manajemen Pengguna',
                    'activeNav' => 'users',
                    'users' => $this->repo->all(),
                    'form' => [
                        'full_name' => $fullName,
                        'username' => $username,
                        'role' => $role,
                    ],
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $newId = $this->repo->create($fullName, $username, $password, $role, true);
        $this->audit->log($actorId, 'user.create', 'user', $newId, 'success', $request, [
            'username' => $username,
            'role' => $role,
        ]);

        $this->session->flash('success', "Akun {$fullName} ({$username}) berhasil dibuat.");
        return Response::redirect('/users');
    }

    /**
     * @param array<string, string> $params
     */
    public function toggleStatus(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $targetId = (int) ($params['id'] ?? 0);
        $target = $this->repo->findById($targetId);

        if ($target === null) {
            $this->session->flash('error', 'Pengguna tidak ditemukan.');
            return Response::redirect('/users');
        }

        if ($actorId === $targetId) {
            $this->session->flash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            return Response::redirect('/users');
        }

        $nextActive = (int) $target['is_active'] !== 1;
        $this->repo->setActive($targetId, $nextActive);

        $this->audit->log($actorId, 'user.status_change', 'user', $targetId, 'success', $request, [
            'username' => $target['username'],
            'is_active' => $nextActive,
        ]);

        $label = $nextActive ? 'diaktifkan' : 'dinonaktifkan';
        $this->session->flash('success', "Akun {$target['username']} berhasil {$label}.");
        return Response::redirect('/users');
    }

    /**
     * @param array<string, string> $params
     */
    public function resetPassword(Request $request, array $params): Response
    {
        $actorId = $this->auth->id();
        $targetId = (int) ($params['id'] ?? 0);
        $target = $this->repo->findById($targetId);

        if ($target === null) {
            $this->session->flash('error', 'Pengguna tidak ditemukan.');
            return Response::redirect('/users');
        }

        $newPassword = $request->post('new_password');
        if (mb_strlen($newPassword) < 8) {
            $this->session->flash('error', 'Password baru minimal 8 karakter.');
            return Response::redirect('/users');
        }

        $this->repo->updatePassword($targetId, $newPassword, true);
        $this->audit->log($actorId, 'user.password_reset', 'user', $targetId, 'success', $request, [
            'username' => $target['username'],
        ]);

        $this->session->flash('success', "Password untuk {$target['username']} berhasil diatur ulang.");
        return Response::redirect('/users');
    }
}
