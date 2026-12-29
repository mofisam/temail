<?php
declare(strict_types=1);

// Cron entry point for the HOSTED (vendor) site: emails customers whose license ends soon (14 days, 3 days) or just ended.
// Run once a day:
//
//     0 8 * * * /usr/bin/php /full/path/to/temailbox/cron/renewal_reminders.php >> /dev/null 2>&1
//
// Needs MAIL_* and APP_URL in .env. Each reminder is sent once per expiry date; a renewal starts the cycle again.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Services\LicenseNotices;
use App\Services\VendorMail;

if (!Config::installed()) {
    fwrite(STDERR, "TEmailBox is not installed yet.\n");
    exit(1);
}
if (!is_file(ROOT_PATH . '/app/Services/PaymentService.php')) {
    echo "Not needed: this is the self-hosted edition.\n";
    exit(0);
}
if (!VendorMail::configured()) {
    fwrite(STDERR, "Set MAIL_HOST and MAIL_FROM in .env first.\n");
    exit(1);
}

$db = Database::conn();
$db->run('INSERT INTO cron_runs (job, started_at) VALUES (?, ?)', ['renewal_reminders', now()]);
$runId = $db->insertId();
$now = time();
$limit = gmdate('Y-m-d H:i:s', $now + 14 * 86400);
$from = gmdate('Y-m-d H:i:s', $now - 7 * 86400);
$rows = $db->all(
    "SELECT * FROM license_tokens WHERE grant_type = 'paid' AND status IN ('active','expired') AND expires_at IS NOT NULL AND expires_at BETWEEN ? AND ?",
    [$from, $limit]
);
$sent = 0;
$failed = 0;
foreach ($rows as $t) {
    $kind = LicenseNotices::due($t['expires_at'], $now);
    if ($kind === null) {
        continue;
    }
    $on = substr((string) $t['expires_at'], 0, 10);
    if ($db->value('SELECT 1 FROM license_reminders WHERE token_id = ? AND kind = ? AND expires_on = ?', [$t['id'], $kind, $on])) {
        continue;
    }
    $p = $db->one("SELECT email, buyer_name FROM payments WHERE token_id = ? AND status = 'paid' ORDER BY id DESC LIMIT 1", [$t['id']]);
    $to = $p['email'] ?? LicenseNotices::emailFrom($t['issued_to']);
    if (!$to) {
        continue;
    }
    $name = $p['buyer_name'] ?? 'there';
    // Write it in the language of the person's account when we can find it; otherwise the site default.
    $lang = (string) $db->value('SELECT language FROM users WHERE email = ? LIMIT 1', [$to]);
    $lang = \App\Services\Lang::supported($lang) ? $lang : (string) (\App\Models\Setting::get('default_language', 'en') ?: 'en');
    $selfHosted = $t['edition'] === 'selfhosted';
    $url = VendorMail::appUrl() . ($selfHosted ? '/renew' : '/license/renew');
    $mail = LicenseNotices::reminder($kind, $name, (string) $t['expires_at'], $url, app_name(), $selfHosted, $lang);
    if (($err = VendorMail::send($to, $mail)) !== null) {
        fwrite(STDERR, "Could not email $to: $err\n");
        $failed++;
        continue;
    }
    $db->run('INSERT IGNORE INTO license_reminders (token_id, kind, expires_on) VALUES (?, ?, ?)', [$t['id'], $kind, $on]);
    $sent++;
}
$db->run('UPDATE cron_runs SET finished_at = ?, processed = ?, errors = ?, note = ? WHERE id = ?', [now(), $sent, $failed, "sent $sent, failed $failed", $runId]);
echo "Reminders sent: $sent\n";
