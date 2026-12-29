<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Session;
use App\Services\Auth;

/** HTML-escape for output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Absolute-path URL inside the app (respects sub-folder installs). */
function url(string $path = ''): string
{
    return Request::base() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    // ?v= changes whenever the file changes, so browsers never keep showing an old stylesheet or script after an update
    $file = ROOT_PATH . '/public/assets/' . $path;
    $v = is_file($file) ? '?v=' . filemtime($file) . filesize($file) : '';
    return url('assets/' . $path) . $v;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Redirect and stop. $path is app-relative ("dashboard") or a full URL. */
function redirect(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/** Queue a one-time message shown on the next page. type: success|danger|warning|info */
function flash(string $type, string $message): void
{
    // Fixed English messages are translated here; messages with details in them (names, counts) stay as written.
    Session::addMessage($type, t($message));
}

/** Value of a previously submitted form field (after a redirect-back). */
function old(string $key, mixed $default = ''): string
{
    $old = Session::flashed('old', []);
    return e($old[$key] ?? $default);
}

/** Current UTC time as MySQL DATETIME. */
function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Format a UTC datetime string in the given timezone for display. */
/**
 * Like DateTime::format(), but month and weekday names (F, M, l, D) come out in the chosen language.
 * Other format letters behave as usual. $lang null = the language in use.
 */
function loc_date(DateTimeInterface $d, string $format, ?string $lang = null): string
{
    if (!preg_match('/(?<!\\\\)[FMlD]/', $format)) {
        return $d->format($format);
    }
    $out = '';
    $n = strlen($format);
    for ($i = 0; $i < $n; $i++) {
        $c = $format[$i];
        if ($c === '\\' && $i + 1 < $n) {
            $out .= $format[++$i];
        } elseif ($c === 'F' || $c === 'l' || $c === 'D') {
            $out .= \App\Services\Lang::tr($d->format($c), [], $lang);
        } elseif ($c === 'M') {
            $key = 'short:' . $d->format('F');
            $tr = \App\Services\Lang::tr($key, [], $lang);
            $out .= $tr === $key ? $d->format('M') : $tr;
        } else {
            $out .= $d->format($c);
        }
    }
    return $out;
}

function human_date(?string $utc, string $tz = 'Africa/Lagos', string $format = 'd M Y, H:i'): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return loc_date($dt->setTimezone(new DateTimeZone($tz)), $format);
    } catch (Throwable) {
        return e($utc);
    }
}

function auth_user(): ?array
{
    return Auth::user();
}

function user_tz(): string
{
    $u = Auth::user();
    return $u['timezone'] ?? 'Africa/Lagos';
}

/** True when the current path starts with $prefix (for nav highlighting). */
function is_route(string $prefix): bool
{
    $path = Request::path();
    $prefix = '/' . trim($prefix, '/');
    return $path === $prefix || str_starts_with($path, $prefix . '/');
}

/** Bootstrap badge for a status string. */
function status_badge(string $status): string
{
    $map = [
        'unused' => 'secondary', 'active' => 'success', 'suspended' => 'warning',
        'revoked' => 'danger', 'expired' => 'dark', 'paid' => 'primary',
        'granted' => 'info', 'trial' => 'secondary', 'pending' => 'warning',
        'draft' => 'secondary', 'scheduled' => 'info', 'sending' => 'primary', 'paused' => 'warning',
        'completed' => 'success', 'cancelled' => 'dark', 'failed' => 'danger',
        'sent' => 'info', 'delivered' => 'success', 'bounced_hard' => 'danger', 'bounced_soft' => 'warning',
        'skipped' => 'secondary', 'complained' => 'danger', 'refunded' => 'secondary',
    ];
    $cls = $map[$status] ?? 'secondary';
    return '<span class="badge text-bg-' . $cls . '">' . e(t(ucfirst(str_replace('_', ' ', $status)))) . '</span>';
}

/** The company behind the product. */
function company_name(): string
{
    return 'TechEmpery';
}

function app_name(): string
{
    $n = (string) \App\Models\Setting::get('app_name', 'TEmailBox');
    return $n === 'Temail' || $n === 'MailForge' ? 'TEmailBox' : $n; // older installs stored the old product name
}

/** Unread inbox count for the menu badge. Cached per request; never breaks a page. */
function inbox_unread(): int
{
    static $n = null;
    if ($n === null) {
        try {
            $n = (int) \App\Core\Database::conn()->value("SELECT COUNT(*) FROM inbox_messages WHERE user_id = ? AND is_read = 0 AND folder = 'inbox'" . \App\Services\Senders::mailboxSql(), [\App\Services\Account::id()]);
        } catch (\Throwable) {
            $n = 0;
        }
    }
    return $n;
}

/** Absolute site address without trailing slash: the saved base_url, else derived from this request. */
function site_base(): string
{
    $saved = rtrim((string) \App\Models\Setting::get('base_url', ''), '/');
    if ($saved !== '') {
        return $saved;
    }
    return (\App\Core\Request::isHttps() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . \App\Core\Request::base();
}

/** Translate an English interface text into the visitor's language (falls back to the English text). */
function t(string $text, array $vars = []): string
{
    return \App\Services\Lang::tr($text, $vars);
}

function lang_code(): string
{
    return \App\Services\Lang::current();
}

function lang_dir(): string
{
    return \App\Services\Lang::dir();
}

/** Like t(), but the translated text is HTML-escaped and the :placeholders are filled with ready-made HTML (links, <strong>...). */
function th(string $text, array $html = []): string
{
    $out = e(\App\Services\Lang::tr($text));
    foreach ($html as $k => $v) {
        $out = str_replace(':' . $k, (string) $v, $out);
    }
    return $out;
}
