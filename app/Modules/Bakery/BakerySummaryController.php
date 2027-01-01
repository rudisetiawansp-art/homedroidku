<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

final class BakerySummaryController
{
    public function __construct(
        private readonly View $view,
        private readonly CustomerRepository $customers,
        private readonly ProductRepository $products,
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
        private readonly ProductionRepository $production,
        private readonly IngredientRepository $ingredients,
        private readonly ReportRepository $reports
    ) {
    }

    public function index(Request $request): Response
    {
        $metrics = $this->orders->summaryMetrics();

        return Response::html(
            $this->view->render('bakery/summary', [
                'title' => 'Ringkasan Bakery',
                'activeNav' => 'bakery',
                'metrics' => $metrics,
                'activeCustomers' => $this->customers->countActive(),
                'activeProducts' => $this->products->countActiveProducts(),
                'netReceipts' => $this->payments->totalNetReceipts(),
                'cashBalance' => $this->reports->totalCashBalance(),
                'lowStockCount' => $this->ingredients->countLowStock(),
                'upcomingPickups' => $this->orders->listUpcomingPickups(6),
                'openProduction' => $this->production->listOpenQueue(6),
            ])
        );
    }
}
