<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\Autoresponder;
use App\Models\Campaign;
use App\Models\ContactGroup;
use App\Models\SmtpAccount;
use App\Models\Template;
use App\Services\Account;
use App\Services\Senders;
use App\Services\Auth;
use App\Services\AutoresponderRules;
use App\Services\AutoresponderService;

final class AutoresponderController extends Controller
{
    public function index(): void
    {
        $this->view('autoresponders/index', ['title' => 'Autoresponders', 'items' => Autoresponder::listFor(Account::id())]);
    }

    public function create(): void
    {
        $this->requireManager();
        $this->form(null, []);
    }

    public function edit(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        $this->form($a, Autoresponder::steps($id));
    }

    private function form(?array $a, array $steps): void
    {
        $aid = Account::id();
        $old = (array) Session::flashed('old', []);
        if (isset($old['step_template'])) { // came back from a failed save: keep what was typed
            $steps = [];
            foreach ((array) $old['step_template'] as $k => $t) {
                $steps[] = ['template_id' => (int) $t, 'delay_hours' => (string) ($old['step_delay'][$k] ?? '0'), 'campaign_id' => null];
            }
        }
        $stats = [];
        foreach ($steps as $s) {
            if (!empty($s['campaign_id'])) {
                $stats[(int) $s['campaign_id']] = Campaign::stats((int) $s['campaign_id']);
            }
        }
        $this->view('autoresponders/form', [
            'title'     => $a ? 'Edit autoresponder' : 'New autoresponder',
            'a'         => $old + ($a ?? []),
            'id'        => $a['id'] ?? null,
            'steps'     => $steps,
            'stats'     => $stats,
            'progress'  => $a ? Autoresponder::progressCounts((int) $a['id']) : null,
            'groups'    => ContactGroup::withCounts($aid),
            'smtp'      => Senders::smtp($aid),
            'templates' => Template::forAccount($aid),
        ]);
    }

    public function store(): void
    {
        $this->requireManager();
        [$data, $steps, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('autoresponders/create', $this->keep());
        }
        $db = Database::conn();
        $db->begin();
        $id = Autoresponder::insert($data + ['user_id' => Account::id(), 'include_existing' => Request::post('include_existing') ? 1 : 0]);
        foreach ($steps as $i => $s) {
            $db->run('INSERT INTO autoresponder_steps (autoresponder_id, step_order, template_id, delay_hours) VALUES (?, ?, ?, ?)', [$id, $i + 1, $s['template_id'], $s['delay_hours']]);
        }
        $db->commit();
        AutoresponderService::syncCampaigns($id);
        ActivityLog::log((int) Auth::user()['id'], 'autoresponder.create', 'autoresponder', $id, $data['name']);
        flash('success', 'Autoresponder created. People who join the group from now on will receive the sequence (cron/autoresponders.php must be scheduled).');
        redirect('autoresponders/' . $id . '/edit');
    }

    public function update(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        [$data, $steps, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('autoresponders/' . $id . '/edit', $this->keep());
        }
        $db = Database::conn();
        $db->begin();
        Autoresponder::update($id, $data);
        $existing = [];
        foreach ($db->all('SELECT id, step_order FROM autoresponder_steps WHERE autoresponder_id = ?', [$id]) as $r) {
            $existing[(int) $r['step_order']] = (int) $r['id'];
        }
        foreach ($steps as $i => $s) {
            $order = $i + 1;
            if (isset($existing[$order])) {
                $db->run('UPDATE autoresponder_steps SET template_id = ?, delay_hours = ? WHERE id = ?', [$s['template_id'], $s['delay_hours'], $existing[$order]]);
                unset($existing[$order]);
            } else {
                $db->run('INSERT INTO autoresponder_steps (autoresponder_id, step_order, template_id, delay_hours) VALUES (?, ?, ?, ?)', [$id, $order, $s['template_id'], $s['delay_hours']]);
            }
        }
        foreach ($existing as $stepId) { // emails removed from the end of the sequence
            AutoresponderService::detachStep($stepId);
            $db->run('DELETE FROM autoresponder_steps WHERE id = ?', [$stepId]);
        }
        $db->commit();
        AutoresponderService::syncCampaigns($id);
        flash('success', t('Autoresponder saved.') . ((int) $a['is_active'] !== (int) $data['is_active'] ? ' ' . ($data['is_active'] ? t('It is now on.') : t('It is now off: nobody new is enrolled and no further emails are queued.')) : ''));
        redirect('autoresponders/' . $id . '/edit');
    }

    public function destroy(int $id): void
    {
        $this->requireManager();
        $a = $this->owned($id);
        AutoresponderService::remove($id);
        ActivityLog::log((int) Auth::user()['id'], 'autoresponder.delete', 'autoresponder', $id, $a['name']);
        flash('success', 'Autoresponder deleted. The reports of the emails it sent are kept under Campaigns.');
        redirect('autoresponders');
    }

    // ---------------------------------------------------------------------

    private function owned(int $id): array
    {
        $a = Autoresponder::owned($id, Account::id());
        if (!$a) {
            $this->abort(404, 'Autoresponder not found.');
        }
        return $a;
    }

    private function keep(): array
    {
        return [
            'name' => (string) Request::post('name', ''), 'trigger_group_id' => (int) Request::post('trigger_group_id', 0),
            'smtp_account_id' => (int) Request::post('smtp_account_id', 0), 'include_existing' => Request::post('include_existing') ? 1 : 0,
            'is_active' => Request::post('is_active') ? 1 : 0,
            'step_template' => array_values((array) ($_POST['step_template'] ?? [])), 'step_delay' => array_values((array) ($_POST['step_delay'] ?? [])),
        ];
    }

    /** @return array{0:?array,1:array,2:?string} [data, steps, error] */
    private function collect(): array
    {
        $aid = Account::id();
        $name = Request::str('name', 150);
        if ($name === '') {
            return [null, [], 'Give the autoresponder a name.'];
        }
        $group = ContactGroup::filterOwned($aid, [(int) Request::post('trigger_group_id', 0)]);
        if (!$group) {
            return [null, [], 'Choose the group that starts the sequence.'];
        }
        $smtp = Senders::smtpOwned((int) Request::post('smtp_account_id', 0), $aid);
        if (!$smtp) {
            return [null, [], 'Choose a sending account. Add one under Settings if you have none.'];
        }
        $allowed = array_map(static fn($t) => (int) $t['id'], Template::forAccount($aid));
        [$steps, $err] = AutoresponderRules::parseSteps((array) ($_POST['step_template'] ?? []), (array) ($_POST['step_delay'] ?? []), $allowed);
        if ($err !== null) {
            return [null, [], $err];
        }
        return [[
            'name' => $name, 'trigger_group_id' => $group[0], 'smtp_account_id' => (int) $smtp['id'],
            'is_active' => Request::post('is_active') ? 1 : 0,
        ], $steps, null];
    }
}
