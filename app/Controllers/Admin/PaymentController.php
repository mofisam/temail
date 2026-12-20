<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Database;
use App\Core\Request;
use App\Services\PaymentRules;
use App\Services\PaystackClient;

/** Admin → Payments: every Paystack checkout, and the webhook address to give Paystack. */
final class PaymentController extends AdminController
{
    public function index(): void
    {
        $status = Request::str('status', 10);
        $where = in_array($status, ['pending', 'paid', 'failed', 'refunded'], true) ? 'WHERE p.status = ?' : '';
        $rows = Database::conn()->all(
            "SELECT p.*, pl.name AS plan_name, t.token_hint, t.status AS token_status
               FROM payments p JOIN plans pl ON pl.id = p.plan_id LEFT JOIN license_tokens t ON t.id = p.token_id
               {$where} ORDER BY p.id DESC LIMIT 300",
            $where ? [$status] : []
        );
        $sum = Database::conn()->all("SELECT currency, SUM(amount_minor) AS total, COUNT(*) AS n FROM payments WHERE status = 'paid' GROUP BY currency");
        $this->view('admin/payments/index', [
            'title' => 'Payments', 'rows' => $rows, 'status' => $status, 'sum' => $sum,
            'configured' => PaystackClient::configured(), 'testMode' => PaystackClient::testMode(),
            'webhook' => site_base() . '/api/paystack/webhook', 'currency' => PaystackClient::currency(),
        ]);
    }

    public function refund(string $id): void
    {
        $err = \App\Services\PaymentService::refund((int) $id);
        flash($err === null ? 'success' : 'danger', $err ?? 'Refund requested from Paystack. The license was taken back.');
        redirect('admin/payments');
    }
}
