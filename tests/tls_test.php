<?php
declare(strict_types=1);

// Run: php tests/tls_test.php  (TLS failure explanations, plus a live STARTTLS handshake against a throwaway local server
// whose certificate is self-signed and for the wrong name; skipped when python3/openssl are missing)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\SmtpClient;
use App\Services\SmtpException;
use App\Services\TlsError as T;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

$m = T::explain("stream_socket_enable_crypto(): Peer certificate CN=`server42.hostco.com' did not match expected CN=`mail.greenagric.shop'", 'mail.greenagric.shop', true);
check('name mismatch names both hosts and the fix', str_contains($m, 'server42.hostco.com') && str_contains($m, 'mail.greenagric.shop') && str_contains($m, "Trust this server's certificate"));
check('untrusted certificate explained', str_contains(T::explain('SSL operation failed: certificate verify failed', 'h', true), 'not trusted'));
check('expired certificate explained', str_contains(T::explain('certificate has expired', 'h', true), 'expired'));
check('protocol problem explained', str_contains(T::explain('error:0A000102:SSL routines::unsupported protocol', 'h', true), 'TLS version'));
check('unknown failure still gives next steps', str_contains(T::explain(null, 'h', true), 'other encryption option'));
check('method asks for TLS 1.2/1.3 when available', (T::method() & STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT) !== 0);

$dir = sys_get_temp_dir() . '/tls_' . bin2hex(random_bytes(4));
mkdir($dir);
$py = <<<'PY'
import socket, ssl, sys
cert, key, portfile = sys.argv[1:4]
ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(cert, key)
s = socket.socket(); s.bind(("127.0.0.1", 0)); s.listen(1)
open(portfile, "w").write(str(s.getsockname()[1]))
s.settimeout(20)
for _ in range(2):
    try: c, _ = s.accept()
    except Exception: break
    try:
        f = c.makefile("rwb", buffering=0)
        f.write(b"220 test ESMTP\r\n"); f.readline()
        f.write(b"250-test\r\n250 STARTTLS\r\n"); f.readline()
        f.write(b"220 go ahead\r\n")
        t = ctx.wrap_socket(c, server_side=True)
        t.recv(1024); t.sendall(b"250 ok\r\n")
    except Exception: pass
    c.close()
PY;
file_put_contents("$dir/srv.py", $py);
$ok = shell_exec('command -v python3 && command -v openssl') !== null
    && shell_exec("openssl req -x509 -newkey rsa:2048 -nodes -keyout $dir/k.pem -out $dir/c.pem -days 2 -subj '/CN=wrong.example.net' 2>&1 && echo done") !== null && is_file("$dir/c.pem");
if (!$ok) {
    echo "  skip live handshake (python3/openssl not available)\n";
} else {
    $proc = proc_open(['python3', "$dir/srv.py", "$dir/c.pem", "$dir/k.pem", "$dir/port"], [], $pipes);
    for ($i = 0; $i < 50 && !is_file("$dir/port"); $i++) { usleep(100000); }
    $port = (int) @file_get_contents("$dir/port");
    $msg = '';
    try { $c = new SmtpClient('127.0.0.1', $port, 'tls', '', '', 5, true); $c->connect(); } catch (SmtpException $e) { $msg = $e->getMessage(); }
    check('untrusted certificate is refused with a useful message', str_contains($msg, 'not trusted') && str_contains($msg, "Trust this server's certificate"));
    $msg2 = 'none';
    try { $c = new SmtpClient('127.0.0.1', $port, 'tls', '', '', 5, false); $c->connect(); $msg2 = ''; } catch (SmtpException $e) { $msg2 = $e->getMessage(); }
    check('same server connects when the certificate is trusted', $msg2 === '');
    proc_terminate($proc);
}
echo $fail === 0 ? "\nAll TLS tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
