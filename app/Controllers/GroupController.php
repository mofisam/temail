<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\ContactGroup;
use App\Services\Account;
use App\Services\Auth;

final class GroupController extends Controller
{
    public function index(): void
    {
        $this->view('groups/index', [
            'title'  => 'Groups',
            'groups' => ContactGroup::withCounts(Account::id()),
        ]);
    }

    public function store(): void
    {
        [$data, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            redirect('groups');
        }
        try {
            $id = ContactGroup::insert($data + ['user_id' => Account::id()]);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                flash('danger', 'You already have a group with that name.');
                redirect('groups');
            }
            throw $e;
        }
        ActivityLog::log((int) Auth::user()['id'], 'group.create', 'contact_group', $id, $data['name']);
        flash('success', 'Group created.');
        redirect('groups');
    }

    public function update(int $id): void
    {
        $this->owned($id);
        [$data, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            redirect('groups');
        }
        try {
            ContactGroup::update($id, $data);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                flash('danger', 'You already have a group with that name.');
                redirect('groups');
            }
            throw $e;
        }
        flash('success', 'Group updated.');
        redirect('groups');
    }

    /** Deletes the group only; the contacts in it are kept. */
    public function destroy(int $id): void
    {
        $g = $this->owned($id);
        $active = (int) \App\Core\Database::conn()->value(
            "SELECT COUNT(*) FROM campaign_groups cg JOIN campaigns c ON c.id = cg.campaign_id
              WHERE cg.group_id = ? AND c.status IN ('scheduled','queued','sending','paused')",
            [$id]
        );
        if ($active > 0) {
            flash('warning', 'This group is targeted by a scheduled or running campaign. Finish or cancel it first.');
            redirect('groups');
        }
        ContactGroup::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'group.delete', 'contact_group', $id, $g['name']);
        flash('success', 'Group deleted. Its contacts were kept.');
        redirect('groups');
    }

    private function owned(int $id): array
    {
        $g = ContactGroup::owned($id, Account::id());
        if (!$g) {
            $this->abort(404, 'Group not found.');
        }
        return $g;
    }

    /** @return array{0:?array,1:?string} */
    private function collect(): array
    {
        $name = Request::str('name', 120);
        $desc = Request::str('description', 255);
        $color = strtolower(Request::str('color', 7));
        if ($name === '') {
            return [null, 'Group name is required.'];
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $color = '#0d6efd';
        }
        return [['name' => $name, 'description' => $desc !== '' ? $desc : null, 'color' => $color], null];
    }
}
