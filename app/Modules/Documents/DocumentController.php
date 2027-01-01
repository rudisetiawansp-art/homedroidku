<?php

declare(strict_types=1);

namespace App\Modules\Documents;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\FileStorage;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class DocumentController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Session $session,
        private readonly DocumentRepository $repo,
        private readonly FileStorage $storage,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $module = $request->query('module');
        $search = $request->query('q');
        $documents = $this->repo->listAll($module, $search);

        return Response::html(
            $this->view->render('documents/index', [
                'title' => 'Dokumen Privat',
                'activeNav' => 'documents',
                'documents' => $documents,
                'moduleFilter' => $module,
                'searchQuery' => $search,
            ])
        );
    }

    public function uploadForm(Request $request): Response
    {
        return Response::html(
            $this->view->render('documents/upload', [
                'title' => 'Unggah Dokumen',
                'activeNav' => 'documents',
                'form' => [
                    'module' => 'personal',
                    'visibility' => 'private',
                    'description' => '',
                ],
                'errors' => [],
            ])
        );
    }

    public function upload(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $module = $request->postTrimmed('module', 'personal');
        $visibility = $request->postTrimmed('visibility', 'private');
        $description = $request->postTrimmed('description');
        $file = $request->file('document_file');

        $validator = new Validator();
        $validator
            ->inList('module', $module, ['personal', 'teaching', 'bakery', 'shared'], 'Modul')
            ->inList('visibility', $visibility, ['private', 'shared'], 'Visibilitas')
            ->maxLength('description', $description, 1000, 'Deskripsi');

        // Teaching & personal documents must never be marked shared
        if (in_array($module, ['personal', 'teaching'], true)) {
            $visibility = 'private';
        }

        if ($file === null) {
            $validator->addError('document_file', 'Silakan pilih file untuk diunggah.');
        }

        $stored = null;
        if (!$validator->fails() && $file !== null) {
            $stored = $this->storage->storeUploadedFile($file);
            if (!$stored['ok']) {
                $validator->addError('document_file', (string) ($stored['error'] ?? 'File tidak valid.'));
            }
        }

        if ($validator->fails() || $stored === null || !$stored['ok']) {
            $this->audit->log((int) $user['id'], 'document.upload', 'document', null, 'failure', $request, [
                'reason' => $validator->firstError() ?? 'invalid_file',
            ]);
            return Response::html(
                $this->view->render('documents/upload', [
                    'title' => 'Unggah Dokumen',
                    'activeNav' => 'documents',
                    'form' => [
                        'module' => $module,
                        'visibility' => $visibility,
                        'description' => $description,
                    ],
                    'errors' => $validator->errors(),
                ]),
                422
            );
        }

        $id = $this->repo->create([
            'owner_user_id' => (int) $user['id'],
            'module' => $module,
            'visibility' => $visibility,
            'original_name' => $stored['original_name'],
            'stored_name' => $stored['stored_name'],
            'storage_path' => $stored['storage_path'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'checksum_sha256' => $stored['checksum_sha256'],
            'description' => $description,
        ]);

        $this->audit->log((int) $user['id'], 'document.upload', 'document', $id, 'success', $request, [
            'module' => $module,
            'visibility' => $visibility,
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
        ]);

        $this->session->flash('success', 'Dokumen berhasil diunggah ke penyimpanan privat.');
        return Response::redirect('/documents');
    }

    /**
     * @param array<string, string> $params
     */
    public function download(Request $request, array $params): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect('/login');
        }

        $id = (int) ($params['id'] ?? 0);
        $doc = $this->repo->findById($id);

        if ($doc === null) {
            // Non-owners receive 403 to prevent document ID enumeration
            if (!$this->auth->isOwner()) {
                $this->audit->log((int) $user['id'], 'access.denied', 'document', $id, 'denied', $request);
                return $this->forbiddenResponse();
            }
            return Response::html(
                $this->view->render('errors/error', [
                    'title' => '404 — Dokumen Tidak Ditemukan',
                    'code' => 404,
                    'heading' => 'Dokumen Tidak Ditemukan',
                    'message' => 'Dokumen yang diminta tidak tersedia.',
                ]),
                404
            );
        }

        if (!DocumentPolicy::canDownload($user, $doc)) {
            $this->audit->log((int) $user['id'], 'access.denied', 'document', $id, 'denied', $request, [
                'doc_module' => $doc['module'],
                'doc_visibility' => $doc['visibility'],
            ]);
            return $this->forbiddenResponse();
        }

        $realPath = $this->storage->resolveSafePath((string) $doc['storage_path']);
        if ($realPath === null) {
            return Response::html(
                $this->view->render('errors/error', [
                    'title' => '404 — File Tidak Tersedia',
                    'code' => 404,
                    'heading' => 'File Tidak Tersedia',
                    'message' => 'Berkas fisik tidak ditemukan pada direktori penyimpanan.',
                ]),
                404
            );
        }

        $this->audit->log((int) $user['id'], 'document.download', 'document', $id, 'success', $request);
        return Response::download($realPath, (string) $doc['original_name'], (string) $doc['mime_type']);
    }

    /**
     * @param array<string, string> $params
     */
    public function delete(Request $request, array $params): Response
    {
        $user = $this->auth->user();
        if ($user === null || !$this->auth->isOwner()) {
            return $this->forbiddenResponse();
        }

        $id = (int) ($params['id'] ?? 0);
        $doc = $this->repo->findById($id);
        if ($doc === null) {
            $this->session->flash('error', 'Dokumen tidak ditemukan.');
            return Response::redirect('/documents');
        }

        $this->storage->deleteFile((string) $doc['storage_path']);
        $this->repo->delete($id);
        $this->audit->log((int) $user['id'], 'document.delete', 'document', $id, 'success', $request, [
            'original_name' => $doc['original_name'],
        ]);

        $this->session->flash('success', 'Dokumen berhasil dihapus.');
        return Response::redirect('/documents');
    }

    private function forbiddenResponse(): Response
    {
        return Response::html(
            $this->view->render('errors/error', [
                'title' => '403 — Akses Ditolak',
                'code' => 403,
                'heading' => 'Akses Dokumen Ditolak',
                'message' => 'Anda tidak memiliki izin untuk mengunduh atau mengakses dokumen ini.',
            ]),
            403
        );
    }
}
