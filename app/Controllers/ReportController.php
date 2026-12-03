<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\Account;
use App\Services\ReportService;

final class ReportController extends Controller
{
    public function index(): void
    {
        $days = (int) Request::query('days', 30);
        if (!in_array($days, ReportService::PERIODS, true)) {
            $days = 30;
        }
        $this->view('reports/index', [
            'title' => 'Reports',
            'r'     => ReportService::overview(Account::id(), $days, new \DateTimeZone(user_tz())),
        ]);
    }
}
