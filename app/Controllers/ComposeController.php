<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\Suppression;
use App\Services\Account;
use App\Services\AttachmentRules;
use App\Services\AttachmentService;
use App\Services\Auth;
use App\Services\CalendarRules;
use App\Services\CampaignRules;
use App\Services\ComposeRules;
use App\Services\Senders;

/**
 * Compose: write one message to one or a few people, send now or later.
 * It rides the normal campaign queue (kind = 'direct'), so limits, retries, bounces and the report all work the same,
 * but it carries no unsubscribe footer and does not appear in the Campaigns list.
 */
final class ComposeController extends Controller
{
    public function index(): void
    {
        $aid = Account::id();
        $tz = user_tz();
        $prefill = [];
        if (($to = trim((string) Request::query('to', ''))) !== '') {
            $prefill['to'] = mb_substr($to, 0, 300);
        }
        $at = null;
        if (($day = (string) Request::query('date', '')) !== '' && ($utc = CalendarRules::dayToUtc($day, $tz)) !== null && $utc >= gmdate('Y-m-d H:i:s', time() - 86400)) {
            $at = $utc;
            $prefill['mode'] = 'later';
        }
        $this->view('compose/index', [
            'title'     => 'Compose',
            'smtp'      => Senders::smtp($aid),
            'tz'        => $tz,
            'localTime' => CampaignRules::utcToLocalInput($at, $tz),
            'prefill'   => $prefill,
            'recent'    => Database::conn()->all(
                "SELECT id, name, status, scheduled_at, started_at, total_recipients FROM campaigns
                  WHERE user_id = ? AND kind = 'direct' ORDER BY id DESC LIMIT 10",
                [$aid]
            ),
        ]);
    }

    public function store(): void
    {
        $aid = Account::id();
        $tz = user_tz();
        [$emails, $bad] = ComposeRules::parseRecipients((string) Request::post('to', ''));
        $subject = trim(str_replace(["\r", "\n"], ' ', Request::str('subject', 255)));
        $body = (string) Request::post('body', '');
        $err = ComposeRules::validate($emails, $bad, $subject, $body);

        $smtpId = (int) Request::post('smtp_account_id', 0);
        if ($err === null && !Senders::smtpOwned($smtpId, $aid)) {
            $err = 'Choose the account to send from. Add one under Settings → Sending if you have none.';
        }
        $mode = Request::str('mode', 5) === 'later' ? 'later' : 'now';
        $scheduledAt = now();
        if ($err === null && $mode === 'later') {
            $scheduledAt = CampaignRules::localToUtc(Request::str('scheduled_local', 25), $tz);
            if ($scheduledAt === null) {
                $err = 'Choose a valid date and time to send.';
            } elseif ($scheduledAt < gmdate('Y-m-d H:i:s', time() - 60)) {
                $err = 'The scheduled time is in the past.';
            } elseif ($scheduledAt > gmdate('Y-m-d H:i:s', time() + 2 * 365 * 86400)) {
                $err = 'The scheduled time is more than two years away.';
            }
        }
        $files = AttachmentRules::normalize($_FILES['attachments'] ?? null);
        if ($err === null) {
            $err = AttachmentRules::validate($files, 0, 0);
        }
        $suppressed = $err === null ? Suppression::lookup($aid, $emails) : [];
        if ($err === null && count($suppressed) === count($emails)) {
            $err = 'Everyone you entered is on your do-not-email list (they unsubscribed or their address bounced), so nothing would be sent.';
        }
        if ($err !== null) {
            flash('danger', $err);
            $this->back('compose', ['to' => (string) Request::post('to', ''), 'subject' => $subject, 'body' => $body, 'smtp_account_id' => (string) $smtpId,
                'mode' => $mode, 'scheduled_local' => Request::str('scheduled_local', 25), 'track_opens' => Request::post('track_opens', '') !== '' ? '1' : '']);
        }

        $db = Database::conn();
        $db->begin();
        try {
            $id = Campaign::insert([
                'user_id' => $aid, 'name' => ComposeRules::title($emails, $subject), 'kind' => 'direct', 'subject' => $subject,
                'html_body' => ComposeRules::toHtml($body), 'text_body' => str_replace("\r\n", "\n", trim($body)),
                'smtp_account_id' => $smtpId, 'status' => 'scheduled', 'scheduled_at' => $scheduledAt, 'timezone' => $tz,
                'repeat_rule' => 'none', 'batch_size' => 50, 'delay_seconds' => 1,
                'track_opens' => Request::post('track_opens', '') !== '' ? 1 : 0, 'track_clicks' => 0,
                'total_recipients' => count($emails),
            ]);
            foreach ($emails as $email) {
                $contactId = $db->value('SELECT id FROM contacts WHERE user_id = ? AND email = ? LIMIT 1', [$aid, $email]);
                $db->run("INSERT INTO campaign_recipients (campaign_id, contact_id, email, tracking_id, variant, status) VALUES (?, ?, ?, ?, 'a', 'pending')",
                    [$id, $contactId !== null ? (int) $contactId : null, $email, bin2hex(random_bytes(16))]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        AttachmentService::addToCampaign($aid, $id, $files);
        ActivityLog::log((int) Auth::user()['id'], 'compose.send', 'campaign', $id, count($emails) . ' recipient(s) [' . $mode . ']');

        $msg = $mode === 'later'
            ? 'Message scheduled for ' . human_date($scheduledAt, $tz) . '.'
            : 'Message queued. It is sent on the next cron run (within a minute if cron runs every minute).';
        if ($suppressed) {
            $msg .= ' Skipped because they are on your do-not-email list: ' . implode(', ', array_keys($suppressed)) . '.';
        }
        flash($suppressed ? 'warning' : 'success', $msg);
        redirect('campaigns/' . $id);
    }
}
