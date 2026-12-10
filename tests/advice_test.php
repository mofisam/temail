<?php
declare(strict_types=1);

// Run: php tests/advice_test.php  (help text for failed mail-server tests, and the probe that looks at who really answers;
// the probe runs against throwaway local servers and is skipped when python3/openssl are missing)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Services\ConnectionAdvice as A;
use App\Services\ServerProbe;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

check('providers recognised', A::provider('smtp.gmail.com') === 'google' && A::provider('IMAP.GMAIL.COM') === 'google' && A::provider('smtp.office365.com') === 'microsoft'
    && A::provider('smtp.mail.yahoo.com') === 'yahoo' && A::provider('mail.example.com') === null && A::provider('notgmail.com') === null);
check('wildcard certificates cover one label only', A::certMatches('smtp.gmail.com', ['smtp.gmail.com']) && A::certMatches('mail.example.com', ['*.example.com'])
    && !A::certMatches('a.b.example.com', ['*.example.com']) && !A::certMatches('example.com', ['*.example.com']) && !A::certMatches('smtp.gmail.com', ['server42.hostco.com']));

// The exact Gmail messages people hit
$app = A::forError('Login failed: [ALERT] Application-specific password required: https://support.google.com/accounts/answer/185833 (Failure)', 'imap.gmail.com', 'imap');
$t = implode("\n", $app);
check('"Application-specific password required" explains app passwords step by step', str_contains($t, 'app password') && str_contains($t, 'myaccount.google.com/apppasswords') && str_contains($t, '2-Step Verification') && str_contains($t, 'imap.gmail.com'));
$smtp = implode("\n", A::forError('Login failed: 535-5.7.8 Username and Password not accepted', 'smtp.gmail.com', 'smtp'));
check('Gmail 535 gets the same steps, with the sending settings', str_contains($smtp, 'myaccount.google.com/apppasswords') && str_contains($smtp, 'smtp.gmail.com') && str_contains($smtp, '587'));
check('a login failure on another host gets general advice only', ($g = implode(' ', A::forError('Login failed: 535 Incorrect authentication data', 'mail.example.com', 'smtp'))) !== '' && !str_contains($g, 'Gmail'));
check('a TLS error gets no login advice', A::forError('Could not start a secure (TLS) session with the server.', 'smtp.gmail.com', 'smtp') === []);
check('Yahoo and Microsoft get their own wording', str_contains(implode(' ', A::forError('Login failed: 535 authentication failed', 'smtp.mail.yahoo.com', 'smtp')), 'Yahoo')
    && str_contains(implode(' ', A::forError('Login failed: 535 5.7.139 Authentication unsuccessful, basic authentication is disabled', 'smtp.office365.com', 'smtp')), 'Authenticated SMTP'));

// What the probe finds
$wrong = ['reached' => true, 'ip' => '10.1.2.3', 'banner' => '220-server42.hostco.com ESMTP Exim 4.96', 'cert' => ['names' => ['server42.hostco.com'], 'issuer' => "Let's Encrypt", 'valid_to' => null], 'error' => null];
$txt = A::forFailure('Login failed: 535 Incorrect authentication data', 'smtp.gmail.com', 465, 'smtp', $wrong);
check('Gmail host answered by another server: says it is not Google and names the real one', str_contains($txt, 'That is not Google') && str_contains($txt, 'server42.hostco.com') && str_contains($txt, "Let's Encrypt") && str_contains($txt, 'Exim')
    && str_contains($txt, 'port 587') && str_contains($txt, 'Do not tick'));
