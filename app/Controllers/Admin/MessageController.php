<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Database;
use App\Core\Request;
use App\Models\ContactMessage;
use App\Models\StaffLog;
use App\Services\ContactRules;
use App\Services\VendorMail;

/** HOSTED EDITION ONLY. Messages from the public contact page. */
final class MessageController extends AdminController
{
    public function index(): void
    {
        $status = (string) Request::query('status', '');
        $this->view('admin/messages/index', ['title' => 'Messages', 'rows' => ContactMessage::list($status), 'counts' => ContactMessage::counts(), 'status' => $status]);
    }

    public function show(int $id): void
    {
        $m = ContactMessage::find($id) ?? $this->abort(404, 'Message not found.');
        $this->view('admin/messages/show', ['title' => 'Message from ' . $m['name'], 'm' => $m, 'topics' => ContactRules::TOPICS, 'mailReady' => VendorMail::configured()]);
    }

    public function reply(int $id): void
    {
        $m = ContactMessage::find($id) ?? $this->abort(404, 'Message not found.');
        $text = trim(str_replace("\r\n", "\n", (string) Request::post('reply', '')));
        if (($err = ContactRules::replyError($text)) !== null) {
            flash('danger', $err);
            $this->back('admin/messages/' . $id, ['reply' => $text]);
        }
        $quoted = "\n\n--- Your message ---\n" . preg_replace('/^/m', '> ', (string) $m['message']);
        $body = $text . $quoted . "\n";
        $sent = VendorMail::send((string) $m['email'], ['subject' => 'Re: ' . ContactRules::subjectFor((string) $m['topic']), 'text' => $body, 'html' => '<div style="font:14px/1.6 system-ui,sans-serif;white-space:pre-wrap">' . e($body) . '</div>']);
        if ($sent !== null) {
            flash('danger', t('The reply was not sent: :error', ['error' => $sent]));
            $this->back('admin/messages/' . $id, ['reply' => $text]);
        }
        ContactMessage::update($id, ['status' => 'answered', 'reply' => $text, 'replied_by_name' => mb_substr((string) ($this->staff()['name'] ?? ''), 0, 120), 'replied_at' => gmdate('Y-m-d H:i:s')]);
        StaffLog::log($this->staff(), 'message.reply', 'message', $id, $m['email']);
        flash('success', t('Reply sent to :email.', ['email' => $m['email']]));
        redirect(url('admin/messages'));
    }

    public function status(int $id): void
    {
        $m = ContactMessage::find($id) ?? $this->abort(404, 'Message not found.');
        $to = (string) Request::post('status', '');
        if (!in_array($to, ['new', 'closed'], true)) {
            $this->abort(400, 'Unknown status.');
        }
        ContactMessage::update($id, ['status' => $to]);
        StaffLog::log($this->staff(), 'message.' . $to, 'message', $id, $m['email']);
        flash('success', $to === 'closed' ? 'Message closed.' : 'Message marked as new.');
        redirect(url('admin/messages'));
    }
}
