<?php
declare(strict_types=1);
// Run: php tests/lang_test.php  (language choice, catalogs, and that every t('...') in a view has a translation)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';
use App\Services\Lang;

$fail = 0;
function ck(bool $c, string $m): void { global $fail; if (!$c) { $fail++; echo "FAIL: $m\n"; } }

// choosing
ck(Lang::parseAccept('es-MX,es;q=0.9,en;q=0.5') === ['es', 'en'], 'accept order');
ck(Lang::parseAccept('xx,fr;q=0.4,de;q=0.8') === ['de', 'fr'], 'accept q order, unknown dropped');
ck(Lang::parseAccept('zh-CN') === ['zh'] && Lang::parseAccept('') === [] && Lang::parseAccept('*') === [], 'accept edge cases');
ck(Lang::parseAccept('fr;q=0') === [], 'q=0 means no');
ck(Lang::choose('ja', 'es', 'fr', 'en') === 'ja', 'cookie wins');
ck(Lang::choose('xx', 'es', 'fr', 'en') === 'es', 'bad cookie ignored, saved language next');
ck(Lang::choose(null, null, 'pt-BR,pt;q=0.9', 'en') === 'pt', 'browser language');
ck(Lang::choose(null, null, 'nl', 'de') === 'de', 'default when browser unsupported');
ck(Lang::choose(null, null, '', 'zz') === 'en', 'bad default falls back to English');
ck(Lang::dir('ar') === 'rtl' && Lang::dir('en') === 'ltr' && Lang::dir('ja') === 'ltr', 'text direction');

// redirect safety
ck(Lang::safeBack('https://a.com/buy?x=1', 'a.com') === '/buy?x=1', 'same-site referer kept');
ck(Lang::safeBack('https://evil.com/x', 'a.com') === '', 'other site refused');
ck(Lang::safeBack('//evil.com/x', 'a.com') === '', 'protocol-relative refused');
ck(Lang::safeBack('https://a.com//evil.com', 'a.com') === '', 'double slash refused');
ck(Lang::safeBack(null, 'a.com') === '', 'no referer');

// translating
Lang::reset();
ck(Lang::tr('Sign in', [], 'es') === 'Iniciar sesión', 'translates');
ck(Lang::tr('Sign in', [], 'en') === 'Sign in', 'English is the text itself');
ck(Lang::tr('Never translated text', [], 'fr') === 'Never translated text', 'missing key falls back');
ck(str_contains(Lang::tr(':email will not receive further emails from this sender.', ['email' => 'a@b.c'], 'de'), 'a@b.c'), 'placeholders filled');

// catalogs
$files = glob(ROOT_PATH . '/app/lang/*.php');
$ref = null;
foreach (array_keys(Lang::LANGS) as $code) {
    if ($code === 'en') { continue; }
    $f = ROOT_PATH . "/app/lang/$code.php";
    ck(is_file($f), "catalog $code exists");
    $c = is_file($f) ? (array) require $f : [];
    $ref ??= array_keys($c);
    ck(array_keys($c) === $ref, "$code has exactly the same keys as the first catalog");
    foreach ($c as $k => $v) {
        ck(trim((string) $v) !== '', "$code: '$k' is empty");
        preg_match_all('/:[a-z]+/', (string) $k, $m1);
        preg_match_all('/:[a-z]+/', (string) $v, $m2);
        sort($m1[0]); sort($m2[0]);
        ck($m1[0] === $m2[0], "$code: placeholders differ in '" . mb_substr((string) $k, 0, 40) . "'");
    }
}
ck(count($files) === count(Lang::LANGS) - 1, 'no stray catalog files');