check('...and does not send the person to app passwords for a server that is not Google', !str_contains($txt, 'myaccount.google.com'));
$real = ['reached' => true, 'ip' => '142.250.1.1', 'banner' => '220 smtp.gmail.com ESMTP x1 - gsmtp', 'cert' => ['names' => ['smtp.gmail.com'], 'issuer' => 'Google Trust Services', 'valid_to' => null], 'error' => null];
$txt2 = A::forFailure('Login failed: 535-5.7.8 Username and Password not accepted', 'smtp.gmail.com', 587, 'smtp', $real);
check('real Google: says the connection is fine and shows the app-password steps', str_contains($txt2, 'really Google') && str_contains($txt2, 'myaccount.google.com/apppasswords'));
$other = ['reached' => true, 'ip' => '1.2.3.4', 'banner' => '220 mail.hostco.com ESMTP', 'cert' => ['names' => ['mail.hostco.com'], 'issuer' => 'Sectigo', 'valid_to' => null], 'error' => null];
check('non-Google host with a name mismatch suggests the right host name', str_contains(A::forFailure('x', 'mail.greenagric.shop', 587, 'smtp', $other), 'mail.hostco.com'));
check('unreachable server or no probe: no invented advice', A::forFailure('Could not connect', 'mail.example.com', 587, 'smtp', ['reached' => false, 'ip' => null, 'banner' => null, 'cert' => null, 'error' => 'refused']) === '' && A::forFailure('Could not connect', 'mail.example.com', 587, 'smtp', null) === '');

// ---- live probe against local servers
$dir = sys_get_temp_dir() . '/adv_' . bin2hex(random_bytes(4));
mkdir($dir);
$py = <<<'PY'
import socket, ssl, sys
mode, cert, key, portfile = sys.argv[1:5]
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(cert, key)
s = socket.socket(); s.bind(("127.0.0.1", 0)); s.listen(2)
open(portfile, "w").write(str(s.getsockname()[1]))
s.settimeout(20)
try:
    c, _ = s.accept()
    if mode == "ssl":
        t = ctx.wrap_socket(c, server_side=True)
        t.sendall(b"220 mail.hostco.com ESMTP Exim 4.96\r\n"); t.recv(100)
    else:
        f = c.makefile("rwb", buffering=0)
        f.write(b"220 mail.hostco.com ESMTP Exim 4.96\r\n"); f.readline()
        f.write(b"250-mail.hostco.com\r\n250 STARTTLS\r\n"); f.readline()
        f.write(b"220 go ahead\r\n")
        t = ctx.wrap_socket(c, server_side=True); t.recv(100)
except Exception:
    pass
PY;
file_put_contents("$dir/srv.py", $py);
$have = shell_exec('command -v python3') !== null
    && shell_exec("openssl req -x509 -newkey rsa:2048 -nodes -keyout $dir/k.pem -out $dir/c.pem -days 2 -subj '/CN=server42.hostco.com' -addext 'subjectAltName=DNS:server42.hostco.com' 2>&1 && echo done") !== null && is_file("$dir/c.pem");
if (!$have) {
    echo "  skip live probe (python3/openssl not available)\n";
} else {
    Config::set('allow_private_hosts', true);
    foreach (['ssl', 'tls'] as $mode) {
        @unlink("$dir/port");
        $proc = proc_open(['python3', "$dir/srv.py", $mode, "$dir/c.pem", "$dir/k.pem", "$dir/port"], [], $pipes);
        for ($i = 0; $i < 50 && !is_file("$dir/port"); $i++) { usleep(100000); }
        $port = (int) @file_get_contents("$dir/port");
        $p = ServerProbe::inspect('127.0.0.1', $port, $mode, 'smtp', 5);
        check("probe ($mode): reached, greeting and certificate read without trusting it",
            $p['reached'] && str_contains((string) $p['banner'], 'Exim') && $p['cert'] !== null && $p['cert']['names'] === ['server42.hostco.com'] && str_contains($p['cert']['issuer'], 'self-signed'));
        $advice = A::forFailure('Login failed: 535 Incorrect authentication data', '127.0.0.1', $port, 'smtp', $p);
        check("probe ($mode): advice names the server that answered", str_contains($advice, 'server42.hostco.com') && str_contains($advice, 'self-signed'));
        proc_terminate($proc);
    }
    $closed = ServerProbe::inspect('127.0.0.1', 1, 'tls', 'smtp', 2);
    check('probe of a closed port: not reached, no advice', !$closed['reached'] && A::forFailure('Could not connect', '127.0.0.1', 1, 'smtp', $closed) === '');
    Config::set('allow_private_hosts', false);
    check('probe refuses private addresses like the rest of the app', !ServerProbe::inspect('127.0.0.1', 25, 'none')['reached']);
}
echo $fail === 0 ? "\nAll advice tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
