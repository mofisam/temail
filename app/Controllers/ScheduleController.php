<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\Account;
use App\Services\CalendarRules;

/** Schedule: everything waiting to go out, what is sending right now, and what just finished. Campaigns and Compose messages together. */
final class ScheduleController extends Controller
{
    public function index(): void
    {
        $aid = Account::id();
        $tz = user_tz();
        $db = Database::conn();
        $cols = 'id, name, kind, status, scheduled_at, started_at, completed_at, timezone, repeat_rule, total_recipients, last_error';
        $upcoming = $db->all("SELECT {$cols} FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND status = 'scheduled' AND scheduled_at IS NOT NULL ORDER BY scheduled_at ASC LIMIT 200", [$aid]);
        $active = $db->all("SELECT {$cols} FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND status IN ('sending','paused') ORDER BY id DESC LIMIT 50", [$aid]);
        $recent = $db->all("SELECT {$cols} FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND status IN ('completed','failed','cancelled') ORDER BY COALESCE(completed_at, started_at, created_at) DESC LIMIT 8", [$aid]);
        $drafts = (int) $db->value("SELECT COUNT(*) FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND status = 'draft'", [$aid]);

        $today = (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
        $overdueBefore = gmdate('Y-m-d H:i:s', time() - 900);
        $byDay = [];
        $overdue = 0;
        foreach ($upcoming as $c) {
            if ($c['scheduled_at'] < $overdueBefore) {
                $overdue++;
            }
            $byDay[CalendarRules::localDay((string) $c['scheduled_at'], $tz)][] = $c;
        }
        $this->view('schedule/index', [
            'title'   => 'Schedule',
            'tz'      => $tz,
            'byDay'   => $byDay,
            'today'   => $today,
            'active'  => $active,
            'recent'  => $recent,
            'drafts'  => $drafts,
            'overdue' => $overdue,
            'overdueBefore' => $overdueBefore,
        ]);
    }
}
