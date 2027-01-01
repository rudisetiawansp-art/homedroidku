<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Modules\Users\UserRepository;

final class AuthController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Session $session,
        private readonly Csrf $csrf,
        private readonly View $view,
        private readonly UserRepository $users,
        private readonly AuditLogger $audit
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
            return Response::redirect('/');
        }

        $ownerCount = $this->users->countOwners();

        return Response::html(
            $this->view->render('auth/login', [
                'title' => 'Masuk — MyWork',
                'username' => '',
                'error' => null,
                'hasOwner' => $ownerCount > 0,
            ], 'layouts/auth')
        );
    }

    public function login(Request $request): Response
    {
        if ($this->auth->check()) {
            return Response::redirect('/');
        }

        $username = $request->postTrimmed('username');
        $password = $request->post('password');

        if ($username === '' || $password === '') {
            return Response::html(
                $this->view->render('auth/login', [
                    'title' => 'Masuk — MyWork',
                    'username' => $username,
                    'error' => 'Username dan password wajib diisi.',
                    'hasOwner' => $this->users->countOwners() > 0,
                ], 'layouts/auth'),
                422
            );
        }

        $result = $this->auth->attempt($username, $password, $request);
        if (!$result['ok']) {
            $status = !empty($result['throttled']) ? 429 : 401;
            return Response::html(
                $this->view->render('auth/login', [
                    'title' => 'Masuk — MyWork',
                    'username' => $username,
                    'error' => $result['message'],
                    'hasOwner' => $this->users->countOwners() > 0,
                ], 'layouts/auth'),
                $status
            );
        }

        $user = $this->auth->user();
        if ($user !== null && (int) ($user['must_change_password'] ?? 0) === 1) {
            $this->session->flash('warning', 'Demi keamanan, silakan perbarui password Anda terlebih dahulu.');
            return Response::redirect('/profile/password');
        }

        $this->session->flash('success', 'Selamat datang kembali, ' . (string) ($user['full_name'] ?? 'Pengguna') . '.');
        return Response::redirect('/');
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request);
        $this->session->start($request);
        $this->csrf->rotate();
        $this->session->flash('success', 'Anda telah keluar dengan aman.');
        return Response::redirect('/login');
    }

    public function showChangePassword(Request $request): Response
    {
        return Response::html(
            $this->view->render('auth/password', [
                'title' => 'Ubah Password',
                'activeNav' => 'profile',
                'errors' => [],
            ])
        );
    }

    public function updatePassword(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $current = $request->post('current_password');
        $newPass = $request->post('new_password');
        $confirm = $request->post('confirm_password');

        $validator = new Validator();
        $validator
            ->required('current_password', $current, 'Password saat ini')
            ->required('new_password', $newPass, 'Password baru')
            ->minLength('new_password', $newPass, 8, 'Password baru');

        if ($newPass !== $confirm) {
            $validator->addError('confirm_password', 'Konfirmasi password baru tidak cocok.');
        }

        $dbUser = $this->users->findById((int) $user['id']);
        if ($dbUser === null || !Auth::verifyPassword($current, (string) $dbUser['password_hash'])) {
            $validator->addError('current_password', 'Password saat ini tidak sesuai.');
        }

        if ($validator->fails()) {
            return Response::html(
                $this->view->render('auth/password', [
                    'title' => 'Ubah Password',
                    'activeNav' => 'profile',
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $this->users->updatePassword((int) $user['id'], $newPass, false);
        $this->session->regenerate();
        $this->csrf->rotate();
        $this->audit->log((int) $user['id'], 'auth.password_change', 'user', (int) $user['id'], 'success', $request);

        $this->session->flash('success', 'Password berhasil diperbarui.');
        return Response::redirect('/');
    }
}
