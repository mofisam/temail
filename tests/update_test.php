<?php
declare(strict_types=1);

// Run: php tests/update_test.php  (migration file handling: pure logic, no database)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\Migrator as M;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) {
        $fail++;
    }
}

check('version looks like x.y.z', (bool) preg_match('/^\d+\.\d+\.\d+$/', M::appVersion()) && M::appVersion() !== '0.0.0');

$files = M::files();
check('migration files found, in order, well named', count($files) >= 7 && $files === array_values(array_unique($files)) && $files[0] === '003_campaign_last_error.sql');
$nums = array_map(fn($f) => (int) substr($f, 0, 3), $files);
check('numbers are unique and ascending', $nums === array_values(array_unique($nums)) && $nums === (function ($a) { sort($a); return $a; })($nums));
check('pending = files not yet applied', M::pending(['001_a.sql', '002_b.sql', '003_c.sql'], ['001_a.sql', '003_c.sql']) === ['002_b.sql'] && M::pending(['001_a.sql'], ['001_a.sql']) === []);
check('already-applied error codes', M::isAlreadyApplied(1060) && M::isAlreadyApplied(1061) && M::isAlreadyApplied(1050) && M::isAlreadyApplied(1826) && !M::isAlreadyApplied(1064) && !M::isAlreadyApplied(1146));

// splitting
$sql = "-- a comment; with a semicolon\nALTER TABLE a ADD COLUMN b INT COMMENT 'x; y -- z';\n/* block; comment */\nCREATE TABLE c (\n  id INT -- trailing; comment\n) ENGINE=InnoDB;  \n\n# hash comment;\nINSERT INTO d VALUES ('it''s; fine', \"q;\", `we;ird`);";
$st = M::splitStatements($sql);
check('splits into 3 statements', count($st) === 3);
check('keeps semicolons inside strings', str_contains($st[0], "'x; y -- z'") && str_contains($st[2], "'it''s; fine'") && str_contains($st[2], '"q;"') && str_contains($st[2], '`we;ird`'));
check('comments are dropped', !str_contains($st[0], 'a comment') && !str_contains(implode('', $st), 'block') && !str_contains(implode('', $st), 'hash comment') && !str_contains($st[1], 'trailing'));
check('last statement without a semicolon is kept', M::splitStatements("SELECT 1;\nSELECT 2") === ['SELECT 1', 'SELECT 2']);
check('empty and comment-only files give nothing', M::splitStatements("-- only a comment\n\n") === [] && M::splitStatements('') === []);
check('backslash escapes inside strings', M::splitStatements("SELECT 'a\\';b'; SELECT 2;") === ["SELECT 'a\\';b'", 'SELECT 2']);

// every real migration must split cleanly, hold only schema changes, and be safe to repeat (tolerated errors)
foreach ($files as $f) {
    $sqls = M::splitStatements((string) file_get_contents(ROOT_PATH . '/database/migrations/' . $f));
    $okShape = $sqls !== [];
    foreach ($sqls as $s) {
        if (!preg_match('/^(ALTER TABLE|CREATE TABLE|CREATE INDEX|DROP INDEX|INSERT IGNORE INTO staff(_roles)?\b|DELETE FROM users WHERE role = \'super_admin\'|UPDATE plans SET allow_selfhost|UPDATE staff_roles SET permissions)/i', $s)) {
            $okShape = false;
        }
    }
    check("migration {$f}: " . count($sqls) . ' statement(s), schema changes only', $okShape);
}

// the installer's schema must already contain what the newest migrations add
$schema = (string) file_get_contents(ROOT_PATH . '/database/schema.sql');
foreach (['key_hint', 'rate_window', 'license_api_hits', 'instance_id', 'fk_att_campaign', 'schema_migrations', 'automation_step_id', 'uid_validity'] as $needle) {
    check("schema.sql contains {$needle}", str_contains($schema, $needle));
}

echo $fail === 0 ? "\nAll update tests OK\n" : "\n{$fail} problem(s)\n";
exit($fail === 0 ? 0 : 1);
