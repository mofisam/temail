<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\Webhook;
use App\Services\Account;
use App\Services\Auth;
use App\Services\Crypto;
use App\Services\WebhookRules;
use App\Services\WebhookService;

/** Settings → Webhooks: send email events to your own website. Owner only. */
final class WebhookController extends Controller
{
    public function index(): void
    {
        $this->requireManager();
        $this->view('settings/webhooks', [
            'title'     => 'Settings',
            'tab'       => 'webhooks',
            'hooks'     => Webhook::forAccount(Account::id()),
            'newSecret' => Session::flashed('new_webhook_secret'),
            'max'       => WebhookRules::MAX_PER_ACCOUNT,
        ]);
    }

    public function store(): void
    {
        $this->requireManager();
        $label = trim(Request::str('label', 80));
        $url = trim(Request::str('url', 500));
        $events = WebhookRules::cleanEvents((array) ($_POST['events'] ?? []));
        $err = $label === '' ? 'Give the webhook a name so you remember what it is for.'
            : (WebhookRules::urlError($url) ?? ($events === [] ? 'Pick at least one event to send.' : null));
        if ($err === null && Webhook::count(['user_id' => Account::id()]) >= WebhookRules::MAX_PER_ACCOUNT) {
            $err = 'You can have at most ' . WebhookRules::MAX_PER_ACCOUNT . ' webhooks. Delete one you no longer use.';
        }
        if ($err !== null) {
            flash('danger', $err);
            $this->back('settings/webhooks', ['label' => $label, 'url' => $url]);
        }
        $secret = WebhookRules::newSecret();
        $id = Webhook::insert([
            'user_id' => Account::id(), 'label' => $label, 'url' => $url, 'secret_enc' => Crypto::encrypt($secret),
            'events' => implode(',', $events),
            // Only events from now on are sent; old history is not replayed.
            'last_event_id' => (int) \App\Core\Database::conn()->value('SELECT COALESCE(MAX(id), 0) FROM email_events'),
        ]);
        ActivityLog::log((int) Auth::user()['id'], 'webhook.create', 'webhook', $id, $label);
        Session::flashNext('new_webhook_secret', $secret);
        redirect('settings/webhooks');
    }

    public function toggle(int $id): void
    {
        $this->requireManager();
        $h = $this->owned($id);
        $on = (int) $h['is_active'] === 0;
        Webhook::update($id, ['is_active' => $on ? 1 : 0, 'failures' => 0, 'next_attempt_at' => null, 'last_error' => null]);
        flash('success', $on ? t('Webhook turned on.') : t('Webhook turned off. Events that happen while it is off are not sent later.'));
        redirect('settings/webhooks');
    }

    /** Sends one sample event now so the owner can see their receiver works. */
    public function test(int $id): void
    {
        $this->requireManager();
        $h = $this->owned($id);
        $secret = Crypto::decrypt((string) $h['secret_enc']);
        if ($secret === null) {
            flash('danger', 'The signing secret cannot be read. Delete this webhook and create a new one.');
            redirect('settings/webhooks');
        }
        [$status, $err] = WebhookService::post((string) $h['url'], $secret, [
            'id' => 'evt_test', 'type' => 'test', 'created_at' => gmdate('c'),
            'data' => ['message' => 'This is a test from TEmailBox.'],
        ]);
        if (WebhookRules::success($status)) {
            flash('success', t('Your receiver answered :status. It is working.', ['status' => $status]));
        } else {
            flash('danger', $err !== null ? t('Test failed: :why', ['why' => $err]) : t('Test failed: your receiver answered :status. It must answer 200 to 299.', ['status' => $status]));
        }
        redirect('settings/webhooks');
    }

    public function destroy(int $id): void
    {
        $this->requireManager();
        $h = $this->owned($id);
        Webhook::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'webhook.delete', 'webhook', $id, (string) $h['label']);
        flash('success', 'Webhook deleted.');
        redirect('settings/webhooks');
    }

    private function owned(int $id): array
    {
        $h = Webhook::owned($id, Account::id());
        if (!$h) {
            $this->abort(404, 'Webhook not found.');
        }
        return $h;
    }
}
