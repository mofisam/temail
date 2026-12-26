<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\AdminController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\StaffLog;
use App\Models\LicenseToken;
use App\Models\Plan;
use App\Services\Auth;
use App\Services\HostedLicense;

final class TokenController extends AdminController
{
    public function index(): void
    {
        $status = (string) Request::query('status', '');
        $search = trim((string) Request::query('q', ''));
        $this->view('admin/tokens/index', [
            'title'     => 'License tokens',
            'tokens'    => LicenseToken::listForAdmin($status, mb_substr($search, 0, 100)),
            'newTokens' => Session::flashed('new_tokens', []),
            'status'    => $status,
            'search'    => $search,
            'counts'    => LicenseToken::statusCounts(),
        ]);
    }

    public function create(): void
    {
        $this->view('admin/tokens/create', [
            'title' => 'Generate tokens',
            'plans' => Plan::active(),
        ]);
    }

    public function store(): void
    {
        $plan = Plan::find((int) Request::post('plan_id', 0));
        $grant = Request::str('grant_type', 10);
        $edition = Request::str('edition', 12) === 'selfhosted' ? 'selfhosted' : 'hosted';
        $qty = (int) Request::post('quantity', 1);
        $maxAct = (int) Request::post('max_activations', 1);
        $keep = [
            'plan_id' => (string) Request::post('plan_id', ''), 'grant_type' => $grant, 'edition' => $edition,
            'issued_to' => Request::str('issued_to', 190), 'payment_ref' => Request::str('payment_ref', 120),
            'quantity' => (string) $qty, 'max_activations' => (string) $maxAct, 'notes' => Request::str('notes', 255),
        ];

        if (!$plan || (int) $plan['is_active'] !== 1) {
            flash('danger', 'Choose an active plan.');
            $this->back('admin/tokens/create', $keep);
        }
        if (($e = \App\Services\PaymentRules::editionError($plan, $edition)) !== null) {
            flash('danger', t($e) . ' ' . t('(Plans → tick "Can be self-hosted" to allow it.)'));
            $this->back('admin/tokens/create', $keep);
        }
        if (!in_array($grant, ['paid', 'granted', 'trial'], true)) {
            flash('danger', 'Choose how this token is granted.');
            $this->back('admin/tokens/create', $keep);
        }
        if ($qty < 1 || $qty > 100 || $maxAct < 1 || $maxAct > 50) {
            flash('danger', 'Quantity must be 1–100 and domains per token 1–50.');
            $this->back('admin/tokens/create', $keep);
        }

        $raws = HostedLicense::create([
            'plan_id' => (int) $plan['id'], 'grant_type' => $grant, 'edition' => $edition, 'quantity' => $qty,
            'issued_to' => $keep['issued_to'], 'payment_ref' => $keep['payment_ref'],
            'max_activations' => $maxAct, 'notes' => $keep['notes'], 'created_by' => (int) $this->staff()['id'],
        ]);
        StaffLog::log($this->staff(), 'token.create', 'plan', (int) $plan['id'], $qty . ' token(s), ' . $grant);

        Session::flashNext('new_tokens', $raws);
        flash('success', t(':n token(s) generated. Copy them now: they cannot be shown again.', ['n' => count($raws)]));
        redirect('admin/tokens');
    }

    public function suspend(int $id): void
    {
        $t = $this->token($id);
        if ($t['status'] !== 'active') {
            $this->done('warning', 'Only active tokens can be suspended.');
        }
        LicenseToken::update($id, ['status' => 'suspended']);
        $this->done('success', 'Token suspended. The holder is blocked immediately.', 'token.suspend', $id);
    }

    public function reactivate(int $id): void
    {
        $t = $this->token($id);
        if ($t['status'] !== 'suspended') {
            $this->done('warning', 'Only suspended tokens can be reactivated.');
        }
        LicenseToken::update($id, ['status' => $t['activated_at'] !== null ? 'active' : 'unused']);
        $this->done('success', 'Token reactivated.', 'token.reactivate', $id);
    }

    public function revoke(int $id): void
    {
        $t = $this->token($id);
        if ($t['status'] === 'revoked') {
            $this->done('warning', 'Token is already revoked.');
        }
        $db = Database::conn();
        $db->begin();
        LicenseToken::update($id, ['status' => 'revoked']);
        $db->run('UPDATE license_activations SET is_active = 0 WHERE token_id = ?', [$id]);
        $db->commit();
        $this->done('success', 'Token revoked permanently.', 'token.revoke', $id);
    }

    /** Frees the token so the holder can activate it on a different domain. */
    public function resetDomain(int $id): void
    {
        $this->token($id);
        Database::conn()->run('UPDATE license_activations SET is_active = 0 WHERE token_id = ?', [$id]);
        $this->done('success', 'Domain binding cleared. The holder can now activate on a new domain.', 'token.reset_domain', $id);
    }

    public function extend(int $id): void
    {
        $t = $this->token($id);
        $days = (int) Request::post('days', 0);
        if ($days < 1 || $days > 3650) {
            $this->done('danger', 'Enter a number of days between 1 and 3650.');
        }
        if ($t['status'] === 'unused' || $t['status'] === 'revoked') {
            $this->done('warning', 'Only activated, non-revoked tokens can be extended.');
        }
        if ($t['expires_at'] === null) {
            $this->done('warning', 'This is a lifetime token; there is nothing to extend.');
        }
        $from = max(time(), strtotime($t['expires_at'] . ' UTC'));
        $data = ['expires_at' => gmdate('Y-m-d H:i:s', $from + $days * 86400)];
        if ($t['status'] === 'expired') {
            $data['status'] = 'active';
        }
        LicenseToken::update($id, $data);
        $this->done('success', t('Token extended by :n day(s).', ['n' => $days]), 'token.extend', $id, "+{$days}d");
    }

    public function destroy(int $id): void
    {
        $t = $this->token($id);
        if ($t['status'] !== 'unused') {
            $this->done('warning', 'Only unused tokens can be deleted. Revoke used tokens instead.');
        }
        LicenseToken::delete($id);
        $this->done('success', 'Token deleted.', 'token.delete', $id);
    }

    private function token(int $id): array
    {
        $t = LicenseToken::find($id);
        if (!$t) {
            $this->abort(404, 'Token not found.');
        }
        return $t;
    }

    private function done(string $type, string $msg, ?string $action = null, ?int $id = null, ?string $detail = null): never
    {
        if ($action !== null) {
            StaffLog::log($this->staff(), $action, 'license_token', $id, $detail);
        }
        flash($type, $msg);
        redirect('admin/tokens');
    }
}
