<?php
declare(strict_types=1);

// SQL smoke test against a REAL MySQL/MariaDB server. Run it once on the machine where you will host the app:
//
//     php tools/sql_smoke.php                  creates a throw-away database "<DB_NAME>_smoke", tests, drops it
//     php tools/sql_smoke.php --db=scratch1    uses an existing EMPTY database you made yourself (never dropped)
//     php tools/sql_smoke.php --keep           does not drop the throw-away database afterwards
//
// It loads database/schema.sql, replays every migration on top (which must be harmless on a full schema),
// adds a few rows and runs the heavier queries of the app: campaign lists and counts, segments of every kind,
// analytics, suppression. It never touches your real database. Needs the .env of this project for the server login.
// The MySQL user needs CREATE/DROP rights unless you pass --db=. Send me every FAIL line.
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Models\Campaign;
use App\Models\Suppression;
use App\Models\Template;
use App\Services\CampaignAnalytics;
use App\Services\CampaignService;
use App\Services\Migrator;
use App\Services\SegmentRules;

$useDb = null;
$keep = false;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--db=([A-Za-z0-9_]{1,60})$/', $a, $m)) { $useDb = $m[1]; }
    if ($a === '--keep') { $keep = true; }
}
$c = (array) Config::get('db', []);
$real = (string) ($c['name'] ?? '');
if ($real === '' && $useDb === null) {
    fwrite(STDERR, "No database login found. Fill in DB_HOST, DB_USER, DB_PASS, DB_NAME in .env first.\n");
    exit(2);
}
$scratch = $useDb ?? ($real . '_smoke');
if ($scratch === $real) {
    fwrite(STDERR, "Refusing to run on your real database ($real). Use another name.\n");
    exit(2);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$pass = 0;
$fail = 0;
function step(string $name, callable $fn): void
{
    global $pass, $fail;
    try {
        $note = $fn();
        $pass++;
        echo "  ok    $name" . (is_string($note) && $note !== '' ? "  ($note)" : '') . "\n";
    } catch (Throwable $e) {
        $fail++;
        echo "  FAIL  $name\n        " . str_replace("\n", "\n        ", $e->getMessage()) . "\n";
    }
}

echo "Server: " . ($c['host'] ?? 'localhost') . ", scratch database: $scratch\n";
try {
    $admin = new mysqli((string) ($c['host'] ?? 'localhost'), (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), '', (int) ($c['port'] ?? 3306));
    $admin->set_charset('utf8mb4');
} catch (Throwable $e) {
    fwrite(STDERR, 'Cannot log in to the database server: ' . $e->getMessage() . "\n");
    exit(2);
}
echo 'Version: ' . $admin->server_info . "\n\n";
$created = false;
if ($useDb === null) {
    try {
        $admin->query("DROP DATABASE IF EXISTS `$scratch`");
        $admin->query("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created = true;
    } catch (Throwable $e) {
        fwrite(STDERR, "Cannot create the scratch database ($e->getMessage()). Make one by hand and run again with --db=NAME.\n");
        exit(2);
    }
}
$admin->select_db($scratch);

step('schema.sql loads without errors', function () use ($admin) {
    $n = 0;
    foreach (Migrator::splitStatements((string) file_get_contents(ROOT_PATH . '/database/schema.sql')) as $i => $stmt) {
        try {
            $admin->query($stmt);
            $n++;
        } catch (Throwable $e) {
            throw new RuntimeException('statement #' . ($i + 1) . ': ' . $e->getMessage() . "\n" . substr(trim($stmt), 0, 160));
        }
    }
    return "$n statements";
});

// everything below talks to the scratch database through the app's own Database class
Config::set('db.name', $scratch);
$db = Database::conn();
$raw = $db->raw();

step('every migration replays harmlessly on the full schema', function () use ($db, $raw) {
    $raw->query('CREATE TABLE IF NOT EXISTS schema_migrations (filename VARCHAR(100) NOT NULL PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    $raw->query('TRUNCATE schema_migrations');
    $r = Migrator::run();
    if ($r['error'] !== null) {
        throw new RuntimeException($r['error']);
    }
    return count($r['done']) . ' files, ' . $r['skipped'] . ' statements already applied';
});

$aid = 0;
$gid = 0;
$cid = 0;
step('sample rows can be inserted', function () use ($db, $raw, &$aid, &$gid, &$cid) {
    $raw->query("INSERT INTO users (name, email, password_hash, role, status) VALUES ('Smoke', 'smoke@example.com', 'x', 'owner', 'active')");
    $aid = (int) $raw->insert_id;
    $raw->query("INSERT INTO smtp_accounts (user_id, label, from_name, from_email, host, username, password_enc) VALUES ($aid, 'Main', 'Smoke', 's@example.com', 'smtp.example.com', 'u', 'x')");
    $smtp = (int) $raw->insert_id;
    $raw->query("INSERT INTO contact_groups (user_id, name) VALUES ($aid, 'All')");
    $gid = (int) $raw->insert_id;
    $rows = [['a@one.com', 'Ada', 'subscribed', 'import', '{"city":"Lagos"}'], ['b@two.org', 'Bo', 'subscribed', 'form', 'NULL'], ['c@one.com', 'Cy', 'unsubscribed', 'manual', 'NULL']];
    foreach ($rows as [$mail, $first, $st, $src, $cf]) {
        $cfSql = $cf === 'NULL' ? 'NULL' : "'" . $raw->real_escape_string($cf) . "'";
        $raw->query("INSERT INTO contacts (user_id, email, first_name, company, status, source, custom_fields) VALUES ($aid, '$mail', '$first', 'Acme', '$st', '$src', $cfSql)");
        $raw->query('INSERT INTO contact_group_members (group_id, contact_id) VALUES (' . $gid . ', ' . (int) $raw->insert_id . ')');
    }
    $raw->query("INSERT INTO campaigns (user_id, name, subject, html_body, smtp_account_id, status, started_at, total_recipients) VALUES ($aid, 'First', 'Hello', '<p>x</p>', $smtp, 'completed', UTC_TIMESTAMP() - INTERVAL 2 DAY, 2)");
    $cid = (int) $raw->insert_id;
    $raw->query("INSERT INTO campaign_recipients (campaign_id, contact_id, email, tracking_id, status, open_count, click_count, sent_at) VALUES ($cid, 1, 'a@one.com', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'delivered', 2, 1, UTC_TIMESTAMP() - INTERVAL 2 DAY)");
    $rid = (int) $raw->insert_id;
    $raw->query("INSERT INTO campaign_recipients (campaign_id, contact_id, email, tracking_id, status, sent_at) VALUES ($cid, 2, 'b@two.org', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'sent', UTC_TIMESTAMP() - INTERVAL 2 DAY)");
    $raw->query("INSERT INTO email_events (recipient_id, campaign_id, event_type, created_at) VALUES ($rid, $cid, 'open', UTC_TIMESTAMP() - INTERVAL 47 HOUR), ($rid, $cid, 'click', UTC_TIMESTAMP() - INTERVAL 46 HOUR)");
});

step('Campaign::countFor / statusCounts / listFor', function () use ($aid) {
    if (Campaign::countFor($aid) !== 1) { throw new RuntimeException('expected 1 campaign'); }
    if (Campaign::statusCounts($aid) !== ['completed' => 1]) { throw new RuntimeException('statusCounts: ' . json_encode(Campaign::statusCounts($aid))); }
    $l = Campaign::listFor($aid, '', 1, 10);
    if (count($l) !== 1 || (int) $l[0]['finished'] !== 2 || (int) $l[0]['opened'] !== 1) { throw new RuntimeException('listFor: ' . json_encode($l)); }
    Campaign::listFor($aid, 'completed', 1, 10);
});
step('Template::forAccount (with and without a search)', function () use ($aid, $raw) {
    $raw->query("INSERT INTO templates (user_id, name, subject, html_body) VALUES ($aid, 'T 100%', 'S', '<p>x</p>')");
    if (count(Template::forAccount($aid)) !== 1 || count(Template::forAccount($aid, '100%')) !== 1) { throw new RuntimeException('search returned the wrong rows'); }
});
step('audience count without a segment', function () use ($aid, $gid) {
    $n = CampaignService::audienceCount($aid, [$gid]);
    if ($n !== 2) { throw new RuntimeException("expected 2 subscribed contacts, got $n"); }
});

$conds = [
    'opened' => ['value' => 30], 'not_opened' => ['value' => 30], 'clicked' => ['value' => 30], 'not_clicked' => ['value' => 30],
    'added_within' => ['value' => 30], 'added_before' => ['value' => 30], 'not_emailed' => ['value' => 30],
    'in_group' => ['value' => 0], 'not_in_group' => ['value' => 0], 'source' => ['value' => 'import'],
    'email_domain' => ['value' => 'one.com'], 'company_contains' => ['value' => '100%_'], 'custom_equals' => ['key' => 'city', 'value' => 'Lagos'],
];
foreach ($conds as $type => $extra) {
    foreach (['all', 'any'] as $match) {
        step("segment '$type' ($match)", function () use ($aid, $gid, $type, $extra, $match) {
            $extra['value'] = in_array($type, ['in_group', 'not_in_group'], true) ? $gid : $extra['value'];
            $seg = ['conditions' => [['type' => $type] + $extra], 'match_type' => $match];
            $n = CampaignService::audienceCount($aid, [$gid], $seg);
            return "$n contact(s)";
        });
    }
}
step('segment with every kind of condition at once', function () use ($aid, $gid, $conds) {
    $list = [];
    foreach ($conds as $type => $extra) {
        $extra['value'] = in_array($type, ['in_group', 'not_in_group'], true) ? $gid : $extra['value'];
        $list[] = ['type' => $type] + $extra;
    }
    CampaignService::audienceCount($aid, [$gid], ['conditions' => $list, 'match_type' => 'all']);
});
step("segment 'custom_equals' really matches JSON text", function () use ($aid, $gid) {
    $n = CampaignService::audienceCount($aid, [$gid], ['conditions' => [['type' => 'custom_equals', 'key' => 'city', 'value' => 'Lagos']], 'match_type' => 'all']);
    if ($n !== 1) { throw new RuntimeException("expected 1 contact with city=Lagos, got $n"); }
});

step('analytics: timeline, best hour, picker, compare', function () use ($aid, $cid) {
    $start = gmdate('Y-m-d H:i:s', time() - 2 * 86400);
    $rows = CampaignAnalytics::timelineRows($cid, $start);
    if (array_sum(array_column($rows, 'opens')) !== 1) { throw new RuntimeException('timeline: ' . json_encode($rows)); }
    $by = CampaignAnalytics::opensByHour($aid, gmdate('Y-m-d H:i:s', time() - 30 * 86400), 3600);
    if (array_sum($by) !== 1) { throw new RuntimeException('opensByHour: ' . json_encode($by)); }
    if (count(CampaignAnalytics::pickList($aid)) !== 1) { throw new RuntimeException('pickList'); }
    $cmp = CampaignAnalytics::compareRows($aid, [$cid]);
    if (count($cmp) !== 1 || (int) $cmp[0]['sent'] !== 2 || (int) $cmp[0]['opened'] !== 1) { throw new RuntimeException('compare: ' . json_encode($cmp)); }
});
step('suppression list add / lookup (also twice)', function () use ($aid) {
    Suppression::add($aid, 'x@y.com', 'complaint');
    Suppression::add($aid, 'x@y.com', 'hard_bounce');
    if (Suppression::lookup($aid, ['x@y.com']) === []) { throw new RuntimeException('lookup found nothing'); }
});
step('suppressed contacts drop out of the audience', function () use ($aid, $gid) {
    Suppression::add($aid, 'a@one.com', 'manual');
    $n = CampaignService::audienceCount($aid, [$gid]);
    if ($n !== 1) { throw new RuntimeException("expected 1, got $n"); }
});

echo "\n";
if ($created && !$keep) {
    $admin->query("DROP DATABASE IF EXISTS `$scratch`");
    echo "Scratch database dropped.\n";
}
echo $fail ? "$fail FAILED, $pass passed. Send me the FAIL lines above.\n" : "All $pass checks passed on {$admin->server_info}.\n";
exit($fail ? 1 : 0);
