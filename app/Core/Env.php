<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Secrets live in a `.env` file in the project folder (one level ABOVE public/, so the web server never serves it),
 * not in code. Real server environment variables (set in cPanel, Docker, systemd...) win over the file.
 */
final class Env
{
    /** .env name => config key. Anything set here overrides config/config.php. */
    public const MAP = [
        'APP_DEBUG'          => 'debug',
        'APP_KEY'            => 'app_key',
        'DB_HOST'            => 'db.host',
        'DB_PORT'            => 'db.port',
        'DB_NAME'            => 'db.name',
        'DB_USER'            => 'db.user',
        'DB_PASS'            => 'db.pass',
        'LICENSE_DOMAIN'     => 'license.domain',
        'LICENSE_PRIVATE_KEY' => 'license.private_key',
        'LICENSE_PUBLIC_KEY' => 'license.public_key',
        'LICENSE_SERVER'     => 'license.server',
        'PAYSTACK_SECRET_KEY' => 'paystack.secret_key',
        'PAYSTACK_CURRENCY'  => 'paystack.currency',
        'APP_URL'            => 'app_url',
        'MAIL_HOST'          => 'mail.host',
        'MAIL_PORT'          => 'mail.port',
        'MAIL_ENCRYPTION'    => 'mail.encryption',
        'MAIL_USER'          => 'mail.user',
        'MAIL_PASS'          => 'mail.pass',
        'MAIL_FROM'          => 'mail.from',
        'MAIL_FROM_NAME'     => 'mail.from_name',
        'CONTACT_TO'         => 'mail.contact_to',
    ];

    /** Parse .env text: KEY=value, # comments, optional `export `, 'single' or "double" quotes ("\n" works in double quotes). No variable expansion. @return array<string,string> */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }
            $v = $m[2];
            if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
                $q = $v[0];
                $end = strrpos($v, $q);
                $inner = $end > 0 ? substr($v, 1, $end - 1) : substr($v, 1);
                $v = $q === '"' ? strtr($inner, ['\\n' => "\n", '\\"' => '"', '\\\\' => '\\']) : $inner;
            } else {
                $v = trim((string) preg_replace('/\s+#.*$/', '', $v)); // trailing comment on an unquoted value
            }
            $out[$m[1]] = $v;
        }
        return $out;
    }

    /** Turn env values into config overrides. @param array<string,string> $env @return array<string,mixed> dotted key => value */
    public static function overrides(array $env): array
    {
        $o = [];
        foreach (self::MAP as $name => $key) {
            if (!array_key_exists($name, $env) || $env[$name] === '') {
                continue;
            }
            $v = $env[$name];
            if ($key === 'debug') {
                $v = in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
            } elseif ($key === 'db.port' || $key === 'mail.port') {
                $v = (int) $v;
            }
            $o[$key] = $v;
        }
        return $o;
    }

    /** The file's values, then real environment variables on top. @return array<string,string> */
    public static function read(?string $file): array
    {
        $vals = [];
        if ($file !== null && is_file($file) && is_readable($file)) {
            $vals = self::parse((string) file_get_contents($file));
        }
        foreach (array_keys(self::MAP) as $name) {
            $real = getenv($name);
            if ($real !== false && $real !== '') {
                $vals[$name] = $real;
            }
        }
        return $vals;
    }

    /** Write a .env file (mode 0640). @param array<string,string> $vals */
    public static function write(string $file, array $vals, string $header = ''): bool
    {
        $lines = [$header !== '' ? '# ' . str_replace("\n", "\n# ", $header) : '# TEmailBox secrets. Never commit or share this file.', ''];
        foreach ($vals as $k => $v) {
            $lines[] = $k . '="' . strtr((string) $v, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n']) . '"';
        }
        if (@file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX) === false) {
            return false;
        }
        @chmod($file, 0640);
        return true;
    }

    /** Add or replace single keys in an existing .env, keeping everything else. */
    public static function set(string $file, array $changes): bool
    {
        $cur = is_file($file) ? self::parse((string) file_get_contents($file)) : [];
        return self::write($file, array_merge($cur, $changes));
    }
}
