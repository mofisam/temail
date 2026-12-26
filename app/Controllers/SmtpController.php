<?php
declare(strict_types=1);

namespace App\Controllers;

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
use App\Services\Mailer;
use App\Services\MimeMessage;
use App\Services\NetGuard;
use App\Services\SmtpException;

final class SmtpController extends Controller
{
    public function index(): void
    {
        $accounts = SmtpAccount::forAccount(Account::id());
        $this->view('settings/smtp_index', [
            'title'    => 'Settings',
            'tab'      => 'smtp',
            'accounts' => $accounts,
            'limit'    => Account::limit('max_smtp_accounts'),
            'me'       => Auth::user(),
        ]);
    }

    public function create(): void
    {
        $this->requireManager();
        $limit = Account::limit('max_smtp_accounts');
        if ($limit !== null && Account::count('smtp_accounts') >= $limit) {
            flash('warning', t('Your plan allows :n SMTP account(s). Remove one or upgrade.', ['n' => $limit]));
            redirect('settings/smtp');
        }
        $this->view('settings/smtp_form', ['title' => 'Settings', 'tab' => 'smtp', 'a' => null]);
    }

    public function store(): void
    {
        $this->requireManager();
        $limit = Account::limit('max_smtp_accounts');
        if ($limit !== null && Account::count('smtp_accounts') >= $limit) {
            flash('warning', t('Your plan allows :n SMTP account(s).', ['n' => $limit]));
            redirect('settings/smtp');
        }
        [$data, $error] = $this->collect(null);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('settings/smtp/create', $this->keep());
        }
        $aid = Account::id();
        $db = Database::conn();
        $db->begin();
        $isFirst = Account::count('smtp_accounts') === 0;
        if ($isFirst) {
            $data['is_default'] = 1;
        } elseif ($data['is_default'] === 1) {
            SmtpAccount::clearDefault($aid);
        }
        $id = SmtpAccount::insert($data + ['user_id' => $aid]);
        $db->commit();
        ActivityLog::log((int) Auth::user()['id'], 'smtp.create', 'smtp_account', $id, $data['label']);
        flash('success', 'SMTP account saved. Use "Send test" to confirm it works.');
        redirect('settings/smtp');
    }

    public function edit(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        $this->view('settings/smtp_form', ['title' => 'Settings', 'tab' => 'smtp', 'a' => $a]);
    }

    public function update(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        [$data, $error] = $this->collect($a);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('settings/smtp/' . $id . '/edit', $this->keep());
        }
        $aid = Account::id();
        if ($data['is_default'] === 1) {
            SmtpAccount::clearDefault($aid);
        } elseif ((int) $a['is_default'] === 1) {
            $data['is_default'] = 1; // an account must stay default until another one is chosen
        }
        // Changed connection details -> must be re-verified
        foreach (['host', 'port', 'encryption', 'username', 'password_enc', 'verify_cert'] as $k) {
            if (($data[$k] ?? $a[$k]) != $a[$k]) {
                $data['is_verified'] = 0;
                break;
            }
        }
        SmtpAccount::update($id, $data);
        ActivityLog::log((int) Auth::user()['id'], 'smtp.update', 'smtp_account', $id, $data['label']);
        flash('success', 'SMTP account updated.');
        redirect('settings/smtp');
    }

    public function test(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        $to = strtolower(Request::str('to', 190)) ?: (string) Auth::user()['email'];
        if (!MimeMessage::isValidEmail($to)) {
            flash('danger', 'Enter a valid email address to send the test to.');
            redirect('settings/smtp');
        }
        @set_time_limit(60);
        try {
            $reply = Mailer::sendTest($a, $to);
            SmtpAccount::update($id, ['is_verified' => 1, 'last_test_at' => now(), 'last_test_result' => 'OK: ' . mb_substr($reply, 0, 200)]);
            flash('success', t('Test email accepted by the server for :to. Check that inbox (and spam).', ['to' => $to]));
        } catch (SmtpException $e) {
            // Connection or login problem (not a refused message): look at who really answers and add plain-language help.
            $advice = $e->stage === null
                ? ConnectionAdvice::forFailure($e->getMessage(), (string) $a['host'], (int) $a['port'], 'smtp', ServerProbe::inspect((string) $a['host'], (int) $a['port'], (string) $a['encryption'], 'smtp'))
                : '';
            $full = $e->getMessage() . ($advice !== '' ? "\n\n" . $advice : '');
            SmtpAccount::update($id, ['is_verified' => 0, 'last_test_at' => now(), 'last_test_result' => 'FAILED: ' . mb_substr($full, 0, 1800)]);
            flash('danger', t('Test failed: :why', ['why' => $full]));
        }
        redirect('settings/smtp');
    }

    public function destroy(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        $inUse = (int) Database::conn()->value("SELECT COUNT(*) FROM campaigns WHERE smtp_account_id = ? AND status IN ('scheduled','queued','sending','paused')", [$id]);
        if ($inUse > 0) {
            flash('warning', 'This account is used by an active or scheduled campaign. Finish or cancel it first.');
            redirect('settings/smtp');
        }
        try {
            SmtpAccount::delete($id);
        } catch (\mysqli_sql_exception) {
            flash('warning', 'This account is referenced by past campaigns and cannot be deleted.');
            redirect('settings/smtp');
        }
        if ((int) $a['is_default'] === 1) {
            $next = Database::conn()->one('SELECT id FROM smtp_accounts WHERE user_id = ? ORDER BY id LIMIT 1', [Account::id()]);
            if ($next) {
                SmtpAccount::update((int) $next['id'], ['is_default' => 1]);
            }
        }
        ActivityLog::log((int) Auth::user()['id'], 'smtp.delete', 'smtp_account', $id, $a['label']);
        flash('success', 'SMTP account removed.');
        redirect('settings/smtp');
    }

    // ---------------------------------------------------------------------

    private function owned(int $id): array
    {
        $a = SmtpAccount::owned($id, Account::id());
        if (!$a) {
            $this->abort(404, 'SMTP account not found.');
        }
        return $a;
    }

    private function keep(): array
    {
        $k = [];
        foreach (['label', 'from_name', 'from_email', 'reply_to', 'host', 'port', 'encryption', 'username', 'daily_limit', 'hourly_limit', 'is_default', 'trust_cert', 'warmup'] as $f) {
            $k[$f] = Request::str($f, 190);
        }
        return $k; // never the password
    }

    /** @return array{0:?array,1:?string} */
    private function collect(?array $existing): array
    {
        $label = Request::str('label', 80);
        $fromName = Request::str('from_name', 120);
        $fromEmail = strtolower(Request::str('from_email', 190));
        $replyTo = strtolower(Request::str('reply_to', 190));
        $host = strtolower(Request::str('host', 190));
        $port = filter_var(Request::post('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $enc = Request::str('encryption', 4);
        $user = Request::str('username', 190);
        $pass = (string) Request::post('password', '');
        $daily = filter_var(Request::post('daily_limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000000]]);
        $hourly = filter_var(Request::post('hourly_limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000000]]);

        if ($label === '' || $fromName === '') {
            return [null, 'Label and "from" name are required.'];
        }
        if (!MimeMessage::isValidEmail($fromEmail)) {
            return [null, 'Enter a valid "from" email address.'];
        }
        if ($replyTo !== '' && !MimeMessage::isValidEmail($replyTo)) {
            return [null, 'The reply-to address is not valid.'];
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
            return [null, 'SMTP username is required.'];
        }
        if ($existing === null && $pass === '') {
            return [null, 'SMTP password is required.'];
        }
        if ($daily === false || $hourly === false) {
            return [null, 'Sending limits must be whole numbers of 1 or more.'];
        }
        if ($hourly > $daily) {
            return [null, 'The hourly limit cannot be higher than the daily limit.'];
        }
        if (preg_match('/[\r\n\0]/', $pass . $user)) {
            return [null, 'Username and password cannot contain line breaks.'];
        }

        $data = [
            'label' => $label, 'from_name' => $fromName, 'from_email' => $fromEmail,
            'reply_to' => $replyTo !== '' ? $replyTo : null,
            'host' => $host, 'port' => $port, 'encryption' => $enc, 'username' => $user,
            'daily_limit' => $daily, 'hourly_limit' => $hourly,
            'is_default' => Request::post('is_default') ? 1 : 0,
            'verify_cert' => Request::post('trust_cert') ? 0 : 1,
            'warmup_started_at' => Request::post('warmup') ? (($existing['warmup_started_at'] ?? null) ?: gmdate('Y-m-d H:i:s')) : null,
        ];
        if ($pass !== '') {
            $data['password_enc'] = Crypto::encrypt($pass);
        }
        return [$data, null];
    }
}
