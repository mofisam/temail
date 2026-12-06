<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Small, dependency-free SMTP client (RFC 5321). Supports implicit TLS ("ssl", port 465),
 * STARTTLS ("tls", port 587) and plain, with AUTH PLAIN / LOGIN.
 * Throws SmtpException with the server's reply so failures are explainable to the user.
 */
final class SmtpClient
{
    /** @var resource|null */
    private $sock = null;
    private string $lastReply = '';
    private bool $verifyPeer;

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption, // none|tls|ssl
        private string $username,
        private string $password,
        private int $timeout = 15,
        bool $verifyPeer = true
    ) {
        $this->verifyPeer = $verifyPeer;
    }

    public function connect(): void
    {
        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => $this->verifyPeer, 'verify_peer_name' => $this->verifyPeer,
            'peer_name' => $this->host, 'SNI_enabled' => true,
        ]]);
        $scheme = $this->encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $sock = @stream_socket_client($scheme . $this->host . ':' . $this->port, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            $why = $this->encryption === 'ssl' && $errno === 0 ? TlsError::explain($errstr . ' ' . (error_get_last()['message'] ?? ''), $this->host, $this->verifyPeer) : "Could not connect to {$this->host}:{$this->port} ({$errstr})";
            throw new SmtpException($why);
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;

        $this->expect(220);
        $ehloHost = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? gethostname() ?: 'localhost')) ?: 'localhost';
        $caps = $this->ehlo($ehloHost);

        if ($this->encryption === 'tls') {
            if (stripos($caps, 'STARTTLS') === false) {
                throw new SmtpException('The server does not offer STARTTLS. Choose another encryption setting.');
            }
            $this->cmd('STARTTLS', 220);
            error_clear_last();
            if (!@stream_socket_enable_crypto($this->sock, true, TlsError::method())) {
                throw new SmtpException(TlsError::explain(error_get_last()['message'] ?? null, $this->host, $this->verifyPeer));
            }
            $caps = $this->ehlo($ehloHost);
        }

        if ($this->username !== '') {
            $this->authenticate($caps);
        }
    }

    /** Send one prepared message. $rawMessage is the full RFC 5322 text (headers + body). */
    public function send(string $from, string $to, string $rawMessage): string
    {
        $stage = 'mail';
        try {
            $this->cmd('MAIL FROM:<' . $this->clean($from) . '>', 250);
            $stage = 'rcpt';
            $this->cmd('RCPT TO:<' . $this->clean($to) . '>', [250, 251]);
            $stage = 'data';
            $this->cmd('DATA', 354);

            // Normalise line endings, dot-stuff, terminate.
            $data = preg_replace("/\r\n|\r|\n/", "\r\n", $rawMessage);
            $data = preg_replace('/^\./m', '..', $data);
            $this->write($data . "\r\n.\r\n");
            return $this->expect(250);
        } catch (SmtpException $e) {
            $e->stage = $stage; // lets the caller tell "this address is bad" from "our sender is blocked"
            throw $e;
        }
    }

    public function reset(): void
    {
        $this->cmd('RSET', 250);
    }

    public function close(): void
    {
        if ($this->sock) {
            try {
                $this->write("QUIT\r\n");
            } catch (\Throwable) {
            }
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    // ---------------------------------------------------------------------

    private function authenticate(string $caps): void
    {
        $plain = stripos($caps, 'AUTH') !== false && preg_match('/AUTH[ =].*\bPLAIN\b/i', $caps);
        $login = stripos($caps, 'AUTH') !== false && preg_match('/AUTH[ =].*\bLOGIN\b/i', $caps);
        if (!$plain && !$login) {
            throw new SmtpException('The server does not support password login on this connection (try TLS or SSL).');
        }
        try {
            if ($plain) {
                $this->cmd('AUTH PLAIN ' . base64_encode("\0" . $this->username . "\0" . $this->password), 235);
            } else {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->username), 334);
                $this->cmd(base64_encode($this->password), 235);
            }
        } catch (SmtpException $e) {
            throw new SmtpException('Login failed: ' . $e->getMessage(), $e->getCode());
        }
    }

    private function ehlo(string $host): string
    {
        return $this->cmd('EHLO ' . $host, 250);
    }

    private function clean(string $addr): string
    {
        return str_replace(["\r", "\n", '<', '>'], '', $addr);
    }

    private function write(string $data): void
    {
        if (!$this->sock || @fwrite($this->sock, $data) === false) {
            throw new SmtpException('Connection to the mail server was lost.');
        }
    }

    /** @param int|int[] $codes */
    private function cmd(string $line, int|array $codes): string
    {
        if (preg_match('/[\r\n]/', $line)) {
            throw new SmtpException('Invalid characters in SMTP command.');
        }
        $this->write($line . "\r\n");
        return $this->expect($codes);
    }

    /** Reads a (possibly multi-line) reply and checks its code. @param int|int[] $codes */
    private function expect(int|array $codes): string
    {
        $codes = (array) $codes;
        $reply = '';
        while (true) {
            $line = $this->sock ? fgets($this->sock, 1024) : false;
            if ($line === false) {
                $meta = $this->sock ? stream_get_meta_data($this->sock) : [];
                throw new SmtpException(!empty($meta['timed_out']) ? 'The mail server took too long to respond.' : 'Connection to the mail server was lost.');
            }
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $this->lastReply = trim($reply);
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new SmtpException($this->lastReply, $code);
        }
        return $this->lastReply;
    }
}
