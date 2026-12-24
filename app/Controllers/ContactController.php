<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Suppression;
use App\Services\Account;
use App\Services\Auth;
use App\Services\MimeMessage;

final class ContactController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): void
    {
        $aid = Account::id();
        $filters = [
            'q'      => mb_substr(trim((string) Request::query('q', '')), 0, 100),
            'status' => (string) Request::query('status', ''),
            'group'  => (string) Request::query('group', ''),
            'sort'   => (string) Request::query('sort', 'newest'),
        ];
        $total = Contact::countFiltered($aid, $filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) Request::query('page', 1)));
        $contacts = Contact::search($aid, $filters, $page, self::PER_PAGE);

        $this->view('contacts/index', [
            'title'    => 'Contacts',
            'contacts' => $contacts,
            'groupsOf' => Contact::groupsMap(array_column($contacts, 'id')),
            'groups'   => ContactGroup::withCounts($aid),
            'filters'  => $filters,
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'allCount' => Account::count('contacts'),
            'limit'    => Account::limit('max_contacts'),
        ]);
    }

    public function create(): void
    {
        $this->form(null);
    }

    public function edit(int $id): void
    {
        $this->form($this->owned($id));
    }

    private function form(?array $c): void
    {
        $old = (array) \App\Core\Session::flashed('old', []);
        if (isset($old['groups'])) {
            $selected = array_map('intval', (array) $old['groups']); // re-showing a failed submit
        } else {
            $selected = $c ? Contact::groupIds((int) $c['id']) : [];
        }
        $this->view('contacts/form', [
            'title'    => $c ? 'Edit contact' : 'Add contact',
            'c'        => $c,
            'groups'   => ContactGroup::withCounts(Account::id()),
            'selected' => $selected,
        ]);
    }

    public function store(): void
    {
        $aid = Account::id();
        $room = Account::room('max_contacts', Account::count('contacts'));
        if ($room !== null && $room < 1) {
            flash('warning', t('You have reached the contact limit of your plan (:n).', ['n' => number_format((int) Account::limit('max_contacts'))]));
            redirect('contacts');
        }
        [$data, $groupIds, $error] = $this->collect($aid, null);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('contacts/create', $this->keep());
        }

        // A person who unsubscribed or bounced stays that way even if added again by hand.
        $sup = Suppression::lookup($aid, [$data['email']]);
        if (isset($sup[$data['email']])) {
            $data['status'] = Suppression::STATUS_FOR_REASON[$sup[$data['email']]];
            flash('warning', t('This address is on your suppression list, so it was saved as ":status" and will not be emailed.', ['status' => $data['status']]));
        }
        try {
            $id = Contact::insert($data + ['user_id' => $aid, 'source' => 'manual']);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                flash('danger', 'A contact with this email already exists.');
                $this->back('contacts/create', $this->keep());
            }
            throw $e;
        }
        Contact::syncGroups($id, $groupIds);
        if ($data['status'] !== 'subscribed' && !isset($sup[$data['email']])) {
            Suppression::add($aid, $data['email'], $data['status'] === 'blocked' ? 'manual' : 'unsubscribed');
        }
        flash('success', 'Contact added.');
        redirect('contacts');
    }

    public function update(int $id): void
    {
        $aid = Account::id();
        $c = $this->owned($id);
        [$data, $groupIds, $error] = $this->collect($aid, $c);
        if ($error !== null) {
            flash('danger', $error);
            $this->back('contacts/' . $id . '/edit', $this->keep());
        }
        $status = $data['status'];
        unset($data['status']);
        try {
            Contact::update($id, $data);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                flash('danger', 'Another contact already uses this email.');
                $this->back('contacts/' . $id . '/edit', $this->keep());
            }
            throw $e;
        }
        if ($data['email'] !== $c['email']) {
            // Suppression follows the address. Carry the old entry over to the new address.
            Database::conn()->run("UPDATE IGNORE suppression_list SET email = ? WHERE user_id = ? AND email = ?", [$data['email'], $aid, $c['email']]);
        }
        $c = Contact::find($id);
        Contact::setStatus($aid, $c, $status);
        Contact::syncGroups($id, $groupIds);
        flash('success', 'Contact updated.');
        redirect('contacts');
    }

    public function destroy(int $id): void
    {
        $this->owned($id);
        Contact::delete($id);
        flash('success', 'Contact deleted. Their unsubscribe/bounce record is kept so they are never re-added by mistake.');
        redirect('contacts');
    }

    /** Actions on many selected contacts at once. */
    public function bulk(): void
    {
        $aid = Account::id();
        $action = Request::str('action', 20);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn($i) => $i > 0)));
        $back = 'contacts' . (($qs = Request::str('return', 300)) !== '' && str_starts_with($qs, '?') ? $qs : '');

        if (!$ids) {
            flash('warning', 'Select at least one contact first.');
            redirect($back);
        }
        if (count($ids) > 1000) {
            flash('warning', 'Select at most 1,000 contacts at a time.');
            redirect($back);
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $db = Database::conn();
        $rows = $db->all('SELECT * FROM contacts WHERE user_id = ? AND id IN (' . $marks . ')', array_merge([$aid], $ids));
        if (!$rows) {
            redirect($back);
        }
        $ids = array_map(static fn($r) => (int) $r['id'], $rows); // only ones that are really ours
        $n = count($ids);

        switch ($action) {
            case 'delete':
                $m = implode(',', array_fill(0, $n, '?'));
                $db->run('DELETE FROM contacts WHERE user_id = ? AND id IN (' . $m . ')', array_merge([$aid], $ids));
                flash('success', t(':n contact(s) deleted.', ['n' => $n]));
                break;
            case 'add_group':
            case 'remove_group':
                $gid = ContactGroup::filterOwned($aid, [(int) Request::post('group_id', 0)])[0] ?? 0;
                if ($gid === 0) {
                    flash('warning', 'Choose a group.');
                    break;
                }
                $db->begin();
                foreach ($ids as $cid) {
                    $action === 'add_group'
                        ? $db->run('INSERT IGNORE INTO contact_group_members (group_id, contact_id) VALUES (?, ?)', [$gid, $cid])
                        : $db->run('DELETE FROM contact_group_members WHERE group_id = ? AND contact_id = ?', [$gid, $cid]);
                }
                $db->commit();
                flash('success', $action === 'add_group' ? t(':n contact(s) added to the group.', ['n' => $n]) : t(':n contact(s) removed from the group.', ['n' => $n]));
                break;
            case 'unsubscribe':
            case 'resubscribe':
                $changed = 0;
                $skipped = 0;
                foreach ($rows as $r) {
                    Contact::setStatus($aid, $r, $action === 'unsubscribe' ? 'unsubscribed' : 'subscribed') ? $changed++ : $skipped++;
                }
                flash('success', t(':n contact(s) updated.', ['n' => $changed]) . ($skipped ? ' ' . t(':n skipped (bounced or complained addresses cannot be changed).', ['n' => $skipped]) : ''));
                break;
            default:
                flash('warning', 'Choose an action.');
        }
        ActivityLog::log((int) Auth::user()['id'], 'contacts.bulk_' . $action, 'contact', null, "{$n} contacts");
        redirect($back);
    }

    // ---------------------------------------------------------------------

    private function owned(int $id): array
    {
        $c = Contact::owned($id, Account::id());
        if (!$c) {
            $this->abort(404, 'Contact not found.');
        }
        return $c;
    }

    private function keep(): array
    {
        $k = [];
        foreach (['email', 'first_name', 'last_name', 'phone', 'company', 'status'] as $f) {
            $k[$f] = (string) Request::post($f, '');
        }
        $k['custom_fields'] = Contact::textFromRows((array) ($_POST['cf_key'] ?? []), (array) ($_POST['cf_value'] ?? []));
        $k['groups'] = array_map('intval', (array) ($_POST['groups'] ?? []));
        return $k;
    }

    /** @return array{0:?array,1:array,2:?string} [data, groupIds, error] */
    private function collect(int $aid, ?array $existing): array
    {
        $email = strtolower(Request::str('email', 190));
        $status = Request::str('status', 12) ?: 'subscribed';
        if (!MimeMessage::isValidEmail($email)) {
            return [null, [], 'Enter a valid email address.'];
        }
        if ($existing === null && !in_array($status, Contact::MANUAL_STATUSES, true)) {
            $status = 'subscribed';
        }
        if ($existing !== null && !in_array($status, Contact::MANUAL_STATUSES, true)) {
            $status = $existing['status']; // bounced/complained stay as they are
        }
        [$custom, $err] = Contact::parseCustomFields(Contact::textFromRows((array) ($_POST['cf_key'] ?? []), (array) ($_POST['cf_value'] ?? [])));
        if ($err !== null) {
            return [null, [], $err];
        }
        $data = [
            'email'         => $email,
            'first_name'    => Request::str('first_name', 100) ?: null,
            'last_name'     => Request::str('last_name', 100) ?: null,
            'phone'         => Request::str('phone', 40) ?: null,
            'company'       => Request::str('company', 150) ?: null,
            'custom_fields' => $custom,
            'status'        => $status,
        ];
        $groupIds = ContactGroup::filterOwned($aid, (array) ($_POST['groups'] ?? []));
        return [$data, $groupIds, null];
    }
}