// every literal t('...') in the views and controllers has a translation
$missing = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/app', FilesystemIterator::SKIP_DOTS));
$known = array_flip($ref ?? []);
foreach ($it as $f) {
    if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), '/app/lang/') || str_ends_with($f->getPathname(), 'Services/Lang.php')) { continue; }
    $src = (string) file_get_contents($f->getPathname());
    if (preg_match_all("/\\bflash\\('[a-z]+', '((?:[^'\\\\\\$]|\\\\.)*)'\\)/", $src, $fm)) {
        foreach ($fm[1] as $raw) {
            $key = str_replace(["\\'", '\\\\'], ["'", '\\'], $raw);
            if (!isset($known[$key])) { $missing[$key] = basename($f->getPathname()); }
        }
    }
    if (preg_match_all("/(?:\\bth?|Lang::tr)\\('((?:[^'\\\\]|\\\\.)*)'/", $src, $mm)) {
        foreach ($mm[1] as $raw) {
            $key = str_replace(["\\'", '\\\\'], ["'", '\\'], $raw);
            if (!isset($known[$key])) { $missing[$key] = basename($f->getPathname()); }
        }
    }
}
foreach ($missing as $k => $file) { ck(false, "no translation for '$k' (used in $file)"); }

// the contact form's topics and errors (passed through t() as variables) are translated too
foreach (\App\Services\ContactRules::TOPICS as $label) { ck(isset($known[$label]), "topic '$label' translated"); }

// every message ContactRules can show a visitor, and every sidebar label, is translated
$cr = (string) file_get_contents(ROOT_PATH . '/app/Services/ContactRules.php');
preg_match_all("/(?:return \\[null, |return )'((?:[^'\\\\]|\\\\.)+)'(?:, false\\])?;?/", $cr, $cm);
foreach ($cm[1] as $raw) {
    $msg = str_replace("\\'", "'", $raw);
    if (preg_match('/^[A-Z][a-z]+ /', $msg) && !str_starts_with($msg, 'TEmailBox') && !str_starts_with($msg, 'Write') && !str_starts_with($msg, 'The reply')) { ck(isset($known[$msg]), "contact message translated: $msg"); }
}
$layout = (string) file_get_contents(ROOT_PATH . '/app/Views/layouts/app.php');
preg_match_all("/\\['([A-Z][A-Za-z ]+)', 'bi-/", $layout, $nm);
foreach ($nm[1] as $label) { ck(isset($known[$label]), "menu label translated: $label"); }
preg_match_all("/^    '([A-Z][a-z]+)' => \\[/m", $layout, $gm);
foreach ($gm[1] as $label) { ck(isset($known[$label]), "menu group translated: $label"); }

// validation messages shown to the customer (returned by rule classes and controllers) have translations
$ruleFiles = ['Controllers/AuthController', 'Controllers/ComposeController', 'Controllers/GroupController', 'Controllers/MailboxController', 'Controllers/SignupFormController', 'Controllers/SmtpController', 'Controllers/TemplateController', 'Models/Contact', 'Services/AttachmentRules', 'Services/Auth', 'Services/ComposeRules', 'Services/PaymentRules', 'Services/Team', 'Services/TeamRules', 'Services/WebhookRules'];
foreach ($ruleFiles as $rf) {
    foreach (file(ROOT_PATH . '/app/' . $rf . '.php') as $line) {
        if (str_contains($line, "'title'") || str_contains($line, 'timezone')) { continue; }
        if (preg_match_all("/(?:return (?:\\[null, )?|\\$(?:error|err) = )'((?:[^'\\\\]|\\\\.)*)'(?:\\]|,|;)/", $line, $vm)) {
            foreach ($vm[1] as $raw) {
                $msg = str_replace("\\'", "'", $raw);
                if (preg_match('/^[A-Z].{8,}[.?)]$/', $msg)) { ck(isset($known[$msg]), "validation message translated: $msg ($rf)"); }
            }
        }
    }
}

