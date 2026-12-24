<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\Mailbox;
use App\Models\SmtpAccount;
use App\Services\Account;
use App\Services\ConnectionAdvice;
use App\Services\ServerProbe;
use App\Services\Auth;
use App\Services\Crypto;
use App\Services\ImapClient;
use App\Services\MimeMessage;
use App\Services\NetGuard;

/** Mailboxes the app READS from (inbox + bounce notices). Sending accounts are in SmtpController. */
final class MailboxController extends Controller
{
    public function index(): void
    {
        $this->view('settings/mailbox_index', [
            'title'     => 'Settings',
            'tab'       => 'mailboxes',
            'mailboxes' => Mailbox::forAccount(Account::id()),
        ]);
    }

    public function create(): void
    {
        $this->requireManager();
        $this->view('settings/mailbox_form', [
            'title' => 'Settings', 'tab' => 'mailboxes', 'm' => null,
            'smtp'  => SmtpAccount::forAccount(Account::id()),
        ]);
    }

    public function store(): void
    {
        $this->requireManager();
        [$data, $error] = $this->collect(null);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('settings/mailboxes/create', $this->keep());
        }
        $id = Mailbox::insert($data + ['user_id' => Account::id()]);
        ActivityLog::log((int) Auth::user()['id'], 'mailbox.create', 'mailbox', $id, $data['email']);
        flash('success', 'Mailbox saved. Use "Test" to confirm the login works.');
        redirect('settings/mailboxes');
    }

    public function edit(int $id): void
    {
        $this->requireManager();
        $this->view('settings/mailbox_form', [
            'title' => 'Settings', 'tab' => 'mailboxes', 'm' => $this->owned($id),
            'smtp'  => SmtpAccount::forAccount(Account::id()),
        ]);
    }

    public function update(int $id): void
    {
        $this->requireManager();
        $m = $this->owned($id);
        [$data, $error] = $this->collect($m);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('settings/mailboxes/' . $id . '/edit', $this->keep());
        }
        // A different server/login means the saved "last fetched UID" no longer applies.
        foreach (['host', 'port', 'username', 'protocol'] as $k) {
            if ($data[$k] != $m[$k]) {
                $data['last_uid'] = 0;
                break;
            }
        }
        Mailbox::update($id, $data);
        ActivityLog::log((int) Auth::user()['id'], 'mailbox.update', 'mailbox', $id, $data['email']);
        flash('success', 'Mailbox updated.');
        redirect('settings/mailboxes');
    }

    public function test(int $id): void
    {
        $this->requireManager();
        $m = $this->owned($id);
        @set_time_limit(45);
        try {
            if ($m['protocol'] !== 'imap') {
                throw new \RuntimeException('Only IMAP mailboxes can be tested and synced. Edit this mailbox and choose IMAP.');
            }
            $pass = Crypto::decrypt((string) $m['password_enc']);
            if ($pass === null) {
                throw new \RuntimeException('The saved password could not be read. Edit the mailbox and enter it again.');
            }
            if (($err = NetGuard::hostError((string) $m['host'])) !== null) {
                throw new \RuntimeException($err);
            }
            $imap = new ImapClient((string) $m['host'], (int) $m['port'], (string) $m['encryption'], 15, Config::get('smtp_verify_peer', true) !== false && (int) ($m['verify_cert'] ?? 1) === 1);
            $imap->connect();
            $imap->login((string) $m['username'], $pass);
            $count = $imap->select('INBOX');
            $imap->close();
            Mailbox::update($id, ['last_error' => null]);
            flash('success', t('Connected. The inbox has :n message(s).', ['n' => $count]));
        } catch (\RuntimeException $e) {
            $advice = ConnectionAdvice::forFailure($e->getMessage(), (string) $m['host'], (int) $m['port'], 'imap', ServerProbe::inspect((string) $m['host'], (int) $m['port'], (string) $m['encryption'], 'imap'));
            $full = $e->getMessage() . ($advice !== '' ? "\n\n" . $advice : '');
            Mailbox::update($id, ['last_error' => mb_substr($full, 0, 1800)]);
            flash('danger', t('Test failed: :why', ['why' => $full]));
        }
        redirect('settings/mailboxes');
    }

    public function toggle(int $id): void
    {
        $this->requireManager();
        $m = $this->owned($id);
        Mailbox::update($id, ['is_active' => (int) $m['is_active'] === 1 ? 0 : 1]);
        flash('success', (int) $m['is_active'] === 1 ? t('Mailbox paused.') : t('Mailbox enabled.'));
        redirect('settings/mailboxes');
    }

    public function destroy(int $id): void
    {
        $this->requireManager();
        $m = $this->owned($id);
        \App\Services\AttachmentService::deleteMailboxFiles(Account::id(), $id);
        Mailbox::delete($id); // received messages are removed with it (ON DELETE CASCADE)
        ActivityLog::log((int) Auth::user()['id'], 'mailbox.delete', 'mailbox', $id, $m['email']);
        flash('success', 'Mailbox removed.');
        redirect('settings/mailboxes');
    }

    // ---------------------------------------------------------------------

    private function owned(int $id): array
    {
        $m = Mailbox::owned($id, Account::id());
        if (!$m) {
            $this->abort(404, 'Mailbox not found.');
        }
        return $m;
    }

    private function keep(): array
    {
        $k = [];
        foreach (['label', 'email', 'protocol', 'host', 'port', 'encryption', 'username', 'purpose', 'smtp_account_id', 'trust_cert'] as $f) {
            $k[$f] = Request::str($f, 190);
        }
        return $k;
    }

    /** @return array{0:?array,1:?string} */
    private function collect(?array $existing): array
    {
        $label = Request::str('label', 80);
        $email = strtolower(Request::str('email', 190));
        $proto = Request::str('protocol', 4);
        $host = strtolower(Request::str('host', 190));
        $port = filter_var(Request::post('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $enc = Request::str('encryption', 4);
        $user = Request::str('username', 190);
        $pass = (string) Request::post('password', '');
        $purpose = Request::str('purpose', 8);
        $smtpId = (int) Request::post('smtp_account_id', 0);

        if ($label === '') {
            return [null, 'Label is required.'];
        }
        if (!MimeMessage::isValidEmail($email)) {
            return [null, 'Enter the mailbox email address.'];
        }
        if (!in_array($proto, ['imap', 'pop3'], true)) {
            return [null, 'Choose IMAP or POP3.'];
        }
        if (($err = NetGuard::hostError($host)) !== null) {
            return [null, $err];
        }
        if ($port === false) {
            return [null, 'Port must be a number between 1 and 65535.'];
        }
        if (!in_array($enc, ['none', 'tls', 'ssl'], true)) {
            return [null, 'Choose an encryption type.'];
        }
        if ($user === '') {
            return [null, 'Username is required.'];
        }
        if ($existing === null && $pass === '') {
            return [null, 'Password is required.'];
        }
        if (!in_array($purpose, ['inbox', 'bounces', 'both'], true)) {
            return [null, 'Choose what this mailbox is used for.'];
        }
        if (preg_match('/[\r\n\0]/', $pass . $user)) {
            return [null, 'Username and password cannot contain line breaks.'];
        }
        if ($smtpId > 0 && !SmtpAccount::owned($smtpId, Account::id())) {
            return [null, 'That sending account does not exist.'];
        }

        $data = [
            'label' => $label, 'email' => $email, 'protocol' => $proto, 'host' => $host, 'port' => $port,
            'encryption' => $enc, 'username' => $user, 'purpose' => $purpose, 'verify_cert' => Request::post('trust_cert') ? 0 : 1,
            'smtp_account_id' => $smtpId > 0 ? $smtpId : null,
        ];
        if ($pass !== '') {
            $data['password_enc'] = Crypto::encrypt($pass);
        }
        return [$data, null];
    }
}
