<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Services\Account;
use App\Services\CalendarRules;

/** Calendar: a month view of what was sent and what is planned, with repeating campaigns shown ahead. */
final class CalendarController extends Controller
{
    public function index(): void
    {
        $aid = Account::id();
        $tz = user_tz();
        $today = (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
        [$y, $m] = CalendarRules::parseMonth((string) Request::query('month', ''), $today);
        [$from, $to] = CalendarRules::utcRange($y, $m, $tz);

        $rows = Database::conn()->all(
            "SELECT id, name, kind, status, scheduled_at, started_at, timezone, repeat_rule, repeat_until FROM campaigns
              WHERE user_id = ? AND automation_step_id IS NULL AND status <> 'draft'
                AND ((COALESCE(started_at, scheduled_at) >= ? AND COALESCE(started_at, scheduled_at) < ?)
                     OR (repeat_rule <> 'none' AND status IN ('scheduled','sending') AND scheduled_at < ?))
              ORDER BY COALESCE(started_at, scheduled_at) LIMIT 1500",
            [$aid, $from, $to, $to]
        );
        $days = CalendarRules::place($rows, $tz, $to);
        [$prev, $next] = CalendarRules::neighbours($y, $m);
        $this->view('calendar/index', [
            'title' => 'Calendar',
            'year'  => $y, 'month' => $m, 'weeks' => CalendarRules::grid($y, $m),
            'days'  => $days, 'today' => $today, 'prev' => $prev, 'next' => $next,
            'tz'    => $tz, 'thisMonth' => substr($today, 0, 7),
        ]);
    }
}
