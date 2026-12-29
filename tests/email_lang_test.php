<?php
declare(strict_types=1);

// Emails the app sends are written in the recipient's language, and in English when none is given.
// Run: php tests/email_lang_test.php
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\LicenseNotices;
use App\Services\ResetRules;
use App\Services\SignupService;

$fail = 0;
function check(string $name, bool $cond): void
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$cond) { $fail++; }
}

$en = ResetRules::mail('Ada', 'https://x.co/r/1', 'TEmailBox', 'en');
check('reset mail in English', $en['subject'] === 'Reset your TEmailBox password' && str_starts_with($en['text'], "Hi Ada,\n\nSomeone asked to reset the password for your TEmailBox account. To choose a new one, open this link within " . ResetRules::TTL_MINUTES . " minutes:"));
$de = ResetRules::mail('Ada <b>', 'https://x.co/r/1', 'TEmailBox', 'de');
check('reset mail in German', $de['subject'] === 'Setzen Sie Ihr TEmailBox-Passwort zurück' && str_contains($de['text'], 'Hallo Ada <b>,') && str_contains($de['html'], 'Hallo Ada &lt;b&gt;,') && str_contains($de['html'], 'href="https://x.co/r/1"'));
$ar = ResetRules::mail('Ada', 'https://x.co/r/1', 'TEmailBox', 'ar');
check('reset mail in Arabic', str_contains($ar['subject'], 'TEmailBox') && str_contains($ar['text'], 'مرحبًا Ada'));
check('no leftover placeholders in any language', (function () {
    foreach (array_keys(\App\Services\Lang::LANGS) as $c) {
        foreach ([ResetRules::mail('N', 'https://x.co/1', 'TEmailBox', $c), LicenseNotices::reminder('d3', 'N', '2027-01-05 10:00:00', 'https://x.co/r', 'TEmailBox', true, $c), LicenseNotices::receipt('N', 'Pro', '$10.00', 'REF1', 'https://x.co/p', 'new', 'TEmailBox', $c)] as $m) {
            if (preg_match('/:(app|min|name|date|url|plan|amount|what|ref)\b/', $m['subject'] . $m['text'] . $m['html'])) { return false; }
        }
    }
    return true;
})());

$r = LicenseNotices::reminder('expired', 'Ada', '2027-01-05 10:00:00', 'https://x.co/r', 'TEmailBox', false, 'fr');
check('reminder in French', $r['subject'] === 'Votre licence TEmailBox a expiré' && str_contains($r['text'], '5 janv. 2027') && str_contains($r['html'], 'Renouveler votre licence'));
$r = LicenseNotices::reminder('d14', 'Ada', '2027-01-05 10:00:00', 'https://x.co/r', 'TEmailBox', false);
check('reminder defaults to English', $r['subject'] === 'Your TEmailBox license expires on 5 Jan 2027');

$p = LicenseNotices::receipt('Ada', 'Pro', '$10.00', 'REF1', 'https://x.co/p', 'renewal', 'TEmailBox', 'es');
check('receipt in Spanish', $p['subject'] === 'Recibo de la renovación de tu licencia de TEmailBox (Pro)' && str_contains($p['text'], 'Recibimos $10.00') && str_contains($p['text'], 'Referencia: REF1'));
$p = LicenseNotices::receipt('Ada', 'Pro', '$10.00', 'REF1', 'https://x.co/p', 'new', 'TEmailBox', 'ja');
check('receipt in Japanese keeps link', str_contains($p['html'], 'href="https://x.co/p"') && str_contains($p['text'], 'ライセンストークン'));

\App\Services\Lang::set('pt');
[, $raw] = SignupService::confirmationMessage(['from_email' => 'me@x.co', 'from_name' => 'Me'], ['name' => 'N'], 'sam@x.co', 'Sam', 'https://x.co/f/1');
$m = \App\Services\MailParser::parse($raw);
check('subscription confirmation in Portuguese', $m['subject'] === 'Confirme sua inscrição' && str_contains($m['html'], 'Confirmar minha inscrição') && str_contains($m['text'], 'Olá, Sam,'));
\App\Services\Lang::set('en');

$d = new DateTimeImmutable('2027-03-02 10:00:00');
check('dates in English are unchanged', loc_date($d, 'D j M Y, F l') === 'Tue 2 Mar 2027, March Tuesday' && loc_date($d, 'Y-m-d H:i') === '2027-03-02 10:00' && loc_date($d, 'j \\o\\f M') === '2 of Mar');
check('month and weekday names follow the language', loc_date($d, 'l j F Y', 'de') === 'Dienstag 2 März 2027' && loc_date($d, 'D j M', 'es') === 'Mar 2 mar' && loc_date($d, 'j M Y', 'ru') === '2 март 2027' && loc_date($d, 'F', 'ja') === '3月');
\App\Services\Lang::set('fr');
check('human_date and the calendar day label use the language', human_date('2027-03-02 10:00:00', 'UTC', 'j M Y') === '2 mars 2027' && \App\Services\CalendarRules::dayLabel('2027-03-05', '2027-03-02') === 'Ven 5 mars' && \App\Services\CalendarRules::dayLabel('2027-03-03', '2027-03-02') === 'Demain');
\App\Services\Lang::set('en');

echo $fail ? "\n$fail FAILED\n" : "\nAll email language checks passed\n";
exit($fail ? 1 : 0);
