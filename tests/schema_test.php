<?php
declare(strict_types=1);

// Run: php tests/schema_test.php  (schema.sql must be installable: no table twice, every migration's tables present)
$root = dirname(__DIR__);
$fail = 0;
function check(string $name, bool $ok, string $why = ''): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . ($ok || $why === '' ? '' : " ($why)") . "\n";
    if (!$ok) { $fail++; }
}
$schema = (string) file_get_contents($root . '/database/schema.sql');
preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([a-z_]+)`?/i', $schema, $m);
$dups = array_keys(array_filter(array_count_values($m[1]), static fn($n) => $n > 1));
check('no table is created twice in schema.sql', $dups === [], implode(', ', $dups));
$missing = [];
foreach (glob($root . '/database/migrations/*.sql') ?: [] as $f) {
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([a-z_]+)`?/i', (string) file_get_contents($f), $mm);
    foreach ($mm[1] as $t) {
        if (!in_array($t, $m[1], true)) { $missing[] = basename($f) . ':' . $t; }
    }
}
check('every table a migration creates is in schema.sql', $missing === [], implode(', ', $missing));
echo $fail === 0 ? "\nSchema OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
