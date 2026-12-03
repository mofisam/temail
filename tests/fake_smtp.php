<?php
declare(strict_types=1);

// Tiny fake SMTP server for tests. Usage: php tests/fake_smtp.php <port> <outfile> [authuser] [authpass]
// Accepts one connection at a time, supports EHLO/AUTH PLAIN+LOGIN/MAIL/RCPT/DATA/RSET/QUIT.
// RCPT TO:<reject@...> gets a 550 so tests can check permanent failures.
[, $port, $out] = $argv;
$user = $argv[3] ?? 'user';
$pass = $argv[4] ?? 'secret';
$srv = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$srv) {
    fwrite(STDERR, "listen failed: $errstr\n");
    exit(1);
}
file_put_contents($out, '');
while ($c = @stream_socket_accept($srv, 120)) {
    $w = fn(string $s) => fwrite($c, $s . "\r\n");
    $w('220 fake.local ESMTP');
    $authed = false;
    $from = $to = '';
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line, "\r\n");
        $cmd = strtoupper(substr($line, 0, 4));
        if ($cmd === 'EHLO') {
            fwrite($c, "250-fake.local\r\n250-AUTH PLAIN LOGIN\r\n250 8BITMIME\r\n");
        } elseif (str_starts_with(strtoupper($line), 'AUTH PLAIN ')) {
            $parts = explode("\0", (string) base64_decode(substr($line, 11)));
            if (($parts[1] ?? '') === $user && ($parts[2] ?? '') === $pass) { $authed = true; $w('235 ok'); }
            else { $w('535 5.7.8 Authentication credentials invalid'); }
        } elseif (strtoupper($line) === 'AUTH LOGIN') {
            $w('334 VXNlcm5hbWU6');
            $u = base64_decode((string) fgets($c));
            $w('334 UGFzc3dvcmQ6');
            $p = base64_decode((string) fgets($c));
            if (trim($u) === $user && trim($p) === $pass) { $authed = true; $w('235 ok'); }
            else { $w('535 5.7.8 Authentication credentials invalid'); }
        } elseif ($cmd === 'MAIL') {
            if (!$authed) { $w('530 Authentication required'); continue; }
            $from = $line; $w('250 ok');
        } elseif ($cmd === 'RCPT') {
            if (stripos($line, 'reject@') !== false) { $w('550 5.1.1 User unknown'); continue; }
            $to = $line; $w('250 ok');
        } elseif ($cmd === 'DATA') {
            $w('354 go ahead');
            $data = '';
            while (($l = fgets($c)) !== false) {
                if ($l === ".\r\n") { break; }
                $data .= $l;
            }
            file_put_contents($out, json_encode(['from' => $from, 'to' => $to, 'data' => $data]) . "\n", FILE_APPEND);
            $w('250 2.0.0 queued as FAKE123');
        } elseif ($cmd === 'RSET') {
            $w('250 ok');
        } elseif ($cmd === 'QUIT') {
            $w('221 bye'); break;
        } else {
            $w('502 not implemented');
        }
    }
    fclose($c);
}
