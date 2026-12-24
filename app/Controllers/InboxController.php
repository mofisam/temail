<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\InboxMessage;
use App\Models\Mailbox;
use App\Models\SmtpAccount;
use App\Services\Account;
use App\Services\Senders;
use App\Services\Auth;
use App\Services\AttachmentRules;
use App\Services\AttachmentService;
use App\Services\AttachmentStore;
use App\Services\MailSync;
use App\Services\Mailer;
use App\Services\MailView;
use App\Services\MimeMessage;
use App\Services\SmtpException;
use App\Core\Database;

final class InboxController extends Controller
{
    private const PER_PAGE = 30;
    private const FOLDERS = ['inbox', 'sent', 'archive', 'spam', 'trash', 'starred'];

    public function index(): void
    {
        $aid = Account::id();
        $folder = (string) Request::query('f', 'inbox');
        if (!in_array($folder, self::FOLDERS, true)) {
            $folder = 'inbox';
        }
        $q = mb_substr(trim((string) Request::query('q', '')), 0, 100);
        $unreadOnly = (string) Request::query('unread', '') === '1';
        $total = InboxMessage::countIn($aid, $folder, $q, $unreadOnly);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) Request::query('page', 1)));
        $boxes = Senders::mailboxes($aid);

        $this->view('inbox/index', [
            'title'    => 'Inbox',
            'messages' => InboxMessage::listIn($aid, $folder, $q, $unreadOnly, $page, self::PER_PAGE),
            'folder'   => $folder, 'q' => $q, 'unreadOnly' => $unreadOnly,
            'unread'   => InboxMessage::unreadByFolder($aid),
            'total'    => $total, 'page' => $page, 'pages' => $pages,
            'hasMailbox' => $boxes !== [],
            'syncedAt' => $this->lastSync($boxes),
            'errors'   => array_values(array_filter(array_map(static fn($b) => $b['last_error'] ? $b['label'] . ': ' . $b['last_error'] : null, $boxes))),
        ]);
    }

    public function show(int $id): void
    {
        $aid = Account::id();
        $m = $this->owned($id);
        if ((int) $m['is_read'] === 0) {
            InboxMessage::update($id, ['is_read' => 1]);
        }
        $images = (string) Request::query('images', '') === '1';
        $doc = null;
        if (trim((string) $m['body_html']) !== '') {
            $doc = MailView::document((string) $m['body_html'], $images);
        }
        $this->view('inbox/show', [
            'title'   => (string) ($m['subject'] ?: '(no subject)'),
            'm'       => $m,
            'doc'     => $doc,
            'textHtml' => $doc === null ? MailView::text((string) $m['body_text']) : '',
            'images'  => $images,
            'thread'  => $m['thread_key'] ? InboxMessage::thread($aid, (string) $m['thread_key'], $id) : [],
            'attachments' => (int) $m['has_attachments'] ? AttachmentService::forMessage($id) : [],
            'campaign' => $m['related_campaign_id'] ? Database::conn()->one('SELECT id, name FROM campaigns WHERE id = ? AND user_id = ?', [$m['related_campaign_id'], $aid]) : null,
        ]);
    }

    public function compose(): void
    {
        $aid = Account::id();
        $c = ['to' => '', 'subject' => '', 'body' => '', 'reply_to_id' => 0, 'smtp_account_id' => 0];
        if (($rid = (int) Request::query('reply', 0)) > 0 && ($m = InboxMessage::owned($rid, $aid))) {
            $who = $m['folder'] === 'sent' ? trim((string) explode(',', (string) $m['to_emails'])[0]) : (string) $m['from_email'];
            $name = $m['folder'] === 'sent' ? $who : ($m['from_name'] ?: $m['from_email']);
            $c = [
                'to' => $who, 'subject' => MailView::replySubject((string) $m['subject']),
                'body' => MailView::quote((string) ($m['body_text'] ?? ''), (string) $name, human_date($m['received_at'], user_tz(), 'd M Y, H:i')),
                'reply_to_id' => $rid, 'smtp_account_id' => 0,
            ];
            $box = Mailbox::owned((int) $m['mailbox_id'], $aid);
            $c['smtp_account_id'] = (int) ($box['smtp_account_id'] ?? 0);
        }
        $old = (array) Session::flashed('old', []);
        $this->view('inbox/compose', [
            'title' => 'New message', 'c' => $old + $c, 'smtp' => Senders::smtp($aid),
        ]);
    }

    public function send(): void
    {
        $aid = Account::id();
        $to = strtolower(Request::str('to', 190));
        $subject = trim(str_replace(["\r", "\n"], ' ', Request::str('subject', 255)));
        $body = (string) Request::post('body', '');
        $keep = ['to' => $to, 'subject' => $subject, 'body' => $body, 'reply_to_id' => (int) Request::post('reply_to_id', 0), 'smtp_account_id' => (int) Request::post('smtp_account_id', 0)];

        if (!MimeMessage::isValidEmail($to)) {
            flash('danger', 'Enter one valid recipient address. Use Campaigns to email many people.');
            $this->back('inbox/compose', $keep);
        }
        if ($subject === '' || trim($body) === '' || strlen($body) > 200000) {
            flash('danger', 'A subject and a message (under 200 KB) are required.');
            $this->back('inbox/compose', $keep);
        }
        $acct = Senders::smtpOwned($keep['smtp_account_id'], $aid);
        if (!$acct) {
            flash('danger', 'Choose which sending account to use.');
            $this->back('inbox/compose', $keep);
        }
        $files = AttachmentRules::normalize($_FILES['attachments'] ?? null);
        if (($err = AttachmentRules::validate($files)) !== null) {
            flash('danger', $err);
            $this->back('inbox/compose', $keep);
        }
        $orig = $keep['reply_to_id'] > 0 ? InboxMessage::owned($keep['reply_to_id'], $aid) : null;

        $headers = [];
        if ($orig && $orig['message_id']) {
            $headers['In-Reply-To'] = '<' . $orig['message_id'] . '>';
            $headers['References'] = '<' . $orig['message_id'] . '>';
        }
        $domain = substr(strrchr((string) $acct['from_email'], '@') ?: '@localhost', 1);
        @set_time_limit(60);
        try {
            [$mid, $raw] = MimeMessage::build([
                'from_email' => (string) $acct['from_email'], 'from_name' => (string) $acct['from_name'], 'to' => $to,
                'reply_to' => (string) ($acct['reply_to'] ?? ''), 'subject' => $subject, 'text' => $body,
                'html' => '<div style="font:14px/1.5 system-ui,sans-serif;white-space:pre-wrap">' . e($body) . '</div>',
                'message_id_domain' => $domain, 'headers' => $headers,
                'attachments' => array_map(static fn($f) => [
                    'path' => $f['tmp'], 'name' => AttachmentRules::cleanName($f['name']), 'mime' => AttachmentStore::detectMime($f['tmp'], $f['name']),
                ], $files),
            ]);
            $client = Mailer::connect($acct);
            try {
                $client->send((string) $acct['from_email'], $to, $raw);
            } finally {
                $client->close();
            }
        } catch (SmtpException $e) {
            flash('danger', t('Could not send: :why', ['why' => $e->getMessage()]));
            $this->back('inbox/compose', $keep);
        }

        // Keep a copy under "Sent" (needs a mailbox to attach it to).
        $boxes = Senders::mailboxes($aid);
        $box = $orig ? Mailbox::owned((int) $orig['mailbox_id'], $aid) : null;
        foreach ($boxes as $b) {
            $box ??= (int) $b['smtp_account_id'] === (int) $acct['id'] ? $b : null;
        }
        $box ??= $boxes[0] ?? null;
        if ($box) {
            $sentId = InboxMessage::insert([
                'user_id' => $aid, 'mailbox_id' => (int) $box['id'], 'imap_uid' => null, 'message_id' => $mid,
                'in_reply_to' => $orig['message_id'] ?? null, 'thread_key' => $orig['thread_key'] ?? sha1($mid),
                'from_name' => $acct['from_name'], 'from_email' => $acct['from_email'], 'to_emails' => $to, 'subject' => $subject,
                'body_text' => $body, 'folder' => 'sent', 'is_read' => 1, 'received_at' => now(),
                'has_attachments' => $files ? 1 : 0,
            ]);
            if ($files) {
                AttachmentService::storeSent($aid, $sentId, $files);
            }
        }
        ActivityLog::log((int) Auth::user()['id'], 'inbox.send', 'inbox', null, $to);
        flash('success', $box ? t('Message sent to :to.', ['to' => $to]) : t('Message sent to :to. (No mailbox is set up, so no copy was kept.)', ['to' => $to]));
        redirect('inbox?f=sent');
    }

    public function bulk(): void
    {
        $aid = Account::id();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn($i) => $i > 0)));
        $action = Request::str('action', 12);
        $back = $this->safeBack();
        if (!$ids) {
            flash('warning', 'Select at least one message.');
            redirect($back);
        }
        $n = 0;
        switch ($action) {
            case 'read':    $n = InboxMessage::bulkSet($aid, $ids, 'is_read', 1); break;
            case 'unread':  $n = InboxMessage::bulkSet($aid, $ids, 'is_read', 0); break;
            case 'star':    $n = InboxMessage::bulkSet($aid, $ids, 'is_starred', 1); break;
            case 'unstar':  $n = InboxMessage::bulkSet($aid, $ids, 'is_starred', 0); break;
            case 'inbox': case 'archive': case 'spam': case 'trash':
                $n = InboxMessage::bulkSet($aid, $ids, 'folder', $action); break;
            case 'delete':
                AttachmentService::deleteInboxFiles($aid, InboxMessage::trashedIds($aid, $ids));
                $n = InboxMessage::bulkDelete($aid, $ids);
                break;
            default:
                flash('danger', 'Unknown action.');
                redirect($back);
        }
        flash('success', $action === 'delete' ? t(':n message(s) deleted for good (only messages already in Trash can be deleted).', ['n' => $n]) : t('Updated :n message(s).', ['n' => count($ids)]));
        redirect($back);
    }

    public function star(int $id): void
    {
        $m = $this->owned($id);
        InboxMessage::update($id, ['is_starred' => (int) $m['is_starred'] === 1 ? 0 : 1]);
        redirect($this->safeBack('inbox/' . $id));
    }

    public function move(int $id): void
    {
        $this->owned($id);
        $to = Request::str('to', 10);
        if (in_array($to, ['inbox', 'archive', 'spam', 'trash'], true)) {
            InboxMessage::update($id, ['folder' => $to]);
            flash('success', t('Moved to :to.', ['to' => t(ucfirst($to))]));
            redirect('inbox');
        }
        redirect('inbox/' . $id);
    }

    public function markUnread(int $id): void
    {
        $this->owned($id);
        InboxMessage::update($id, ['is_read' => 0]);
        redirect('inbox');
    }

    /** GET /inbox/attachment/{id}: always a forced download, never shown inside the app (a received file is untrusted). */
    public function attachment(int $id): void
    {
        $aid = Account::id();
        $a = AttachmentService::findInbox($id, $aid);
        if (!$a || (string) $a['stored_name'] === '') {
            $this->abort(404, 'This attachment was not kept (it was too large) or no longer exists. Open the message in your mail provider to get it.');
        }
        $path = AttachmentStore::path('inbox', $aid, (string) $a['stored_name']);
        if ($path === null || !is_file($path)) {
            $this->abort(404, 'The attachment file is missing from the server.');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: ' . AttachmentRules::disposition((string) $a['original_name']));
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        readfile($path);
        exit;
    }

    public function sync(): void
    {
        @set_time_limit(60);
        $r = MailSync::syncAccount(Account::id(), 40);
        if ($r['errors']) {
            flash('danger', t('Sync problem: :why', ['why' => implode(' | ', $r['errors'])]));
        } else {
            flash('success', $r['bounces'] ? t('Checked your mailboxes: :n new message(s), :b bounce report(s) processed.', ['n' => $r['stored'], 'b' => $r['bounces']]) : t('Checked your mailboxes: :n new message(s).', ['n' => $r['stored']]));
        }
        redirect($this->safeBack());
    }

    // ---------------------------------------------------------------------

    private function owned(int $id): array
    {
        $m = InboxMessage::owned($id, Account::id());
        if (!$m) {
            $this->abort(404, 'Message not found.');
        }
        return $m;
    }

    /** Return target taken from the form, restricted to inbox URLs (no open redirect). */
    private function safeBack(string $fallback = 'inbox'): string
    {
        $b = (string) Request::post('back', '');
        return preg_match('~^inbox(\?[A-Za-z0-9=&%_.+\-]*)?$~', $b) || preg_match('~^inbox/\d+$~', $b) ? $b : $fallback;
    }

    private function lastSync(array $boxes): ?string
    {
        $t = array_filter(array_column($boxes, 'last_sync_at'));
        return $t ? max($t) : null;
    }
}
