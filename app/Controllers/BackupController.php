<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Template;
use App\Services\Account;
use App\Services\Auth;
use App\Services\BackupRules;
use App\Services\Csv;
use App\Services\StarterTemplates;

/** Settings → Backup: take your data with you (contacts, groups, templates, campaign summary) and restore templates. Owner only. */
final class BackupController extends Controller
{
    private const PARTS = ['contacts' => 'contacts.csv', 'groups' => 'groups.csv', 'templates' => 'templates.json', 'campaigns' => 'campaigns.csv'];

    public function index(): void
    {
        $aid = Account::id();
        $db = Database::conn();
        $this->view('settings/backup', [
            'title' => 'Backup', 'tab' => 'backup', 'zip' => class_exists(\ZipArchive::class),
            'counts' => [
                'contacts' => (int) $db->value('SELECT COUNT(*) FROM contacts WHERE user_id = ?', [$aid]),
                'groups' => (int) $db->value('SELECT COUNT(*) FROM contact_groups WHERE user_id = ?', [$aid]),
                'templates' => (int) $db->value('SELECT COUNT(*) FROM templates WHERE user_id = ? AND is_system = 0', [$aid]),
                'campaigns' => (int) $db->value('SELECT COUNT(*) FROM campaigns WHERE user_id = ? AND automation_step_id IS NULL AND kind = \'bulk\'', [$aid]),
            ],
        ]);
    }

    public function download(string $what): void
    {
        $aid = Account::id();
        $stamp = gmdate('Ymd-His');
        if ($what === 'all') {
            if (!class_exists(\ZipArchive::class)) {
                $this->abort(404, 'ZIP support is not installed on this server. Download the files one by one.');
            }
            $this->zip($aid, $stamp);
        }
        if (!isset(self::PARTS[$what])) {
            $this->abort(404, 'Unknown backup file.');
        }
        $json = $what === 'templates';
        header('Content-Type: ' . ($json ? 'application/json' : 'text/csv') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="temailbox-' . $what . '-' . $stamp . ($json ? '.json' : '.csv') . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'wb');
        $this->write($what, $aid, $out);
        fclose($out);
        ActivityLog::log((int) Auth::user()['id'], 'backup.download', 'backup', 0, $what);
        exit;
    }

    public function restoreTemplates(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            flash('danger', 'Choose the templates.json file to restore.');
            redirect('settings/backup');
        }
        [$items, $err] = BackupRules::parseTemplates((string) file_get_contents((string) $f['tmp_name'], false, null, 0, BackupRules::MAX_BYTES + 1));
        if ($err !== null) {
            flash('danger', $err);
            redirect('settings/backup');
        }
        $aid = Account::id();
        $taken = array_map('mb_strtolower', array_column(Template::forAccount($aid), 'name'));
        $n = 0;
        foreach ($items as $t) {
            $name = BackupRules::uniqueName($t['name'], $taken);
            $taken[] = mb_strtolower($name);
            Template::insert(['user_id' => $aid, 'name' => $name, 'subject' => $t['subject'], 'html_body' => StarterTemplates::sanitize($t['html_body']),
                'text_body' => $t['text_body'], 'category' => $t['category'], 'is_system' => 0]);
            $n++;
        }
        ActivityLog::log((int) Auth::user()['id'], 'backup.restore_templates', 'backup', 0, (string) $n);
        flash('success', t(':n template(s) restored. Names that already existed got "(restored)" added.', ['n' => $n]));
        redirect('templates');
    }

