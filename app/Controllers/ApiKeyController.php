<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\ApiKey;
use App\Services\Account;
use App\Services\ApiKeys;
use App\Services\Auth;

/** Settings → API: create, pause and delete the keys other websites use. Owner only. */
final class ApiKeyController extends Controller
{
    public function index(): void
    {
        $this->requireManager();
        $this->view('settings/api', [
            'title'  => 'Settings',
            'tab'    => 'api',
            'keys'   => ApiKey::forAccount(Account::id()),
            'newKey' => Session::flashed('new_api_key'),
            'base'   => site_base(),
            'max'    => ApiKey::MAX_PER_ACCOUNT,
        ]);
    }

    public function store(): void
    {
        $this->requireManager();
        $label = trim(Request::str('label', 80));
        if ($label === '') {
            flash('danger', 'Give the key a name so you remember where it is used.');
            redirect('settings/api');
        }
        if (ApiKey::count(['user_id' => Account::id()]) >= ApiKey::MAX_PER_ACCOUNT) {
            flash('danger', t('You can have at most :n API keys. Delete one you no longer use.', ['n' => ApiKey::MAX_PER_ACCOUNT]));
            redirect('settings/api');
        }
        $key = ApiKeys::generate();
        $id = ApiKey::insert([
            'user_id' => Account::id(), 'label' => $label, 'key_hash' => ApiKeys::hash($key), 'key_hint' => ApiKeys::hint($key),
        ]);
        ActivityLog::log((int) Auth::user()['id'], 'api_key.create', 'api_key', $id, $label);
        Session::flashNext('new_api_key', $key); // shown once on the next page, never stored in plain text
        redirect('settings/api');
    }

    public function toggle(int $id): void
    {
        $this->requireManager();
        $k = $this->owned($id);
        ApiKey::update($id, ['is_active' => (int) $k['is_active'] === 1 ? 0 : 1]);
        flash('success', (int) $k['is_active'] === 1 ? t('Key turned off. Apps using it will get "unauthorized".') : t('Key turned on.'));
        redirect('settings/api');
    }

    public function destroy(int $id): void
    {
        $this->requireManager();
        $k = $this->owned($id);
        ApiKey::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'api_key.delete', 'api_key', $id, (string) $k['label']);
        flash('success', 'Key deleted.');
        redirect('settings/api');
    }

    private function owned(int $id): array
    {
        $k = ApiKey::owned($id, Account::id());
        if (!$k) {
            $this->abort(404, 'Key not found.');
        }
        return $k;
    }
}
