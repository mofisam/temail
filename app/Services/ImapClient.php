<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Minimal native IMAP client (no ext-imap needed; that extension left PHP core in 8.4).
 * Connect, login, select, list new UIDs and fetch raw messages (read-only: BODY.PEEK never sets the \\Seen flag).
 */
final class ImapClient
{
    /** @var resource|null */
    private $sock = null;
    private int $tag = 0;
    private int $uidValidity = 0;
    /** @var string[] literal payloads of the last command, in order */
    private array $literals = [];

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption, // none|tls|ssl
        private int $timeout = 15,
        private bool $verifyPeer = true
    ) {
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
            throw new \RuntimeException("Could not connect to {$this->host}:{$this->port} ({$errstr})");
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;

        $greet = $this->readLine();
        if (!preg_match('/^\* (OK|PREAUTH)/i', $greet)) {
            throw new \RuntimeException('Unexpected greeting from the server: ' . $greet);
        }
        if ($this->encryption === 'tls') {
            $this->command('STARTTLS');
            error_clear_last();
            if (!@stream_socket_enable_crypto($this->sock, true, TlsError::method())) {
                throw new \RuntimeException(TlsError::explain(error_get_last()['message'] ?? null, $this->host, $this->verifyPeer));
            }
        }
    }

    public function login(string $user, string $pass): void
    {
        try {
            $this->command('LOGIN ' . $this->quote($user) . ' ' . $this->quote($pass));
        } catch (\RuntimeException $e) {
            throw new \RuntimeException('Login failed: ' . $e->getMessage());
        }
    }

    /** @return int number of messages in the mailbox */
    public function select(string $mailbox = 'INBOX'): int
    {
        $this->uidValidity = 0;
        $lines = $this->command('SELECT ' . $this->quote($mailbox));
        $count = 0;
        foreach ($lines as $l) {
            if (preg_match('/^\* (\d+) EXISTS/i', $l, $m)) {
                $count = (int) $m[1];
            }
            if (preg_match('/UIDVALIDITY (\d+)/i', $l, $m)) {
                $this->uidValidity = (int) $m[1];
            }
        }
        return $count;
    }

    /** UIDVALIDITY of the selected mailbox. When it changes, stored UIDs no longer mean anything. */
    public function uidValidity(): int
    {
        return $this->uidValidity;
    }

    /** @return int[] ascending UIDs greater than $lastUid in the selected mailbox */
    public function uidsAfter(int $lastUid): array
    {
        $lines = $this->command('UID SEARCH UID ' . ($lastUid + 1) . ':*');
        $uids = [];
        foreach ($lines as $l) {
            if (preg_match('/^\* SEARCH ?(.*)$/i', $l, $m)) {
                foreach (preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) as $n) {
                    // "n:*" always returns the newest message even when it is older than n, so filter.
                    if (ctype_digit($n) && (int) $n > $lastUid) {
                        $uids[] = (int) $n;
                    }
                }
            }
        }
        sort($uids);
        return $uids;
    }

    /** Raw message source (headers + body), capped at $maxBytes. Does not mark the message as read. */
    public function fetch(int $uid, int $maxBytes = 2000000): ?string
    {
        $this->command('UID FETCH ' . $uid . ' (BODY.PEEK[]<0.' . max(1000, $maxBytes) . '>)');
        return $this->literals[0] ?? null;
    }

    public function close(): void
    {
        if ($this->sock) {
            try {
                $this->command('LOGOUT');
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

    private function quote(string $s): string
    {
        if (preg_match('/[\r\n\0]/', $s)) {
            throw new \RuntimeException('Invalid characters in IMAP command.');
        }
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
    }

    private function readBytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = $this->sock ? fread($this->sock, min(65536, $n - strlen($buf))) : false;
            if ($chunk === false || $chunk === '') {
                $meta = $this->sock ? stream_get_meta_data($this->sock) : [];
                throw new \RuntimeException(!empty($meta['timed_out']) ? 'The mail server took too long to respond.' : 'Connection to the mail server was lost.');
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    private function readLine(): string
    {
        $line = $this->sock ? fgets($this->sock, 8192) : false;
        if ($line === false) {
            $meta = $this->sock ? stream_get_meta_data($this->sock) : [];
            throw new \RuntimeException(!empty($meta['timed_out']) ? 'The mail server took too long to respond.' : 'Connection to the mail server was lost.');
        }
        return rtrim($line, "\r\n");
    }

    /** Runs a tagged command and returns the untagged lines. Throws when the server answers NO/BAD. */
    private function command(string $cmd): array
    {
        $tag = 'A' . str_pad((string) ++$this->tag, 4, '0', STR_PAD_LEFT);
        if (!$this->sock || @fwrite($this->sock, $tag . ' ' . $cmd . "\r\n") === false) {
            throw new \RuntimeException('Connection to the mail server was lost.');
        }
        $untagged = [];
        $this->literals = [];
        while (true) {
            $line = $this->readLine();
            if ($line !== '' && $line[0] === '*' && preg_match('/\{(\d+)\}$/', $line, $lit)) {
                $this->literals[] = $this->readBytes((int) $lit[1]);
            }
            if (str_starts_with($line, $tag . ' ')) {
                $status = strtoupper(substr($line, strlen($tag) + 1, 2));
                if ($status !== 'OK') {
                    throw new \RuntimeException(trim(preg_replace('/^' . $tag . ' (NO|BAD)\s*/i', '', $line)) ?: 'Server refused the command.');
                }
                return $untagged;
            }
            $untagged[] = $line;
        }
    }
}
