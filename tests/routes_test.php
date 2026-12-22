<?php
declare(strict_types=1);

// Run: php tests/routes_test.php
// Loads the real route table and checks that every route maps to an existing controller method
// and middleware class, and that no two routes are identical.
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Router;

$lock = ROOT_PATH . '/config/installed.lock';
$madeLock = false;
if (!is_file($lock)) {
    file_put_contents($lock, 'test');
    $madeLock = true;
    register_shutdown_function(static fn() => @unlink($lock));
}

$router = new Router();
(require ROOT_PATH . '/app/routes.php')($router);
$rp = new ReflectionProperty($router, 'routes');
$rp->setAccessible(true);
$routes = $rp->getValue($router);

$fail = 0;
$seen = [];
foreach ($routes as $r) {
    [$class, $action] = $r['handler'];
    $key = $r['method'] . ' ' . $r['regex'];
    $problems = [];
    if (!class_exists($class)) {
        $problems[] = "controller $class missing";
    } elseif (!method_exists($class, $action)) {
        $problems[] = "$class::$action missing";
    }
    foreach ($r['middleware'] as $mw) {
        if (!class_exists($mw) || !method_exists($mw, 'handle')) {
            $problems[] = "middleware $mw invalid";
        }
    }
    if (isset($seen[$key])) {
        $problems[] = 'duplicate route';
    }
    $seen[$key] = true;
    if ($r['method'] === 'POST' && $r['csrf'] === false && !in_array($r['regex'], ['#^/u/(?P<tid>[^/]+)$#', '#^/f/(?P<key>[^/]+)$#', '#^/f/confirm/(?P<token>[^/]+)$#', '#^/api/v1/contacts$#', '#^/api/license/v1/(?P<action>[^/]+)$#', '#^/api/paystack/webhook$#', '#^/renew/find$#', '#^/api/v1/contacts/(?P<email>[^/]+)/unsubscribe$#'], true)) {
        $problems[] = 'POST route without CSRF (only unsubscribe, the public sign-up form and the key-authenticated API may be exempt)';
    }
    if ($problems) {
        $fail++;
        echo '  FAIL ' . $key . '  [' . implode('; ', $problems) . "]\n";
    }
}
echo '  ' . count($routes) . " routes checked\n";

// Every protected data route must carry the license middleware (the paywall)
$unlicensed = [];
foreach ($routes as $r) {
    $mw = array_map(static fn($m) => basename(str_replace('\\', '/', $m)), $r['middleware']);
    $public = preg_match('#^\#\^/(install|login|contact|contact/thanks|login/2fa|admin/login|admin/login/2fa|forgot-password|reset-password|register|logout|license|license/activate|license/renew|license/upgrade)?\$\##', $r['regex']);
    $isAdmin = in_array('StaffMiddleware', $mw, true);
    $tracking = (bool) preg_match('#^\#\^/(t/(o|c)|u|f|lang|api|buy|pay|download|invite|renew|reset-password)/#', $r['regex']) || in_array($r['regex'], ['#^/buy$#', '#^/renew$#'], true);
    if (!$public && !$tracking && !$isAdmin && !in_array('LicenseMiddleware', $mw, true) && $r['regex'] !== '#^/$#') {
        $unlicensed[] = $r['method'] . ' ' . $r['regex'];
    }
}
if ($unlicensed) {
    $fail++;
    echo "  FAIL routes reachable without a license: " . implode(', ', $unlicensed) . "\n";
} else {
    echo "  ok   every app route sits behind the license check\n";
}

// ---- vendor admin: every page is behind staff sign-in and maps to a permission; none still uses the customer login
$bad = [];
foreach ($routes as $r) {
    if (!preg_match('#^\#\^/admin#', $r['regex'])) { continue; }
    $mw = array_map(static fn($m) => basename(str_replace('\\', '/', $m)), $r['middleware']);
    $login = preg_match('#^\#\^/admin/login(/2fa)?\$#', $r['regex']);
    if (in_array('AuthMiddleware', $mw, true) || in_array('LicenseMiddleware', $mw, true)) { $bad[] = 'customer middleware on ' . $r['regex']; }
    if (!$login && !in_array('StaffMiddleware', $mw, true)) { $bad[] = 'no staff check on ' . $r['regex']; }
    $sample = preg_replace('/\(\?P<\w+>[^)]*\)/', '5', trim($r['regex'], '#^$'));
    $sample = str_replace('\\', '', $sample);
    if (!$login && \App\Services\StaffRules::permissionFor($r['method'], $sample) === '!') { $bad[] = 'no permission mapped for ' . $r['method'] . ' ' . $sample; }
}
if ($bad) { $fail++; echo '  FAIL admin routes: ' . implode('; ', $bad) . "\n"; } else { echo "  ok   every admin route needs staff sign-in and has a permission\n"; }

// ---- the self-hosted edition must not expose any vendor route
\App\Core\Edition::force('selfhosted');
$selfRouter = new Router();
(require ROOT_PATH . '/app/routes.php')($selfRouter);
$selfRoutes = $rp->getValue($selfRouter);
$vendor = [];
$haveCheck = false;
foreach ($selfRoutes as $r) {
    if (preg_match('#/admin|/api/license|/register|/buy|/pay/|/renew|/license/renew|/license/upgrade|/api/paystack#', $r['regex'])) {
        $vendor[] = $r['regex'];
    }
    if (str_contains($r['regex'], '/license/check')) {
        $haveCheck = true;
    }
    if (!class_exists($r['handler'][0]) || !method_exists($r['handler'][0], $r['handler'][1])) {
        $vendor[] = 'missing handler ' . $r['handler'][0] . '::' . $r['handler'][1];
    }
}
if ($vendor || !$haveCheck) {
    $fail++;
    echo "  FAIL self-hosted route table: " . implode(', ', $vendor) . ($haveCheck ? '' : ' (no /license/check)') . "\n";
} else {
    echo "  ok   self-hosted edition has " . count($selfRoutes) . " routes and none of the vendor ones\n";
}
\App\Core\Edition::force(null);

echo $fail === 0 ? "\nAll routes OK\n" : "\n{$fail} problem(s)\n";
exit($fail === 0 ? 0 : 1);
