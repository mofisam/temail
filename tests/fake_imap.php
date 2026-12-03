<?php
declare(strict_types=1);

// Tiny fake IMAP server for tests. Usage: php tests/fake_imap.php <port> <user> <pass>
[, $port, $user, $pass] = $argv;
$store = isset($argv[4]) && is_file($argv[4]) ? (json_decode((string) file_get_contents($argv[4]), true) ?: []) : null; // uid => raw message
$srv = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$srv) { fwrite(STDERR, "listen failed: $errstr\n"); exit(1); }
while ($c = @stream_socket_accept($srv, 120)) {
    fwrite($c, "* OK fake IMAP ready\r\n");
    $ok = false;
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line, "\r\n");
        [$tag, $cmd] = array_pad(explode(' ', $line, 2), 2, '');
        $verb = strtoupper(strtok($cmd, ' '));
        if ($verb === 'LOGIN') {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $cmd, $m);
            $u = stripslashes($m[1][0] ?? ''); $p = stripslashes($m[1][1] ?? '');
            if ($u === $user && $p === $pass) { $ok = true; fwrite($c, "$tag OK LOGIN completed\r\n"); }
            else { fwrite($c, "$tag NO [AUTHENTICATIONFAILED] Invalid credentials\r\n"); }
        } elseif ($verb === 'SELECT') {
            if (!$ok) { fwrite($c, "$tag NO not authenticated\r\n"); continue; }
            $n = $store === null ? 42 : count($store);
            fwrite($c, "* $n EXISTS\r\n* 0 RECENT\r\n* OK [UIDVALIDITY 777] UIDs valid\r\n$tag OK [READ-WRITE] SELECT completed\r\n");
        } elseif ($verb === 'UID' && $ok && $store !== null && preg_match('/^UID SEARCH UID (\d+):\*/i', $cmd, $mm)) {
            $uids = array_keys($store);
            $hit = array_values(array_filter($uids, static fn($u) => (int) $u >= (int) $mm[1]));
            if (!$hit && $uids) { $hit = [max($uids)]; } // real servers return the newest message for n:*
            fwrite($c, '* SEARCH ' . implode(' ', $hit) . "\r\n$tag OK SEARCH completed\r\n");
        } elseif ($verb === 'UID' && $ok && $store !== null && preg_match('/^UID FETCH (\d+) /i', $cmd, $mm)) {
            $raw = $store[$mm[1]] ?? null;
            if ($raw === null) { fwrite($c, "$tag OK FETCH completed\r\n"); continue; }
            fwrite($c, '* 1 FETCH (UID ' . $mm[1] . ' BODY[]<0> {' . strlen($raw) . "}\r\n" . $raw . ")\r\n$tag OK FETCH completed\r\n");
        } elseif ($verb === 'LOGOUT') {
            fwrite($c, "* BYE\r\n$tag OK LOGOUT completed\r\n"); break;
        } else {
            fwrite($c, "$tag BAD unknown command\r\n");
        }
    }
    fclose($c);
}
