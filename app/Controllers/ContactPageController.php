<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Models\ContactMessage;
use App\Services\ContactRules;
use App\Services\Crypto;
use App\Services\Lang;
use App\Services\VendorMail;

/** HOSTED EDITION ONLY. Anyone can write to the vendor here, with or without an account. */
final class ContactPageController extends Controller
{
    public function show(): void
    {
        $me = \App\Services\Auth::user();
        $this->view('contact/index', [
            'title' => t('Contact us'), 'topics' => ContactRules::TOPICS, 'token' => ContactRules::formToken(time(), Crypto::signingKey()),
            'prefill' => ['name' => (string) ($me['name'] ?? ''), 'email' => (string) ($me['email'] ?? ''), 'topic' => (string) Request::query('topic', 'other')],
        ], 'layouts/auth');
    }

    public function send(): void
    {
        $age = ContactRules::formAge(Request::str('t', 80), time(), Crypto::signingKey());
        [$data, $err, $silent] = ContactRules::parse($_POST, $age, Lang::current());
        if ($silent) {
            redirect(url('contact/thanks'));
        }
        if ($data === null) {
            flash('danger', t((string) $err));
            $this->back('contact', ['name' => Request::str('name', 120), 'email' => Request::str('email', 190), 'topic' => Request::str('topic', 20), 'message' => Request::str('message', 4000)]);
        }
        [$ip, $mail] = ContactMessage::recentFrom(Request::ip(), $data['email']);
        if (($limit = ContactRules::throttled($ip, $mail)) !== null) {
            flash('danger', t($limit));
            $this->back('contact', ['name' => $data['name'], 'email' => $data['email'], 'message' => $data['message']]);
        }
        $id = ContactMessage::insert($data + ['ip_address' => Request::ip()]);
        $this->notifyTeam($id, $data);
        redirect(url('contact/thanks'));
    }

    public function thanks(): void
    {
        $this->view('contact/thanks', ['title' => t('Message sent')], 'layouts/auth');
    }

    /** Best effort: the message is already saved, so a mail problem never loses it. */
    private function notifyTeam(int $id, array $d): void
    {
        $to = (string) Config::get('mail.contact_to', '');
        if ($to === '' || !VendorMail::configured()) {
            return;
        }
        $link = VendorMail::appUrl() . '/admin/messages/' . $id;
        $text = "New message on the contact page.\n\nFrom: {$d['name']} <{$d['email']}>\nTopic: " . (ContactRules::TOPICS[$d['topic']] ?? 'Other') . "\n\n{$d['message']}\n\nOpen it: {$link}\n";
        VendorMail::send($to, ['subject' => 'New contact message', 'text' => $text, 'html' => '<pre style="font:14px/1.5 system-ui,sans-serif;white-space:pre-wrap">' . e($text) . '</pre>']);
    }
}