    private function zip(int $aid, string $stamp): never
    {
        $tmp = sys_get_temp_dir() . '/temailbox_bk_' . bin2hex(random_bytes(6));
        mkdir($tmp, 0700);
        $zipPath = $tmp . '/backup.zip';
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);
        foreach (self::PARTS as $key => $file) {
            $h = fopen("$tmp/$file", 'wb');
            $this->write($key, $aid, $h);
            fclose($h);
            $zip->addFile("$tmp/$file", $file);
        }
        $zip->addFromString('README.txt', "TEmailBox backup, " . gmdate('c') . " (UTC)\n\ncontacts.csv   Re-import with Contacts > Import.\ngroups.csv     Group names and colours.\ntemplates.json Restore with Settings > Backup > Restore templates.\ncampaigns.csv  A summary of past campaigns (the reports themselves are not included).\n");
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="temailbox-backup-' . $stamp . '.zip"');
        header('Content-Length: ' . filesize($zipPath));
        header('Cache-Control: no-store');
        readfile($zipPath);
        array_map('unlink', glob("$tmp/*") ?: []);
        @rmdir($tmp);
        ActivityLog::log((int) Auth::user()['id'], 'backup.download', 'backup', 0, 'all');
        exit;
    }

    /** @param resource $out */
    private function write(string $what, int $aid, $out): void
    {
        $db = Database::conn();
        $row = static fn(array $cells): array => array_map([Csv::class, 'safeCell'], array_map('strval', $cells));
        if ($what === 'templates') {
            $items = [];
            foreach ($db->all('SELECT name, subject, html_body, text_body, category FROM templates WHERE user_id = ? AND is_system = 0 ORDER BY id', [$aid]) as $t) {
                $items[] = $t;
            }
            fwrite($out, json_encode(['format' => 'temailbox-templates', 'version' => 1, 'exported_at' => gmdate('c'), 'templates' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            return;
        }
        fwrite($out, "\xEF\xBB\xBF");
        if ($what === 'contacts') {
            fputcsv($out, ['email', 'first_name', 'last_name', 'phone', 'company', 'status', 'source', 'groups', 'custom_fields', 'created_at'], ',', '"', '');
            $rows = [];
            foreach (Contact::stream($aid, ['sort' => 'email']) as $contact) { // group names are looked up 500 at a time
                $rows[] = $contact;
                if (count($rows) === 500) { $this->contactRows($out, $rows, $row); $rows = []; }
            }
            if ($rows) { $this->contactRows($out, $rows, $row); }
        } elseif ($what === 'groups') {
            fputcsv($out, ['name', 'description', 'color', 'members'], ',', '"', '');
            foreach ($db->all('SELECT g.name, g.description, g.color, (SELECT COUNT(*) FROM contact_group_members m WHERE m.group_id = g.id) AS n FROM contact_groups g WHERE g.user_id = ? ORDER BY g.name', [$aid]) as $g) {
                fputcsv($out, $row([$g['name'], $g['description'], $g['color'], $g['n']]), ',', '"', '');
            }
        } else {
            fputcsv($out, ['name', 'subject', 'status', 'scheduled_at_utc', 'sent', 'opened', 'clicked', 'created_at'], ',', '"', '');
            foreach ($db->all(
                "SELECT c.name, c.subject, c.status, c.scheduled_at, c.created_at,
                        SUM(r.status IN ('sent','delivered','complained','bounced_hard','bounced_soft')) AS sent, SUM(r.open_count > 0) AS opened, SUM(r.click_count > 0) AS clicked
                   FROM campaigns c LEFT JOIN campaign_recipients r ON r.campaign_id = c.id
                  WHERE c.user_id = ? AND c.automation_step_id IS NULL AND kind = 'bulk' GROUP BY c.id ORDER BY c.id", [$aid]
            ) as $c) {
                fputcsv($out, $row([$c['name'], $c['subject'], $c['status'], $c['scheduled_at'], $c['sent'] ?? 0, $c['opened'] ?? 0, $c['clicked'] ?? 0, $c['created_at']]), ',', '"', '');
            }
        }
    }

    /** @param resource $out */
    private function contactRows($out, array $rows, callable $row): void
    {
        $groups = Contact::groupsMap(array_column($rows, 'id'));
        foreach ($rows as $r) {
            fputcsv($out, $row([$r['email'], $r['first_name'], $r['last_name'], $r['phone'], $r['company'], $r['status'], $r['source'] ?? '',
                implode('; ', array_column($groups[(int) $r['id']] ?? [], 'name')), $r['custom_fields'], $r['created_at']]), ',', '"', '');
        }
    }
}
