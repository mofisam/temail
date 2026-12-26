<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\Account;
use App\Services\CampaignAnalytics;
use App\Services\ReportService;

final class ReportController extends Controller
{
    public function index(): void
    {
        $days = (int) Request::query('days', 30);
        if (!in_array($days, ReportService::PERIODS, true)) {
            $days = 30;
        }
        $tz = new \DateTimeZone(user_tz());
        $r = ReportService::overview(Account::id(), $days, $tz);
        $best = CampaignAnalytics::bestHour(CampaignAnalytics::opensByHour(Account::id(), $r['since'], $tz->getOffset(new \DateTimeImmutable('now'))));
        $this->view('reports/index', ['title' => 'Reports', 'r' => $r, 'best' => $best]);
    }

    /** GET /reports/compare?ids[]=1&ids[]=2 : campaigns side by side. */
    public function compare(): void
    {
        $ids = CampaignAnalytics::parseIds(Request::query('ids', []));
        $cmp = count($ids) >= 2 ? CampaignAnalytics::compare(CampaignAnalytics::compareRows(Account::id(), $ids)) : null;
        $this->view('reports/compare', [
            'title' => 'Compare campaigns', 'ids' => $ids, 'cmp' => $cmp,
            'choices' => CampaignAnalytics::pickList(Account::id()), 'tooFew' => $ids !== [] && count($ids) < 2,
        ]);
    }
}
