<?php
declare(strict_types=1);

namespace App\Services;

/** $code is the SMTP reply code (4xx = temporary, 5xx = permanent) or 0 for connection-level problems. */
final class SmtpException extends \RuntimeException
{
    /** Which step of send() failed: mail | rcpt | data. Null for connect/login problems. */
    public ?string $stage = null;

    public function isPermanent(): bool
    {
        return $this->getCode() >= 500 && $this->getCode() < 600;
    }
}