// the staff menu and the overview cards
$al = (string) file_get_contents(ROOT_PATH . '/app/Views/layouts/admin.php');
preg_match_all("/\\['([A-Z][A-Za-z ]+)', 'bi-/", $al, $am);
foreach ($am[1] as $label) { ck(isset($known[$label]), "staff menu label translated: $label"); }
preg_match_all("/^    '([A-Z][a-z]+)' => \\[/m", $al, $ag);
foreach ($ag[1] as $label) { ck(isset($known[$label]), "staff menu group translated: $label"); }
preg_match_all('/\$cards\[\] = \[\'([^\']+)\'/', (string) file_get_contents(ROOT_PATH . '/app/Controllers/Admin/HomeController.php'), $cm2);
foreach ($cm2[1] as $label) { ck(isset($known[$label]), "overview card translated: $label"); }

// labels the staff pages pass through variables, and the status badge words
foreach (['Reactivate', 'Revoke permanently', 'Reset domain binding', 'Suspend this token? The holder is blocked immediately.', 'Clear the domain binding so the holder can activate on a new domain?', 'Revoke this token permanently? This cannot be undone.', 'Delete this unused token?', 'Paid', 'Granted (free)', 'Trial', 'Refunded', 'Failed', 'Pending', 'owner', 'member'] as $lbl) {
    ck(isset($known[$lbl]), "staff page label translated: $lbl");
}
foreach (['Unused', 'Active', 'Suspended', 'Revoked', 'Expired', 'Paid', 'Granted', 'Trial', 'Pending', 'Draft', 'Scheduled', 'Sending', 'Paused', 'Completed', 'Cancelled', 'Failed', 'Sent', 'Delivered', 'Bounced hard', 'Bounced soft', 'Skipped', 'Complained', 'Refunded'] as $st) {
    ck(isset($known[$st]), "status word translated: $st");
}

// month and weekday names used by loc_date()
foreach (['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as $mn) {
    ck(isset($known[$mn]) && isset($known['short:' . $mn]), "month name translated: $mn");
}
foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd) { ck(isset($known[$wd]), "weekday name translated: $wd"); }

// flash() translates fixed messages and leaves unknown ones as written
\App\Services\Lang::set('fr');
$_SESSION = [];
flash('success', 'Group created.');
flash('success', 'Something with 5 details');
$fm = $_SESSION['_flash_next']['messages'] ?? [];
ck(($fm[0]['text'] ?? '') === 'Groupe créé.' && ($fm[1]['text'] ?? '') === 'Something with 5 details', 'flash message translated');
\App\Services\Lang::set('de');
ck(t(':n contact(s) deleted.', ['n' => 3]) === '3 Kontakt(e) gelöscht.', 'flash message with a number translated');
ck(t(':name can sign in again.', ['name' => 'Ada']) === 'Ada kann sich wieder anmelden.', 'flash message with a name translated');
ck(t('Version :v deleted.', ['v' => '1.2.0']) === 'Version 1.2.0 gelöscht.', 'admin flash with a version translated');
ck(t(':n year', ['n' => 1]) === '1 Jahr' && t(':n% off', ['n' => 20]) === '20 % Rabatt', 'plan length wording');
\App\Services\Lang::set('en');

// staff permission labels/help, plan lengths and coupon wording are passed through variables
foreach (\App\Services\StaffRules::PERMISSIONS as $k => [$pl, $ph]) {
    foreach ([$pl, $ph] as $txt) {
        foreach (array_keys(\App\Services\Lang::LANGS) as $lg) {
            if (!in_array($lg, ['en', 'fr', 'es', 'pt'], true) && \App\Services\Lang::tr($txt, [], $lg) === $txt) { echo "FAIL: permission text '$txt' not translated to $lg\n"; $fail++; }
        }
    }
}
foreach ([':n year', ':n years', ':n month', ':n months', ':n week', ':n weeks', ':n day', ':n days'] as $txt) {
    if (\App\Services\Lang::tr($txt, ['n' => 2], 'de') === str_replace(':n', '2', $txt)) { echo "FAIL: '$txt' not translated\n"; $fail++; }
}

