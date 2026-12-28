<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\Segment;
use App\Models\ContactGroup;
use App\Models\Setting;
use App\Models\SmtpAccount;
use App\Models\Template;
use App\Models\UsageCounter;
use App\Services\AbTest;
use App\Services\Account;
use App\Services\Senders;
use App\Services\AttachmentRules;
use App\Services\AttachmentService;
use App\Services\Auth;
use App\Services\CalendarRules;
use App\Services\CampaignRules;
use App\Services\CampaignService;
use App\Services\Mailer;
use App\Services\MessageBuilder;
use App\Services\MimeMessage;
use App\Services\SmtpException;
use App\Services\StarterTemplates;

final class CampaignController extends Controller
{
    private const PER_PAGE = 20;
    private const RECIPIENTS_PER_PAGE = 50;

    public function index(): void
    {
        $aid = Account::id();
        $status = (string) Request::query('status', '');
        if (!in_array($status, ['draft', 'scheduled', 'sending', 'paused', 'completed', 'cancelled', 'failed'], true)) {
            $status = '';
        }
        $total = Campaign::countFor($aid, $status);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) Request::query('page', 1)));
        $this->view('campaigns/index', [
            'title'     => 'Campaigns',
            'campaigns' => Campaign::listFor($aid, $status, $page, self::PER_PAGE),
            'status'    => $status,
            'total'     => $total,
            'counts'    => Campaign::statusCounts($aid),
            'page'      => $page,
            'pages'     => $pages,
        ]);
    }

    // ---- create / edit ----------------------------------------------------

    public function create(): void
    {
        $aid = Account::id();
        $c = null;
        if (($tid = (int) Request::query('template', 0)) > 0 && ($t = Template::owned($tid, $aid))) {
            $c = ['name' => $t['name'], 'subject' => $t['subject'], 'html_body' => $t['html_body'], 'text_body' => (string) $t['text_body'], 'template_id' => $t['id']];
        } elseif (($fid = (int) Request::query('from', 0)) > 0 && ($src = Campaign::owned($fid, $aid))) {
            $c = ['name' => 'Copy of ' . $src['name'], 'subject' => $src['subject'], 'subject_b' => $src['subject_b'], 'html_body' => $src['html_body'], 'text_body' => (string) $src['text_body'],
                  'template_id' => $src['template_id'], 'smtp_account_id' => $src['smtp_account_id'], 'batch_size' => $src['batch_size'],
                  'delay_seconds' => $src['delay_seconds'], 'track_opens' => $src['track_opens'], 'track_clicks' => $src['track_clicks'],
                  'repeat_rule' => $src['repeat_rule'], 'segment_id' => $src['segment_id'] ?? null];
            $selected = Campaign::groupIds((int) $src['id']);
            $copyFrom = (int) $src['id'];
        } elseif (($starter = StarterTemplates::all()[(string) Request::query('starter', '')] ?? null) !== null) {
            $c = ['subject' => $starter['subject'], 'html_body' => $starter['html'], 'text_body' => ''];
        }
        if (($day = (string) Request::query('date', '')) !== '' && ($at = CalendarRules::dayToUtc($day, user_tz())) !== null && $at >= gmdate('Y-m-d H:i:s', time() - 86400)) {
            $c = ($c ?? []) + ['scheduled_at' => $at]; // picked a day on the Calendar: start with 09:00 that day
        }
        $this->form($c, $selected ?? [], $copyFrom ?? 0);
    }

    public function edit(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        $this->notDirect($c);
        $this->mustBeEditable($c);
        $this->form($c, Campaign::groupIds($id));
    }

    private function form(?array $c, array $selected, int $copyFrom = 0): void
    {
        $aid = Account::id();
        $old = (array) Session::flashed('old', []);
        if (isset($old['groups'])) {
            $selected = array_map('intval', (array) $old['groups']);
        }
        $tz = user_tz();
        $this->view('campaigns/form', [
            'title'     => ($c && isset($c['id'])) ? 'Edit campaign' : 'New campaign',
            'c'         => $c,
            'groups'    => ContactGroup::withCounts($aid),
            'segments'  => Segment::forAccount($aid),
            'smtp'      => Senders::smtp($aid),
            'templates' => Template::withBodies($aid),
            'selected'  => $selected,
            'tz'        => $tz,
            'localTime' => CampaignRules::utcToLocalInput($c['scheduled_at'] ?? null, $tz),
            'untilDate' => substr(CampaignRules::utcToLocalInput($c['repeat_until'] ?? null, $tz), 0, 10),
            'attachments' => isset($c['id']) ? AttachmentService::forCampaign((int) $c['id']) : ($copyFrom > 0 ? AttachmentService::forCampaign($copyFrom) : []),
            'copyFrom'  => $copyFrom,
        ]);
    }

    public function store(): void
    {
        [$data, $groupIds, $mode, $error] = $this->collect(null);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('campaigns/create', $this->keep());
        }
        $aid = Account::id();
        $copyFrom = (int) Request::post('copy_attachments_from', 0);
        $source = $copyFrom > 0 ? Campaign::owned($copyFrom, $aid) : null;
        [$haveN, $haveB] = $source ? AttachmentService::campaignTotals((int) $source['id']) : [0, 0];
        $files = AttachmentRules::normalize($_FILES['attachments'] ?? null);
        if (($err = AttachmentRules::validate($files, $haveN, $haveB)) !== null) {
            flash('danger', t(':err Nothing was saved; choose the files again.', ['err' => $err]));
            $this->back('campaigns/create', $this->keep());
        }
        $id = Campaign::insert($data + ['user_id' => $aid]);
        Campaign::saveGroups($id, $groupIds);
        if ($source) {
            AttachmentService::copyCampaign($aid, (int) $source['id'], $id);
        }
        AttachmentService::addToCampaign($aid, $id, $files);
        ActivityLog::log((int) Auth::user()['id'], 'campaign.create', 'campaign', $id, $data['name'] . ' [' . $mode . ']');
        $this->afterSave($id, $mode, $groupIds, (int) $data['smtp_account_id']);
        redirect('campaigns/' . $id);
    }

    public function update(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        $this->notDirect($c);
        $this->mustBeEditable($c);
        [$data, $groupIds, $mode, $error] = $this->collect($c);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('campaigns/' . $id . '/edit', $this->keep());
        }
        $aid = Account::id();
        $remove = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['remove_attachments'] ?? [])))));
        $haveN = 0;
        $haveB = 0;
        foreach (AttachmentService::forCampaign($id) as $a) {
            if (!in_array((int) $a['id'], $remove, true)) {
                $haveN++;
                $haveB += (int) $a['size_bytes'];
            }
        }
        $files = AttachmentRules::normalize($_FILES['attachments'] ?? null);
        if (($err = AttachmentRules::validate($files, $haveN, $haveB)) !== null) {
            flash('danger', t(':err Nothing was saved; choose the files again.', ['err' => $err]));
            $this->back('campaigns/' . $id . '/edit', $this->keep());
        }
        Campaign::update($id, $data);
        Campaign::saveGroups($id, $groupIds);
        AttachmentService::removeFromCampaign($aid, $id, $remove);
        AttachmentService::addToCampaign($aid, $id, $files);
        ActivityLog::log((int) Auth::user()['id'], 'campaign.update', 'campaign', $id, $data['name'] . ' [' . $mode . ']');
        $this->afterSave($id, $mode, $groupIds, (int) $data['smtp_account_id']);
        redirect('campaigns/' . $id);
    }

    /** Friendly warnings after saving. They never block the save. */
    private function afterSave(int $id, string $mode, array $groupIds, int $smtpId): void
    {
        $aid = Account::id();
        $sid = (int) (Campaign::find($id)['segment_id'] ?? 0);
        $audience = CampaignService::audienceCount($aid, $groupIds, $sid > 0 ? Segment::owned($sid, $aid) : null);
        if ($mode === 'draft') {
            flash('success', t('Draft saved. :n contact(s) can be emailed in the selected group(s).', ['n' => $audience]));
            return;
        }
        $msgs = [];
        $limit = Account::limit('max_emails_month');
        if ($limit !== null) {
            $left = max(0, $limit - UsageCounter::used($aid));
            if ($audience > $left) {
                $msgs[] = "Your plan has {$left} email(s) left this month but this campaign has {$audience} recipients, so it will pause when the limit is reached.";
            }
        }
        $acct = SmtpAccount::owned($smtpId, $aid);
        if ($acct && (int) $acct['is_verified'] !== 1) {
            $msgs[] = 'The sending account has not passed a test yet. Use "Send test" in Settings to confirm it works.';
        }
        if ($audience === 0) {
            $msgs[] = 'Nobody is currently subscribed in the selected groups, so nothing would be sent.';
        }
        flash($msgs ? 'warning' : 'success', t('Campaign scheduled for :n contact(s). Sending starts on the next cron run after the scheduled time.', ['n' => $audience]) . ($msgs ? ' ' . implode(' ', $msgs) : ''));
    }

    // ---- report -----------------------------------------------------------

    public function show(int $id): void
    {
        $c = $this->owned($id);
        $filter = (string) Request::query('r', '');
        if (!in_array($filter, ['', 'pending', 'sent', 'delivered', 'bounced_hard', 'bounced_soft', 'failed', 'skipped', 'opened', 'clicked', 'unsubscribed'], true)) {
            $filter = '';
        }
        $count = Campaign::recipientCount($id, $filter);
        $pages = max(1, (int) ceil($count / self::RECIPIENTS_PER_PAGE));
        $page = min($pages, max(1, (int) Request::query('page', 1)));
        $groupIds = Campaign::groupIds($id);

        $this->view('campaigns/show', [
            'title'      => $c['name'],
            'c'          => $c,
            'stats'      => Campaign::stats($id),
            'timeline'   => !empty($c['started_at']) ? \App\Services\CampaignAnalytics::timeline(\App\Services\CampaignAnalytics::timelineRows($id, (string) $c['started_at'])) : [],
            'ab'         => $c['subject_b'] !== null ? AbTest::compare(Campaign::abStats($id)) : null,
            'groups'     => Campaign::groupNames($id),
            'acct'       => SmtpAccount::find((int) $c['smtp_account_id']),
            'links'      => Campaign::links($id),
            'attachments' => AttachmentService::forCampaign($id),
            'recipients' => Campaign::recipients($id, $filter, $page, self::RECIPIENTS_PER_PAGE),
            'filter'     => $filter,
            'page'       => $page,
            'pages'      => $pages,
            'audience'   => in_array($c['status'], Campaign::EDITABLE, true) ? CampaignService::audienceCount(Account::id(), $groupIds, !empty($c['segment_id']) ? Segment::owned((int) $c['segment_id'], Account::id()) : null) : null,
            'segment'    => !empty($c['segment_id']) ? Segment::owned((int) $c['segment_id'], Account::id()) : null,
        ]);
    }

    public function export(int $id): void
    {
        $c = $this->owned($id);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="campaign-' . (int) $id . '-recipients.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['email', 'status', 'sent_at_utc', 'opens', 'clicks', 'unsubscribed_at_utc', 'error'], ',', '"', '');
        $page = 1;
        do {
            $rows = Campaign::recipients((int) $c['id'], '', $page++, 1000);
            foreach ($rows as $r) {
                fputcsv($out, array_map([\App\Services\Csv::class, 'safeCell'], [
                    (string) $r['email'], (string) $r['status'], (string) $r['sent_at'], (string) $r['open_count'],
                    (string) $r['click_count'], (string) $r['unsubscribed_at'], (string) $r['error_message'],
                ]), ',', '"', '');
            }
        } while (count($rows) === 1000);
        fclose($out);
        exit;
    }

    // ---- actions ----------------------------------------------------------

    /** Draft -> send as soon as cron next runs. */
    public function sendNow(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        if ($c['status'] !== 'draft') {
            flash('warning', 'Only drafts can be sent from here.');
            redirect('campaigns/' . $id);
        }
        if (!Campaign::groupIds($id)) {
            flash('danger', 'Choose at least one group first (Edit).');
            redirect('campaigns/' . $id);
        }
        if (!Senders::smtpOwned((int) $c['smtp_account_id'], Account::id())) {
            flash('danger', 'You do not have access to the sending account this campaign uses. Ask the account owner.');
            redirect('campaigns/' . $id);
        }
        Campaign::update($id, ['status' => 'scheduled', 'scheduled_at' => now()]);
        ActivityLog::log((int) Auth::user()['id'], 'campaign.send_now', 'campaign', $id, $c['name']);
        flash('success', 'Queued. Sending starts on the next cron run (within a minute if cron runs every minute).');
        redirect('campaigns/' . $id);
    }

    public function pause(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        if (!in_array($c['status'], ['scheduled', 'sending'], true)) {
            flash('warning', 'Only scheduled or sending campaigns can be paused.');
            redirect('campaigns/' . $id);
        }
        Campaign::update($id, ['status' => 'paused', 'last_error' => null]);
        flash('success', 'Campaign paused. Messages not yet sent stay queued.');
        redirect('campaigns/' . $id);
    }

    public function resume(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        if ($c['status'] !== 'paused') {
            flash('warning', 'This campaign is not paused.');
            redirect('campaigns/' . $id);
        }
        if (!Senders::smtpOwned((int) $c['smtp_account_id'], Account::id())) {
            flash('danger', 'You do not have access to the sending account this campaign uses. Ask the account owner.');
            redirect('campaigns/' . $id);
        }
        $started = $c['started_at'] !== null;
        Campaign::update($id, ['status' => $started ? 'sending' : 'scheduled', 'last_error' => null]);
        flash('success', 'Campaign resumed.');
        redirect('campaigns/' . $id);
    }

    public function cancel(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        if (!in_array($c['status'], ['scheduled', 'sending', 'paused'], true)) {
            flash('warning', 'This campaign cannot be cancelled.');
            redirect('campaigns/' . $id);
        }
        CampaignService::cancel($id);
        ActivityLog::log((int) Auth::user()['id'], 'campaign.cancel', 'campaign', $id, $c['name']);
        flash('success', 'Campaign cancelled. Anything not yet sent was skipped.');
        redirect('campaigns/' . $id);
    }

    public function destroy(int $id): void
    {
        $c = $this->owned($id);
        $this->notAutomation($c);
        if ($c['status'] === 'sending') {
            flash('warning', 'Pause or cancel the campaign before deleting it.');
            redirect('campaigns/' . $id);
        }
        AttachmentService::deleteForCampaign(Account::id(), $id);
        Campaign::delete($id); // recipients, links and events go with it
        ActivityLog::log((int) Auth::user()['id'], 'campaign.delete', 'campaign', $id, $c['name']);
        flash('success', 'Campaign and its report were deleted.');
        redirect('campaigns');
    }

    /** Rule-of-thumb check of subject and body, returned as JSON for the editor's "Check before sending" button. */
    public function contentCheck(): void
    {
        $r = \App\Services\ContentCheck::check(
            (string) Request::post('subject', ''),
            (string) Request::post('html_body', ''),
            (string) Request::post('text_body', '')
        );
        $issues = [];
        foreach ($r['issues'] as $i) {
            $issues[] = ['severity' => $i['severity'], 'points' => $i['points'], 'text' => \App\Services\ContentCheck::sentence($i)];
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'score' => $r['score'],
            'level' => $r['level'],
            'label' => match ($r['level']) {
                'good'  => t('Looks good'),
                'fair'  => t('Could be better'),
                default => t('Likely to be filtered'),
            },
            'empty' => t('Nothing to fix.'),
            'issues' => $issues,
        ]);
    }

    /** One real message to an address you choose, sent through the campaign's SMTP account. No tracking, no queue. */
    public function testSend(int $id): void
    {
        $c = $this->owned($id);
        $to = strtolower(Request::str('to', 190)) ?: (string) Auth::user()['email'];
        if (!MimeMessage::isValidEmail($to)) {
            flash('danger', 'Enter a valid email address for the test.');
            redirect('campaigns/' . $id);
        }
        $acct = Senders::smtpOwned((int) $c['smtp_account_id'], Account::id());
        if (!$acct) {
            flash('danger', 'The sending account for this campaign no longer exists.');
            redirect('campaigns/' . $id);
        }
        @set_time_limit(60);
        $base = (string) Setting::get('base_url', '') ?: ((Request::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . Request::base());
        $u = Auth::user();
        $parts = explode(' ', (string) $u['name'], 2);
        $sample = ['email' => $to, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'company' => 'Sample Company', 'phone' => '', 'custom_fields' => null];
        try {
            [$files, $missing] = AttachmentService::forSending(Account::id(), (int) $id);
            if ($missing) {
                flash('danger', t('An attached file is missing from the server: :files. Edit the campaign and attach it again.', ['files' => implode(', ', $missing)]));
                redirect('campaigns/' . $id);
            }
            [, $raw] = MessageBuilder::build(['subject' => '[TEST] ' . $c['subject']] + $c, $acct, $sample, null, [], $base, $files);
            $client = Mailer::connect($acct);
            try {
                $client->send((string) $acct['from_email'], $to, $raw);
            } finally {
                $client->close();
            }
            flash('success', t('Test email sent to :to. Merge tags were filled with your own name; links are not tracked in tests.', ['to' => $to]));
        } catch (SmtpException $e) {
            flash('danger', t('Test failed: :why', ['why' => $e->getMessage()]));
        }
        redirect('campaigns/' . $id);
    }

    // ---- helpers ----------------------------------------------------------

    private function owned(int $id): array
    {
        $c = Campaign::owned($id, Account::id());
        if (!$c) {
            $this->abort(404, 'Campaign not found.');
        }
        return $c;
    }

    /** Autoresponder steps are managed from the autoresponder, never directly. */
    private function notAutomation(array $c): void
    {
        if ($c['automation_step_id'] !== null) {
            flash('warning', 'This is part of an autoresponder. Change it from the Autoresponders page.');
            redirect('autoresponders');
        }
    }

    /** A message from Compose cannot be edited once queued; cancel it and write it again. */
    private function notDirect(array $c): void
    {
        if (($c['kind'] ?? 'bulk') === 'direct') {
            flash('warning', 'This is a message from Compose, so it cannot be edited. Cancel it and write a new one.');
            redirect('campaigns/' . $c['id']);
        }
    }

    private function mustBeEditable(array $c): void
    {
        if (!in_array($c['status'], Campaign::EDITABLE, true)) {
            flash('warning', 'This campaign has already started or finished, so it can no longer be edited. Duplicate it to send a changed version.');
            redirect('campaigns/' . $c['id']);
        }
    }

    private function keep(): array
    {
        $k = [];
        foreach (['name', 'subject', 'subject_b', 'html_body', 'text_body', 'template_id', 'smtp_account_id', 'mode', 'scheduled_local', 'repeat_rule', 'repeat_until', 'batch_size', 'delay_seconds'] as $f) {
            $k[$f] = (string) Request::post($f, '');
        }
        $k['groups'] = array_map('intval', (array) ($_POST['groups'] ?? []));
        return $k;
    }

    /** @return array{0:?array,1:array,2:string,3:?string} [data, groupIds, mode, error] */
    private function collect(?array $existing): array
    {
        $aid = Account::id();
        $tz = user_tz();
        $fail = static fn(string $m): array => [null, [], 'draft', $m];

        $name = Request::str('name', 150);
        $subject = str_replace(["\r", "\n"], ' ', Request::str('subject', 255));
        $html = (string) Request::post('html_body', '');
        $text = (string) Request::post('text_body', '');
        $subjectB = str_replace(["\r", "\n"], ' ', Request::str('subject_b', 255));
        if ($subjectB !== '' && strcasecmp($subjectB, $subject) === 0) {
            return $fail('Subject B is the same as the subject line. Write a different one to run an A/B test, or leave it empty.');
        }
        if ($name === '' || $subject === '') {
            return $fail('Campaign name and subject are required.');
        }
        if (trim($html) === '') {
            return $fail('The email body cannot be empty.');
        }
        if (strlen($html) > 1_000_000 || strlen($text) > 500_000) {
            return $fail('That message is too large (limit about 1 MB).');
        }

        $groupIds = ContactGroup::filterOwned($aid, (array) ($_POST['groups'] ?? []));
        if (!$groupIds) {
            return $fail('Choose at least one group to send to.');
        }
        $segmentId = (int) Request::post('segment_id', 0);
        if ($segmentId > 0 && Segment::owned($segmentId, $aid) === null) {
            $segmentId = 0;
        }
        $smtpId = (int) Request::post('smtp_account_id', 0);
        if (!Senders::smtpOwned($smtpId, $aid)) {
            return $fail('Choose a sending account. Add one under Settings → Sending if you have none.');
        }
        $templateId = (int) Request::post('template_id', 0);
        if ($templateId > 0 && !Template::owned($templateId, $aid)) {
            $templateId = 0;
        }

        $mode = Request::str('mode', 5);
        if (!in_array($mode, ['draft', 'now', 'later'], true)) {
            $mode = 'draft';
        }
        $scheduledAt = null;
        $localRaw = Request::str('scheduled_local', 25);
        if ($mode === 'later') {
            $scheduledAt = CampaignRules::localToUtc($localRaw, $tz);
            if ($scheduledAt === null) {
                return $fail('Choose a valid date and time to send.');
            }
            if ($scheduledAt < gmdate('Y-m-d H:i:s', time() - 60)) {
                return $fail('The scheduled time is in the past.');
            }
            if ($scheduledAt > gmdate('Y-m-d H:i:s', time() + 2 * 365 * 86400)) {
                return $fail('The scheduled time is more than two years away.');
            }
        } elseif ($mode === 'now') {
            $scheduledAt = now();
        } elseif ($localRaw !== '') {
            $scheduledAt = CampaignRules::localToUtc($localRaw, $tz); // a draft may remember a planned time
        }

        $repeat = Request::str('repeat_rule', 8);
        if (!in_array($repeat, ['none', 'daily', 'weekly', 'monthly'], true)) {
            $repeat = 'none';
        }
        $until = null;
        if ($repeat !== 'none' && ($u = Request::str('repeat_until', 10)) !== '') {
            $until = CampaignRules::localToUtc($u . 'T23:59', $tz);
            if ($until === null) {
                return $fail('The "repeat until" date is not valid.');
            }
            if ($scheduledAt !== null && $until <= $scheduledAt) {
                return $fail('"Repeat until" must be after the first send time.');
            }
        }

        $batch = filter_var(Request::post('batch_size'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $delay = filter_var(Request::post('delay_seconds'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 60]]);
        if ($batch === false || $delay === false) {
            return $fail('Emails per run must be 1-500 and the pause between emails 0-60 seconds.');
        }

        return [[
            'name' => $name, 'subject' => $subject, 'subject_b' => $subjectB !== '' ? $subjectB : null, 'html_body' => StarterTemplates::sanitize($html),
            'text_body' => trim($text) !== '' ? $text : null,
            'template_id' => $templateId > 0 ? $templateId : null, 'smtp_account_id' => $smtpId,
            'status' => $mode === 'draft' ? 'draft' : 'scheduled',
            'scheduled_at' => $scheduledAt, 'timezone' => $tz,
            'repeat_rule' => $repeat, 'repeat_until' => $until,
            'batch_size' => $batch, 'delay_seconds' => $delay,
            'track_opens' => Request::post('track_opens') ? 1 : 0, 'track_clicks' => Request::post('track_clicks') ? 1 : 0,
            'segment_id' => $segmentId > 0 ? $segmentId : null,
        ], $groupIds, $mode, null];
    }
}
