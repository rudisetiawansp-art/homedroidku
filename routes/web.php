<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Router;

return static function (Router $router, array $c, array $mw): void {
    $auth = $mw['auth'];
    $owner = $mw['owner'];
    $csrf = $mw['csrf'];

    // Health check (minimal, no sensitive config)
    $router->get('/health', static fn (Request $req, array $p) => $c['health']->check($req));

    // Authentication
    $router->get('/login', static fn (Request $req, array $p) => $c['auth']->showLogin($req));
    $router->post('/login', static fn (Request $req, array $p) => $c['auth']->login($req), [$csrf]);
    $router->post('/logout', static fn (Request $req, array $p) => $c['auth']->logout($req), [$auth, $csrf]);
    $router->get('/profile/password', static fn (Request $req, array $p) => $c['auth']->showChangePassword($req), [$auth]);
    $router->post('/profile/password', static fn (Request $req, array $p) => $c['auth']->updatePassword($req), [$auth, $csrf]);

    // Dashboard
    $router->get('/', static fn (Request $req, array $p) => $c['dashboard']->index($req), [$auth]);

    // Teaching Workspace (STRICTLY Owner-only on every endpoint)
    $router->get('/teaching', static fn (Request $req, array $p) => $c['teaching_overview']->index($req), [$auth, $owner]);
    $router->get('/teaching/archive', static fn (Request $req, array $p) => $c['teaching_overview']->archive($req), [$auth, $owner]);
    $router->post('/teaching/archive/upload', static fn (Request $req, array $p) => $c['teaching_overview']->uploadArchiveDocument($req), [$auth, $owner, $csrf]);

    // Teaching: Master Data (Periods, Subjects, Classes)
    $router->get('/teaching/master', static fn (Request $req, array $p) => $c['teaching_master']->index($req), [$auth, $owner]);
    $router->post('/teaching/periods', static fn (Request $req, array $p) => $c['teaching_master']->storePeriod($req), [$auth, $owner, $csrf]);
    $router->post('/teaching/periods/{id:[0-9]+}/activate', static fn (Request $req, array $p) => $c['teaching_master']->activatePeriod($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/subjects', static fn (Request $req, array $p) => $c['teaching_master']->storeSubject($req), [$auth, $owner, $csrf]);
    $router->post('/teaching/subjects/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['teaching_master']->toggleSubject($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/classes', static fn (Request $req, array $p) => $c['teaching_master']->storeClass($req), [$auth, $owner, $csrf]);
    $router->post('/teaching/classes/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['teaching_master']->toggleClass($req, $p), [$auth, $owner, $csrf]);

    // Teaching: Schedules
    $router->get('/teaching/schedules', static fn (Request $req, array $p) => $c['teaching_schedules']->index($req), [$auth, $owner]);
    $router->get('/teaching/schedules/create', static fn (Request $req, array $p) => $c['teaching_schedules']->createForm($req), [$auth, $owner]);
    $router->post('/teaching/schedules/create', static fn (Request $req, array $p) => $c['teaching_schedules']->store($req), [$auth, $owner, $csrf]);
    $router->get('/teaching/schedules/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['teaching_schedules']->editForm($req, $p), [$auth, $owner]);
    $router->post('/teaching/schedules/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['teaching_schedules']->update($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/schedules/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['teaching_schedules']->toggleStatus($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/schedules/{id:[0-9]+}/delete', static fn (Request $req, array $p) => $c['teaching_schedules']->delete($req, $p), [$auth, $owner, $csrf]);

    // Teaching: Lesson Plans + Document Attachments
    $router->get('/teaching/plans', static fn (Request $req, array $p) => $c['teaching_plans']->index($req), [$auth, $owner]);
    $router->get('/teaching/plans/create', static fn (Request $req, array $p) => $c['teaching_plans']->createForm($req), [$auth, $owner]);
    $router->post('/teaching/plans/create', static fn (Request $req, array $p) => $c['teaching_plans']->store($req), [$auth, $owner, $csrf]);
    $router->get('/teaching/plans/{id:[0-9]+}', static fn (Request $req, array $p) => $c['teaching_plans']->show($req, $p), [$auth, $owner]);
    $router->get('/teaching/plans/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['teaching_plans']->editForm($req, $p), [$auth, $owner]);
    $router->post('/teaching/plans/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['teaching_plans']->update($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/plans/{id:[0-9]+}/duplicate', static fn (Request $req, array $p) => $c['teaching_plans']->duplicate($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/plans/{id:[0-9]+}/delete', static fn (Request $req, array $p) => $c['teaching_plans']->delete($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/plans/{id:[0-9]+}/documents/attach', static fn (Request $req, array $p) => $c['teaching_plans']->attachDocument($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/plans/{id:[0-9]+}/documents/upload', static fn (Request $req, array $p) => $c['teaching_plans']->uploadDocument($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/plans/{id:[0-9]+}/documents/{docId:[0-9]+}/detach', static fn (Request $req, array $p) => $c['teaching_plans']->detachDocument($req, $p), [$auth, $owner, $csrf]);

    // Teaching: Journals
    $router->get('/teaching/journals', static fn (Request $req, array $p) => $c['teaching_journals']->index($req), [$auth, $owner]);
    $router->get('/teaching/journals/create', static fn (Request $req, array $p) => $c['teaching_journals']->createForm($req), [$auth, $owner]);
    $router->post('/teaching/journals/create', static fn (Request $req, array $p) => $c['teaching_journals']->store($req), [$auth, $owner, $csrf]);
    $router->get('/teaching/journals/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['teaching_journals']->editForm($req, $p), [$auth, $owner]);
    $router->post('/teaching/journals/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['teaching_journals']->update($req, $p), [$auth, $owner, $csrf]);
    $router->post('/teaching/journals/{id:[0-9]+}/delete', static fn (Request $req, array $p) => $c['teaching_journals']->delete($req, $p), [$auth, $owner, $csrf]);

    // Default-deny fallback for any unrecognized /teaching/* path (403 for Family Member, 404 for Owner)
    $router->get('/teaching/{path:.+}', static fn (Request $req, array $p) => $c['dashboard']->teachingNotFound($req), [$auth, $owner]);

    // Bakery Workspace (Owner + Family Member)
    $router->get('/bakery', static fn (Request $req, array $p) => $c['bakery_summary']->index($req), [$auth]);

    // Bakery: Customers
    $router->get('/bakery/customers', static fn (Request $req, array $p) => $c['bakery_customers']->index($req), [$auth]);
    $router->get('/bakery/customers/create', static fn (Request $req, array $p) => $c['bakery_customers']->createForm($req), [$auth]);
    $router->post('/bakery/customers/create', static fn (Request $req, array $p) => $c['bakery_customers']->store($req), [$auth, $csrf]);
    $router->get('/bakery/customers/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_customers']->editForm($req, $p), [$auth]);
    $router->post('/bakery/customers/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_customers']->update($req, $p), [$auth, $csrf]);
    $router->post('/bakery/customers/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['bakery_customers']->toggleStatus($req, $p), [$auth, $csrf]);

    // Bakery: Products & Categories
    $router->get('/bakery/products', static fn (Request $req, array $p) => $c['bakery_products']->index($req), [$auth]);
    $router->get('/bakery/products/create', static fn (Request $req, array $p) => $c['bakery_products']->createForm($req), [$auth]);
    $router->post('/bakery/products/create', static fn (Request $req, array $p) => $c['bakery_products']->store($req), [$auth, $csrf]);
    $router->get('/bakery/products/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_products']->editForm($req, $p), [$auth]);
    $router->post('/bakery/products/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_products']->update($req, $p), [$auth, $csrf]);
    $router->post('/bakery/products/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['bakery_products']->toggleStatus($req, $p), [$auth, $csrf]);
    $router->post('/bakery/categories', static fn (Request $req, array $p) => $c['bakery_products']->storeCategory($req), [$auth, $csrf]);
    $router->post('/bakery/categories/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['bakery_products']->toggleCategoryStatus($req, $p), [$auth, $csrf]);

    // Bakery: Orders
    $router->get('/bakery/orders', static fn (Request $req, array $p) => $c['bakery_orders']->index($req), [$auth]);
    $router->get('/bakery/orders/create', static fn (Request $req, array $p) => $c['bakery_orders']->createForm($req), [$auth]);
    $router->post('/bakery/orders/create', static fn (Request $req, array $p) => $c['bakery_orders']->store($req), [$auth, $csrf]);
    $router->get('/bakery/orders/{id:[0-9]+}', static fn (Request $req, array $p) => $c['bakery_orders']->show($req, $p), [$auth]);
    $router->get('/bakery/orders/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_orders']->editForm($req, $p), [$auth]);
    $router->post('/bakery/orders/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_orders']->updateDraft($req, $p), [$auth, $csrf]);
    $router->post('/bakery/orders/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['bakery_orders']->updateStatus($req, $p), [$auth, $csrf]);

    // Bakery: Payments
    $router->get('/bakery/payments', static fn (Request $req, array $p) => $c['bakery_payments']->index($req), [$auth]);
    $router->post('/bakery/orders/{id:[0-9]+}/payments', static fn (Request $req, array $p) => $c['bakery_payments']->store($req, $p), [$auth, $csrf]);
    $router->post('/bakery/payments/{id:[0-9]+}/void', static fn (Request $req, array $p) => $c['bakery_payments']->void($req, $p), [$auth, $csrf]);

    // Bakery: Production & Ingredient Consumption
    $router->get('/bakery/production', static fn (Request $req, array $p) => $c['bakery_production']->index($req), [$auth]);
    $router->post('/bakery/production/{id:[0-9]+}/update', static fn (Request $req, array $p) => $c['bakery_production']->update($req, $p), [$auth, $csrf]);
    $router->get('/bakery/production/{id:[0-9]+}/consumption', static fn (Request $req, array $p) => $c['bakery_consumptions']->show($req, $p), [$auth]);
    $router->post('/bakery/production/{id:[0-9]+}/consumption', static fn (Request $req, array $p) => $c['bakery_consumptions']->store($req, $p), [$auth, $csrf]);

    // Bakery: Ingredients & Stock Movements
    $router->get('/bakery/ingredients', static fn (Request $req, array $p) => $c['bakery_ingredients']->index($req), [$auth]);
    $router->post('/bakery/ingredients', static fn (Request $req, array $p) => $c['bakery_ingredients']->store($req), [$auth, $csrf]);
    $router->get('/bakery/ingredients/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_ingredients']->editForm($req, $p), [$auth]);
    $router->post('/bakery/ingredients/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['bakery_ingredients']->update($req, $p), [$auth, $csrf]);
    $router->post('/bakery/ingredients/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['bakery_ingredients']->toggleStatus($req, $p), [$auth, $csrf]);
    $router->post('/bakery/ingredients/adjust', static fn (Request $req, array $p) => $c['bakery_ingredients']->adjustStock($req), [$auth, $csrf]);

    // Bakery: Recipes
    $router->get('/bakery/recipes', static fn (Request $req, array $p) => $c['bakery_recipes']->index($req), [$auth]);
    $router->get('/bakery/recipes/create', static fn (Request $req, array $p) => $c['bakery_recipes']->createForm($req), [$auth]);
    $router->post('/bakery/recipes/create', static fn (Request $req, array $p) => $c['bakery_recipes']->store($req), [$auth, $csrf]);
    $router->post('/bakery/recipes/{id:[0-9]+}/activate', static fn (Request $req, array $p) => $c['bakery_recipes']->activate($req, $p), [$auth, $csrf]);

    // Bakery: Ingredient Purchases & Purchase Payments
    $router->get('/bakery/purchases', static fn (Request $req, array $p) => $c['bakery_purchases']->index($req), [$auth]);
    $router->get('/bakery/purchases/create', static fn (Request $req, array $p) => $c['bakery_purchases']->createForm($req), [$auth]);
    $router->post('/bakery/purchases/create', static fn (Request $req, array $p) => $c['bakery_purchases']->store($req), [$auth, $csrf]);
    $router->get('/bakery/purchases/{id:[0-9]+}', static fn (Request $req, array $p) => $c['bakery_purchases']->show($req, $p), [$auth]);
    $router->post('/bakery/purchases/{id:[0-9]+}/receive', static fn (Request $req, array $p) => $c['bakery_purchases']->receive($req, $p), [$auth, $csrf]);
    $router->post('/bakery/purchases/{id:[0-9]+}/cancel', static fn (Request $req, array $p) => $c['bakery_purchases']->cancel($req, $p), [$auth, $csrf]);
    $router->post('/bakery/purchases/{id:[0-9]+}/payments', static fn (Request $req, array $p) => $c['bakery_purchases']->storePayment($req, $p), [$auth, $csrf]);
    $router->post('/bakery/purchase-payments/{id:[0-9]+}/void', static fn (Request $req, array $p) => $c['bakery_purchases']->voidPayment($req, $p), [$auth, $csrf]);

    // Bakery: Operational Expenses & Reports (+ CSV/XLSX/Print Export)
    $router->get('/bakery/expenses', static fn (Request $req, array $p) => $c['bakery_expenses']->index($req), [$auth]);
    $router->post('/bakery/expenses', static fn (Request $req, array $p) => $c['bakery_expenses']->store($req), [$auth, $csrf]);
    $router->get('/bakery/reports', static fn (Request $req, array $p) => $c['bakery_reports']->index($req), [$auth]);
    $router->get('/bakery/reports/export', static fn (Request $req, array $p) => $c['bakery_reports']->export($req), [$auth]);
    $router->get('/bakery/reports/print', static fn (Request $req, array $p) => $c['bakery_reports']->printView($req), [$auth]);

    // AI Assistant (Bakery for all authenticated users; Teaching strictly Owner-only in backend)
    $router->get('/ai', static fn (Request $req, array $p) => $c['ai']->index($req), [$auth]);
    $router->post('/ai/generate', static fn (Request $req, array $p) => $c['ai']->generate($req), [$auth, $csrf]);

    // Calendar & Agenda
    $router->get('/calendar', static fn (Request $req, array $p) => $c['calendar']->index($req), [$auth]);
    $router->get('/calendar/create', static fn (Request $req, array $p) => $c['calendar']->createForm($req), [$auth]);
    $router->post('/calendar/create', static fn (Request $req, array $p) => $c['calendar']->store($req), [$auth, $csrf]);
    $router->get('/calendar/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['calendar']->editForm($req, $p), [$auth]);
    $router->post('/calendar/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['calendar']->update($req, $p), [$auth, $csrf]);
    $router->post('/calendar/{id:[0-9]+}/delete', static fn (Request $req, array $p) => $c['calendar']->delete($req, $p), [$auth, $csrf]);

    // Tasks
    $router->get('/tasks', static fn (Request $req, array $p) => $c['tasks']->index($req), [$auth]);
    $router->get('/tasks/create', static fn (Request $req, array $p) => $c['tasks']->createForm($req), [$auth]);
    $router->post('/tasks/create', static fn (Request $req, array $p) => $c['tasks']->store($req), [$auth, $csrf]);
    $router->get('/tasks/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['tasks']->editForm($req, $p), [$auth]);
    $router->post('/tasks/{id:[0-9]+}/edit', static fn (Request $req, array $p) => $c['tasks']->update($req, $p), [$auth, $csrf]);
    $router->post('/tasks/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['tasks']->updateStatus($req, $p), [$auth, $csrf]);
    $router->post('/tasks/{id:[0-9]+}/delete', static fn (Request $req, array $p) => $c['tasks']->delete($req, $p), [$auth, $csrf]);

    // Documents (management Owner-only; download checks Owner/DocumentPolicy)
    $router->get('/documents', static fn (Request $req, array $p) => $c['documents']->index($req), [$auth, $owner]);
    $router->get('/documents/upload', static fn (Request $req, array $p) => $c['documents']->uploadForm($req), [$auth, $owner]);
    $router->post('/documents/upload', static fn (Request $req, array $p) => $c['documents']->upload($req), [$auth, $owner, $csrf]);
    $router->get('/documents/{id:[0-9]+}/download', static fn (Request $req, array $p) => $c['documents']->download($req, $p), [$auth]);
    $router->post('/documents/{id:[0-9]+}/delete', static fn (Request $req, array $p) => $c['documents']->delete($req, $p), [$auth, $owner, $csrf]);

    // Users (Owner-only)
    $router->get('/users', static fn (Request $req, array $p) => $c['users']->index($req), [$auth, $owner]);
    $router->post('/users', static fn (Request $req, array $p) => $c['users']->store($req), [$auth, $owner, $csrf]);
    $router->post('/users/{id:[0-9]+}/status', static fn (Request $req, array $p) => $c['users']->toggleStatus($req, $p), [$auth, $owner, $csrf]);
    $router->post('/users/{id:[0-9]+}/reset-password', static fn (Request $req, array $p) => $c['users']->resetPassword($req, $p), [$auth, $owner, $csrf]);

    // Settings & Backup (Owner-only)
    $router->get('/settings', static fn (Request $req, array $p) => $c['settings']->index($req), [$auth, $owner]);
    $router->post('/settings', static fn (Request $req, array $p) => $c['settings']->update($req), [$auth, $owner, $csrf]);
    $router->post('/settings/backup', static fn (Request $req, array $p) => $c['settings']->runBackup($req), [$auth, $owner, $csrf]);
};