// abort() messages, error page titles and the generic error texts
$deCat = require ROOT_PATH . '/app/lang/de.php';
$abortMsgs = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/app', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (substr((string) $f, -4) !== '.php') { continue; }
    if (preg_match_all("/abort\\(\\d+, '((?:[^'\\\\]|\\\\.)*)'\\)/", (string) file_get_contents((string) $f), $am)) {
        foreach ($am[1] as $x) { $abortMsgs[] = stripslashes($x); }
    }
}
foreach (array_merge($abortMsgs, ['Access denied', 'Page not found', 'Method not allowed', 'Session expired', 'Error', 'Something went wrong', 'Upload too large', 'Go to home']) as $txt) {
    if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (error page)\n"; $fail++; }
}

// segment condition labels and validation messages are passed through variables
$segTexts = array_column(array_values(\App\Services\SegmentRules::TYPES), 0);
foreach (['Add at least one condition.', 'One of the conditions is not valid.', 'Days must be a whole number from 1 to 3650.', 'Choose one of your groups.', 'A custom field needs a name (letters, numbers, underscore) and a value.', 'Fill in the value for each condition.', 'The email domain should look like example.com.', 'A segment can have at most 8 conditions.', 'Give the segment a name.', 'You already have a segment with that name.'] as $x) { $segTexts[] = $x; }
foreach ($segTexts as $txt) {
    if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (segments)\n"; $fail++; }
}

// content check sentences are built in ContentCheck::sentence() and checked live
\App\Services\Lang::set('de');
foreach (['subject_empty','subject_long','subject_caps','subject_punct','subject_fake_reply','subject_emoji','subject_spam_words','body_empty','body_image_only','body_short','body_big','body_big_soon','body_caps','body_exclaim','body_spam_words','links_many','links_shortener','links_ip','links_mismatch','links_http','body_active','body_hidden','img_no_alt','img_relative','img_data','tags_unbalanced','unsub_auto'] as $id) {
    $vars = ['n' => 3, 'kb' => 120, 'words' => 'free', 'hosts' => 'bit.ly', 'tag' => 'script'];
    $de = \App\Services\ContentCheck::sentence(['id' => $id, 'vars' => $vars]);
    \App\Services\Lang::set('en');
    $en = \App\Services\ContentCheck::sentence(['id' => $id, 'vars' => $vars]);
    \App\Services\Lang::set('de');
    if ($de === $en || preg_match('/:(n|kb|words|hosts|tag)\\b/', $de)) { echo "FAIL: content check '$id' not translated\n"; $fail++; }
}
foreach (['Looks good', 'Could be better', 'Likely to be filtered', 'Nothing to fix.'] as $txt) {
    if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (content check)\n"; $fail++; }
}
\App\Services\Lang::set('en');

// help guide texts are held in HelpController::STEPS
foreach (\App\Controllers\HelpController::STEPS as [$ht, $hx, , $hl]) {
    foreach ([$ht, $hx, $hl] as $txt) {
        if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (help)\n"; $fail++; }
    }
}
foreach (['Help', 'Quick guide', 'The steps below take you from a new account to your first campaign.', 'Stuck? Ask the person who gave you access, or contact the company you bought TEmailBox from.'] as $txt) {
    if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (help)\n"; $fail++; }
}

// email builder messages come from EmailBlocks::clean()
foreach (['The design is not valid.', 'A design can have at most 60 blocks.', 'The image address must start with https:// (or http://).', 'A link must start with https://, http://, mailto: or be a merge tag.'] as $txt) {
    if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (email builder)\n"; $fail++; }
}

// referral validation messages are passed through variables
foreach (['Give the referrer a name.', 'The referrer email does not look right.', 'The commission must be between 0 and 50 percent.'] as $txt) {
    if (!isset($deCat[$txt])) { echo "FAIL: no translation for '$txt' (referral)\n"; $fail++; }
}

echo $fail ? "$fail failure(s)\n" : "Languages OK (" . (count(Lang::LANGS)) . " languages, " . count($ref ?? []) . " texts each)\n";
exit($fail ? 1 : 0);
