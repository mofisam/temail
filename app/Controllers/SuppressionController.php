<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Suppression;
use App\Services\Account;
use App\Services\Auth;
use App\Services\MimeMessage;

/** The do-not-email list: unsubscribes, hard bounces, complaints and manual blocks. */
final class SuppressionController extends Controller
{
    private const PER_PAGE = 50;

    public function index(): void
    {
        $aid = Account::id();
        $q = mb_substr(trim((string) Request::query('q', '')), 0, 100);
        $reason = (string) Request::query('reason', '');
        if (!in_array($reason, ['unsubscribed', 'hard_bounce', 'complaint', 'manual'], true)) {
            $reason = '';
        }
        $where = 'user_id = ?';
        $p = [$aid];
        if ($reason !== '') {
            $where .= ' AND reason = ?';
            $p[] = $reason;
        }
        if ($q !== '') {
            $where .= ' AND email LIKE ?';
            $p[] = '%' . addcslashes(strtolower($q), '%_\\') . '%';
        }
        $db = Database::conn();
        $total = (int) $db->value("SELECT COUNT(*) FROM suppression_list WHERE {$where}", $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) Request::query('page', 1)));
        $rows = $db->all("SELECT id, email, reason, created_at FROM suppression_list WHERE {$where} ORDER BY id DESC LIMIT ? OFFSET ?", array_merge($p, [self::PER_PAGE, ($page - 1) * self::PER_PAGE]));
        $this->view('reports/suppression', ['title' => 'Do-not-email list', 'rows' => $rows, 'q' => $q, 'reason' => $reason, 'total' => $total, 'page' => $page, 'pages' => $pages]);
    }

    public function add(): void
    {
        $this->requireManager();
        $aid = Account::id();
        $emails = preg_split('/[\s,;]+/', strtolower((string) Request::post('emails', '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $emails = array_slice(array_unique($emails), 0, 500);
        $added = 0;
        $bad = 0;
        foreach ($emails as $e) {
            if (strlen($e) > 190 || !MimeMessage::isValidEmail($e)) {
                $bad++;
                continue;
            }
            Suppression::add($aid, $e, 'manual');
            Database::conn()->run("UPDATE contacts SET status = 'blocked' WHERE user_id = ? AND email = ? AND status IN ('subscribed','pending')", [$aid, $e]);
            $added++;
        }
        ActivityLog::log((int) Auth::user()['id'], 'suppression.add', null, null, "{$added} address(es)");
        flash($added > 0 ? 'success' : 'warning', $bad ? t('Added :n address(es) to the list (:bad invalid skipped). They will never be emailed.', ['n' => $added, 'bad' => $bad]) : t('Added :n address(es) to the list. They will never be emailed.', ['n' => $added]));
        redirect('suppression');
    }

    public function remove(int $id): void
    {
        $this->requireManager();
        $aid = Account::id();
        $row = Database::conn()->one('SELECT id, email, reason FROM suppression_list WHERE id = ? AND user_id = ?', [$id, $aid]);
        if (!$row) {
            $this->abort(404, 'Entry not found.');
        }
        if (!in_array($row['reason'], ['unsubscribed', 'manual'], true)) {
            flash('danger', 'Bounced and complained addresses cannot be removed. Emailing them again would damage your sender reputation.');
            redirect('suppression');
        }
        Suppression::lift($aid, (string) $row['email']);
        $c = Contact::firstWhere(['user_id' => $aid, 'email' => $row['email']]);
        if ($c && in_array($c['status'], ['unsubscribed', 'blocked'], true)) {
            Contact::update((int) $c['id'], ['status' => 'subscribed']);
        }
        ActivityLog::log((int) Auth::user()['id'], 'suppression.remove', null, null, (string) $row['email']);
        flash('success', t(':email was removed. Only do this when the person asked to be added back.', ['email' => $row['email']]));
        redirect('suppression');
    }
}
