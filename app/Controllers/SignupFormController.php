<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\ActivityLog;
use App\Models\ContactGroup;
use App\Models\SignupForm;
use App\Services\Account;
use App\Services\Auth;
use App\Services\SignupFields;

/** Owner-side management of public sign-up forms. */
final class SignupFormController extends Controller
{
    public function index(): void
    {
        $this->view('forms/index', ['title' => 'Sign-up forms', 'forms' => SignupForm::listFor(Account::id()), 'base' => site_base()]);
    }

    public function create(): void
    {
        $this->requireManager();
        $this->form(null);
    }

    public function edit(int $id): void
    {
        $this->requireManager();
        $this->form($this->owned($id));
    }

    private function form(?array $f): void
    {
        $old = (array) Session::flashed('old', []);
        $this->view('forms/form', [
            'title'  => $f ? 'Edit form' : 'New sign-up form',
            'f'      => $old + ($f ?? []),
            'id'     => $f['id'] ?? null,
            'key'    => $f['public_key'] ?? null,
            'groups' => ContactGroup::withCounts(Account::id()),
            'base'   => site_base(),
            'defs'   => isset($old['fields_rows']) ? (array) $old['fields_rows'] : SignupFields::decode($f['extra_fields'] ?? null),
        ]);
    }

    public function store(): void
    {
        $this->requireManager();
        [$data, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('forms/create', $this->keep());
        }
        $id = SignupForm::insert($data + ['user_id' => Account::id(), 'public_key' => SignupForm::newKey()]);
        ActivityLog::log((int) Auth::user()['id'], 'form.create', 'signup_form', $id, $data['name']);
        flash('success', 'Form created. Copy the link or embed code below to put it on your website.');
        redirect('forms/' . $id . '/edit');
    }

    public function update(int $id): void
    {
        $this->requireManager();
        $this->owned($id);
        [$data, $error] = $this->collect();
        if ($error !== null) {
            flash('danger', $error);
            $this->back('forms/' . $id . '/edit', $this->keep());
        }
        SignupForm::update($id, $data);
        flash('success', 'Form saved.');
        redirect('forms/' . $id . '/edit');
    }

    public function destroy(int $id): void
    {
        $this->requireManager();
        $f = $this->owned($id);
        SignupForm::delete($id);
        ActivityLog::log((int) Auth::user()['id'], 'form.delete', 'signup_form', $id, $f['name']);
        flash('success', 'Form deleted. Its link and embed code no longer work. People who already subscribed are kept.');
        redirect('forms');
    }

    private function keep(): array
    {
        return [
            'name' => (string) Request::post('name', ''), 'group_id' => (int) Request::post('group_id', 0), 'success_message' => (string) Request::post('success_message', ''),
            'double_opt_in' => Request::post('double_opt_in') ? 1 : 0, 'is_active' => Request::post('is_active') ? 1 : 0,
            'fields_rows' => array_values(array_filter((array) ($_POST['fields'] ?? []), 'is_array')),
        ];
    }

    private function owned(int $id): array
    {
        $f = SignupForm::owned($id, Account::id());
        if (!$f) {
            $this->abort(404, 'Form not found.');
        }
        return $f;
    }

    /** @return array{0:?array,1:?string} */
    private function collect(): array
    {
        $name = Request::str('name', 120);
        if ($name === '') {
            return [null, 'Give the form a name.'];
        }
        $groups = ContactGroup::filterOwned(Account::id(), [(int) Request::post('group_id', 0)]);
        if (!$groups) {
            return [null, 'Choose the group new subscribers should join.'];
        }
        [$defs, $fieldError] = SignupFields::parseEditor((array) ($_POST['fields'] ?? []));
        if ($fieldError !== null) {
            return [null, $fieldError];
        }
        return [[
            'extra_fields' => $defs ? json_encode($defs, JSON_UNESCAPED_UNICODE) : null,
            'name' => $name, 'group_id' => $groups[0],
            'double_opt_in' => Request::post('double_opt_in') ? 1 : 0,
            'success_message' => Request::str('success_message', 255) ?: null,
            'is_active' => Request::post('is_active') ? 1 : 0,
        ], null];
    }
}
