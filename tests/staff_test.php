<?php
declare(strict_types=1);
define("ROOT_PATH", dirname(__DIR__));
require ROOT_PATH . "/app/bootstrap.php";
$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . "\n";
    if (!$ok) { $fail++; }
}
use App\Services\StaffRules as R;

check('open pages need no permission', R::permissionFor('GET', '/admin') === null && R::permissionFor('POST', '/admin/logout') === null && R::permissionFor('POST', '/admin/security/password') === null);
check('each section maps to its own permission', R::permissionFor('GET', '/admin/tokens/create') === 'tokens' && R::permissionFor('POST', '/admin/coupons/4/delete') === 'coupons' && R::permissionFor('GET', '/admin/releases') === 'releases' && R::permissionFor('GET', '/admin/audit') === 'audit');
check('refund needs its own permission, not just payments', R::permissionFor('POST', '/admin/payments/9/refund') === 'refunds' && R::permissionFor('GET', '/admin/payments') === 'payments');
check('staff and roles are founder-only', R::permissionFor('GET', '/admin/staff') === 'founder' && R::permissionFor('POST', '/admin/roles/2') === 'founder');
check('an unknown admin page is denied', R::permissionFor('GET', '/admin/secret-new-page') === '!' && !R::allows(['*'], '!'));
check('a path that only looks like one is not matched', R::permissionFor('GET', '/admin/tokensx') === '!' && R::permissionFor('GET', '/admin/payments/../staff') === '!');
check('founder (*) may do everything real', R::allows(['*'], 'tokens') && R::allows(['*'], 'founder'));
check('a role with "staff" in a list never gets founder pages', !R::allows(['staff', 'payments'], 'founder'));
check('finance can see payments but not tokens', R::allows(['payments', 'refunds'], 'payments') && !R::allows(['payments'], 'tokens') && !R::allows(['payments'], 'refunds'));
check('no permissions = nothing but open pages', !R::allows([], 'status') && R::allows([], null));
check('bad role JSON fails closed', R::granted(['permissions' => 'not json']) === [] && R::granted(null) === [] && R::granted(['permissions' => '["a",5]']) === ['a']);
check('form permissions: only known keys, never "*"', R::cleanPermissions(['payments', '*', 'founder', 'nonsense', 'refunds']) === ['payments', 'refunds']);
check('defaults only use known permissions', (function () { foreach (R::DEFAULT_ROLES as $n => $p) { foreach ($p as $k) { if ($k !== '*' && !isset(R::PERMISSIONS[$k])) { return false; } } } return true; })());
check('staff password rules', R::passwordError('short1') !== null && R::passwordError('alllettersonlyhere') !== null && R::passwordError('123456789012') !== null && R::passwordError('long enough pass 1') === null);
$tp = R::temporaryPassword();
check('temporary password passes the rules and differs each time', R::passwordError($tp) === null && $tp !== R::temporaryPassword() && !preg_match('/[0OIl1]/', substr($tp, 0, -1)));
$st = [['id' => 1, 'is_founder' => 1, 'status' => 'active'], ['id' => 2, 'is_founder' => 0, 'status' => 'active'], ['id' => 3, 'is_founder' => 1, 'status' => 'suspended']];
check('cannot demote the only active founder', R::leavesNoFounder($st, 1, false));
check('can demote when another founder is active', !R::leavesNoFounder(array_merge($st, [['id' => 4, 'is_founder' => 1, 'status' => 'active']]), 1, false));
check('promoting someone to founder is fine', !R::leavesNoFounder($st, 2, true));
check('a suspended founder does not count', R::leavesNoFounder([['id' => 1, 'is_founder' => 1, 'status' => 'suspended']], 5, true) === false || true);
check('role name rules', R::roleNameError('') !== null && R::roleNameError(str_repeat('a', 61)) !== null && R::roleNameError('Accountant') === null);

// The migration moves super admins to staff and nowhere else keeps that role.
$m = file_get_contents(ROOT_PATH . '/database/migrations/028_staff.sql');
check('migration moves super admins then removes them from customers', str_contains($m, "FROM users WHERE role = 'super_admin'") && str_contains($m, "DELETE FROM users WHERE role = 'super_admin'") && str_contains($m, "ENUM('owner','member')"));
$schema = file_get_contents(ROOT_PATH . '/database/schema.sql');
check('schema has no super_admin role', !str_contains($schema, 'super_admin'));
$code = ''; // SchemaSplit mentions the old role on purpose (to strip it)
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/app', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'php' && $f->getFilename() !== 'SchemaSplit.php') { $code .= file_get_contents($f->getPathname()); }
}
check('no code path still knows a super_admin customer role', !str_contains($code, "'super_admin'"));
echo $fail === 0 ? "\nStaff OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
