<?php
declare(strict_types=1);
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';
use App\Services\LicenseProtocol as P;
use App\Services\PaymentRules;
use App\Services\SchemaSplit;

$fail = 0;
function t(bool $c, string $m): void { global $fail; if (!$c) { $fail++; echo "FAIL: $m\n"; } }

// customer schema
$cs = SchemaSplit::customerSchema((string) file_get_contents(ROOT_PATH . '/database/schema.sql'));
foreach (SchemaSplit::VENDOR_TABLES as $v) {
    t(!preg_match('/CREATE TABLE (IF NOT EXISTS )?`?' . $v . '`?\b/i', $cs), "customer schema has no $v");
}
t(!str_contains($cs, 'license_token_id') && !str_contains($cs, 'super_admin'), 'no vendor columns or roles');
t(!preg_match('/,\s*\)/', $cs), 'no trailing comma before )');
t(str_contains($cs, "ENUM('owner','member')"), 'users.role is owner/member');
foreach (['users', 'campaigns', 'contacts', 'templates', 'schema_migrations'] as $k) {
    t(preg_match('/CREATE TABLE (IF NOT EXISTS )?`?' . $k . '`?\b/i', $cs) === 1, "customer schema keeps $k");
}
// every customer migration is vendor-free and never empty
foreach (glob(ROOT_PATH . '/database/migrations/*.sql') as $f) {
    $m = SchemaSplit::customerMigration((string) file_get_contents($f));
    t(trim($m) !== '', basename($f) . ' not empty');
    foreach (SchemaSplit::VENDOR_TABLES as $v) {
        t(!preg_match('/\b(CREATE|ALTER|INSERT\s+(IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM)\s+(TABLE\s+)?`?' . $v . '`?\b/i', $m), basename($f) . " does not touch $v");
    }
    t(!str_contains($m, 'license_token_id'), basename($f) . ' has no license_token_id');
}

// plan edition rule
t(PaymentRules::editionError(['name' => 'Free', 'allow_selfhost' => 0], 'selfhosted') !== null, 'hosted-only plan refused for self-host');
t(PaymentRules::editionError(['name' => 'Pro', 'allow_selfhost' => 1], 'selfhosted') === null, 'self-host plan accepted');
t(PaymentRules::editionError(['name' => 'Free', 'allow_selfhost' => 0], 'hosted') === null, 'hosted always allowed');

// owner details sanitised
$o = P::parseOwner(['name' => "Ada\nLovelace", 'email' => 'ada@x.com', 'company' => str_repeat('c', 500)]);
t($o['name'] === 'Ada Lovelace', 'owner name cleaned');
t(mb_strlen((string) $o['company']) <= 190, 'owner company capped');
t(P::parseOwner('junk')['name'] === null, 'junk owner ignored');

// new binding blocked on a hosted-only plan; an existing bound install still verifies
$tok = ['edition' => 'selfhosted', 'status' => 'active', 'expires_at' => null, 'max_activations' => 1, 'plan_allow_selfhost' => 0];
$d = P::decide('activate', 'a.com', $tok, [], time());
t($d['status'] === 'plan_hosted_only' && !$d['bind'], 'new bind refused');
$d = P::decide('verify', 'a.com', $tok, [['id' => 1, 'domain' => 'a.com', 'instance_id' => 'i']], time());
t($d['status'] === 'active', 'existing install keeps verifying');

echo $fail ? "$fail failure(s)\n" : "Self-host split OK\n";
exit($fail ? 1 : 0);
