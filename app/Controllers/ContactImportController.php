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
use App\Services\Csv;
use App\Services\MimeMessage;

final class ContactImportController extends Controller
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const CHUNK = 500;
    private const EMAIL_ALIASES = ['email', 'e_mail', 'email_address', 'e_mail_address', 'mail', 'emailaddress'];
    private const NAME_ALIASES = [
        'first_name' => ['first_name', 'firstname', 'first', 'given_name', 'fname'],
        'last_name'  => ['last_name', 'lastname', 'last', 'surname', 'family_name', 'lname'],
        'phone'      => ['phone', 'phone_number', 'mobile', 'telephone', 'tel'],
        'company'    => ['company', 'organization', 'organisation', 'business'],
    ];

    public function form(): void
    {
        $this->view('contacts/import', [
            'title'  => 'Import contacts',
            'groups' => ContactGroup::withCounts(Account::id()),
            'room'   => Account::room('max_contacts', Account::count('contacts')),
            'recent' => Database::conn()->all('SELECT * FROM contact_imports WHERE user_id = ? ORDER BY id DESC LIMIT 5', [Account::id()]),
        ]);
    }

    public function run(): void
    {
        @set_time_limit(300);
        $aid = Account::id();

        $file = $_FILES['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            flash('danger', 'Choose a CSV file to upload (it may be larger than the server allows).');
            redirect('contacts/import');
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            flash('danger', 'That file is larger than 5 MB. Split it into smaller files.');
            redirect('contacts/import');
        }
        if (!in_array(strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true)) {
            flash('danger', 'Only .csv files are supported. In Excel use "Save as CSV".');
            redirect('contacts/import');
        }

        [$headers, $rows] = Csv::read((string) $file['tmp_name']);
        $emailCol = null;
        foreach ($headers as $h) {
            if (in_array($h, self::EMAIL_ALIASES, true)) {
                $emailCol = $h;
                break;
            }
        }
        if ($emailCol === null) {
            flash('danger', 'The first row must be a header row with an "email" column.');
            redirect('contacts/import');
        }
        // Map our fields -> the CSV column that supplies them
        $map = [];
        foreach (self::NAME_ALIASES as $field => $aliases) {
            foreach ($aliases as $a) {
                if (in_array($a, $headers, true)) {
                    $map[$field] = $a;
                    break;
                }
            }
        }
        $used = array_merge([$emailCol], array_values($map));
        $customCols = array_values(array_filter($headers, static fn($h) => $h !== '' && !in_array($h, $used, true) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $h)));
        $customCols = array_slice($customCols, 0, 20);

        $groupIds = ContactGroup::filterOwned($aid, (array) ($_POST['groups'] ?? []));
        $newGroup = Request::str('new_group', 120);
        if ($newGroup !== '') {
            try {
                $groupIds[] = ContactGroup::insert(['user_id' => $aid, 'name' => $newGroup]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() !== 1062) {
                    throw $e;
                }
                $existing = ContactGroup::firstWhere(['user_id' => $aid, 'name' => $newGroup]);
                if ($existing) {
                    $groupIds[] = (int) $existing['id'];
                }
            }
        }
        $groupIds = array_values(array_unique($groupIds));
        $updateExisting = (bool) Request::post('update_existing');

        $room = Account::room('max_contacts', Account::count('contacts'));
        $stats = ['total' => count($rows), 'imported' => 0, 'duplicates' => 0, 'invalid' => 0, 'over_limit' => 0, 'suppressed' => 0, 'updated' => 0];
        $db = Database::conn();

        // Clean + de-duplicate inside the file first
        $clean = [];
        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row[$emailCol] ?? '')));
            if (!MimeMessage::isValidEmail($email)) {
                $stats['invalid']++;
                continue;
            }
            if (isset($clean[$email])) {
                $stats['duplicates']++;
                continue;
            }
            $custom = [];
            foreach ($customCols as $col) {
                if (($row[$col] ?? '') !== '') {
                    $custom[$col] = mb_substr($row[$col], 0, 255);
                }
            }
            $clean[$email] = [
                'first_name' => mb_substr($row[$map['first_name'] ?? ''] ?? '', 0, 100) ?: null,
                'last_name'  => mb_substr($row[$map['last_name'] ?? ''] ?? '', 0, 100) ?: null,
                'phone'      => mb_substr($row[$map['phone'] ?? ''] ?? '', 0, 40) ?: null,
                'company'    => mb_substr($row[$map['company'] ?? ''] ?? '', 0, 150) ?: null,
                'custom'     => $custom ? json_encode($custom, JSON_UNESCAPED_UNICODE) : null,
            ];
        }

        $db->begin();
        try {
            foreach (array_chunk($clean, self::CHUNK, true) as $chunk) {
                $emails = array_keys($chunk);
                $marks = implode(',', array_fill(0, count($emails), '?'));

                $existing = [];
                foreach ($db->all('SELECT id, email FROM contacts WHERE user_id = ? AND email IN (' . $marks . ')', array_merge([$aid], $emails)) as $r) {
                    $existing[$r['email']] = (int) $r['id'];
                }
                $suppressed = Suppression::lookup($aid, $emails);

                $toInsert = [];
                foreach ($chunk as $email => $d) {
                    if (isset($existing[$email])) {
                        $stats['duplicates']++;
                        if ($updateExisting) {
                            $db->run(
                                'UPDATE contacts SET first_name = COALESCE(?, first_name), last_name = COALESCE(?, last_name),
                                        phone = COALESCE(?, phone), company = COALESCE(?, company) WHERE id = ? AND user_id = ?',
                                [$d['first_name'], $d['last_name'], $d['phone'], $d['company'], $existing[$email], $aid]
                            );
                            $stats['updated']++;
                        }
                        continue;
                    }
                    if ($room !== null && $room <= 0) {
                        $stats['over_limit']++;
                        continue;
                    }
                    $status = 'subscribed';
                    if (isset($suppressed[$email])) {
                        $status = Suppression::STATUS_FOR_REASON[$suppressed[$email]];
                        $stats['suppressed']++;
                    }
                    $toInsert[$email] = [$d, $status];
                    if ($room !== null) {
                        $room--;
                    }
                }

                if ($toInsert) {
                    $vals = [];
                    $params = [];
                    foreach ($toInsert as $email => [$d, $status]) {
                        $vals[] = "(?, ?, ?, ?, ?, ?, ?, ?, 'import')";
                        array_push($params, $aid, $email, $d['first_name'], $d['last_name'], $d['phone'], $d['company'], $d['custom'], $status);
                    }
                    $db->run(
                        'INSERT IGNORE INTO contacts (user_id, email, first_name, last_name, phone, company, custom_fields, status, source) VALUES ' . implode(',', $vals),
                        $params
                    );
                    $stats['imported'] += count($toInsert);
                }

                // Everyone in this chunk (new or already there) joins the chosen groups
                if ($groupIds) {
                    $ids = $db->all('SELECT id FROM contacts WHERE user_id = ? AND email IN (' . $marks . ')', array_merge([$aid], $emails));
                    $vals = [];
                    $params = [];
                    foreach ($ids as $r) {
                        foreach ($groupIds as $gid) {
                            $vals[] = '(?, ?)';
                            array_push($params, $gid, (int) $r['id']);
                        }
                    }
                    if ($vals) {
                        $db->run('INSERT IGNORE INTO contact_group_members (group_id, contact_id) VALUES ' . implode(',', $vals), $params);
                    }
                }
            }

            $db->run(
                'INSERT INTO contact_imports (user_id, group_id, filename, total_rows, imported, duplicates, invalid) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$aid, $groupIds[0] ?? null, mb_substr(basename((string) $file['name']), 0, 190), $stats['total'], $stats['imported'], $stats['duplicates'], $stats['invalid']]
            );
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }

        ActivityLog::log((int) Auth::user()['id'], 'contacts.import', 'contact', null, "{$stats['imported']} of {$stats['total']} rows");

        $msg = "Imported {$stats['imported']} new contact(s) from {$stats['total']} row(s).";
        $notes = [];
        if ($stats['duplicates']) { $notes[] = "{$stats['duplicates']} duplicate(s) skipped" . ($stats['updated'] ? " ({$stats['updated']} updated)" : ''); }
        if ($stats['invalid']) { $notes[] = "{$stats['invalid']} invalid email(s) skipped"; }
        if ($stats['suppressed']) { $notes[] = "{$stats['suppressed']} previously unsubscribed/bounced address(es) kept as not-emailable"; }
        if ($stats['over_limit']) { $notes[] = "{$stats['over_limit']} not imported because you reached your plan's contact limit"; }
        flash($stats['over_limit'] ? 'warning' : 'success', $msg . ($notes ? ' ' . implode('; ', $notes) . '.' : ''));
        redirect('contacts');
    }

    public function export(): void
    {
        $aid = Account::id();
        $filters = [
            'q' => mb_substr(trim((string) Request::query('q', '')), 0, 100),
            'status' => (string) Request::query('status', ''),
            'group' => (string) Request::query('group', ''),
            'sort' => 'email',
        ];
        $filename = 'contacts-' . gmdate('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 correctly
        fputcsv($out, ['email', 'first_name', 'last_name', 'phone', 'company', 'status', 'groups', 'custom_fields', 'created_at'], ',', '"', '');
        $batch = [];
        foreach (Contact::stream($aid, $filters) as $row) {
            $batch[] = $row;
            if (count($batch) === 500) {
                $this->writeRows($out, $batch);
                $batch = [];
            }
        }
        if ($batch) {
            $this->writeRows($out, $batch);
        }
        fclose($out);
        exit;
    }

    private function writeRows($out, array $rows): void
    {
        $groups = Contact::groupsMap(array_column($rows, 'id'));
        foreach ($rows as $r) {
            $names = implode('; ', array_column($groups[(int) $r['id']] ?? [], 'name'));
            fputcsv($out, array_map([Csv::class, 'safeCell'], [
                (string) $r['email'], (string) $r['first_name'], (string) $r['last_name'], (string) $r['phone'],
                (string) $r['company'], (string) $r['status'], $names, (string) $r['custom_fields'], (string) $r['created_at'],
            ]), ',', '"', '');
        }
    }
}
