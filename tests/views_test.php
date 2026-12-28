<?php
declare(strict_types=1);

// Run: php tests/views_test.php
// Renders every view with sample data and turns any PHP warning/notice into a failure.
// Catches typos, undefined variables and broken templates without needing a database or web server.
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\View;
use App\Services\Auth;

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/contacts';
$_SERVER['HTTP_HOST'] = 'mail.example.com';
$_SESSION = [];

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    throw new ErrorException($msg . ' in ' . basename($file) . ':' . $line, 0, $no, $file, $line);
});

// Pretend a user is logged in
$user = ['id' => 5, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'role' => 'owner', 'owner_id' => null,
    'timezone' => 'Africa/Lagos', 'status' => 'active', 'password_hash' => 'x'];
$ref = new ReflectionClass(Auth::class);
foreach (['loaded' => true, 'user' => $user] as $prop => $val) {
    $p = $ref->getProperty($prop);
    $p->setAccessible(true);
    $p->setValue(null, $val);
}

// ... and a Founder for the staff screens
$staffMe = ['id' => 1, 'name' => 'Founder One', 'email' => 'f@temail.com', 'status' => 'active', 'role_name' => 'Founder', 'is_founder' => 1, 'perms' => ['*'], 'must_change_password' => 0, 'totp_secret_enc' => 'x', 'password_hash' => 'x', 'recovery_codes_json' => '[]'];
$sref = new ReflectionClass(\App\Services\StaffAuth::class);
foreach (['loaded' => true, 'staff' => $staffMe] as $prop => $val) {
    $p = $sref->getProperty($prop);
    $p->setAccessible(true);
    $p->setValue(null, $val);
}

$fail = 0;
function render(string $name, string $view, array $data, string $layout, array $expect = []): void
{
    global $fail;
    try {
        $html = View::render($view, $data, $layout);
        $missing = array_filter($expect, static fn($s) => !str_contains($html, $s));
        if ($missing) {
            throw new RuntimeException('missing: ' . implode(' | ', $missing));
        }
        echo "  ok   $name\n";
    } catch (Throwable $e) {
        $fail++;
        echo "  FAIL $name  [" . $e->getMessage() . "]\n";
    }
}

$now = '2026-11-24 10:00:00';
$plan = ['id' => 1, 'name' => 'Starter', 'max_contacts' => 1000, 'max_emails_month' => 5000, 'max_smtp_accounts' => 1,
    'max_team_members' => 1, 'price' => '5.00', 'duration_days' => 30, 'is_active' => 1];
$lic = ['valid' => true, 'reason' => '', 'token' => ['token_hint' => 'ABCDE', 'expires_at' => '2026-12-01 00:00:00'], 'plan' => $plan,
    'days_left' => 6, 'domain' => 'mail.example.com', 'admin' => false];
$group = ['id' => 3, 'user_id' => 5, 'name' => 'VIP <b>', 'description' => 'Top', 'color' => '#ff0000', 'total' => 12, 'subscribed' => 10];
$contact = ['id' => 9, 'user_id' => 5, 'email' => 'bob@x.co', 'first_name' => 'Bob', 'last_name' => '<script>', 'phone' => '+234 801', 'company' => 'Acme',
    'custom_fields' => '{"city":"Lagos"}', 'status' => 'subscribed', 'created_at' => $now];
$smtp = ['id' => 2, 'user_id' => 5, 'label' => 'Main', 'from_name' => 'Ada', 'from_email' => 'ada@example.com', 'reply_to' => null,
    'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'ada', 'daily_limit' => 500, 'hourly_limit' => 100,
    'is_default' => 1, 'is_verified' => 1, 'last_test_at' => $now, 'last_test_result' => 'OK: 250 queued'];
$mbox = ['id' => 4, 'user_id' => 5, 'label' => 'Support', 'email' => 'help@example.com', 'protocol' => 'imap', 'host' => 'imap.example.com',
    'port' => 993, 'encryption' => 'ssl', 'username' => 'help', 'purpose' => 'both', 'smtp_account_id' => 2, 'last_sync_at' => null,
    'last_error' => 'Login failed', 'is_active' => 1];

echo "Layouts and auth pages\n";
render('login', 'auth/login', ['title' => 'Sign in', 'canRegister' => true], 'layouts/auth', ['Sign in', 'name="_csrf"', 'Forgot password?', 'forgot-password']);
render('register', 'auth/register', ['title' => 'Create'], 'layouts/auth', ['TM-XXXXX']);
render('contact page', 'contact/index', ['title' => 'Contact us', 'topics' => \App\Services\ContactRules::TOPICS, 'token' => 'x', 'prefill' => ['name' => '', 'email' => '', 'topic' => 'other']], 'layouts/auth', ['Contact us', 'name="website"', 'name="t"', 'name="_csrf"', 'Send message']);
render('contact thanks', 'contact/thanks', ['title' => 'x'], 'layouts/auth', ['Message sent']);
$mrow = ['id' => 4, 'name' => 'Ada <b>', 'email' => 'ada@x.co', 'topic' => 'sales', 'message' => "Hi <script>alert(1)</script>", 'status' => 'new', 'lang' => 'fr', 'ip_address' => '1.2.3.4', 'reply' => null, 'replied_by_name' => null, 'replied_at' => null, 'created_at' => $now];
render('admin messages', 'admin/messages/index', ['title' => 'Messages', 'rows' => [$mrow], 'counts' => ['new' => 1, 'answered' => 0, 'closed' => 0], 'status' => ''], 'layouts/admin', ['Messages', 'Ada &lt;b&gt;']);
render('admin message', 'admin/messages/show', ['title' => 'x', 'm' => $mrow, 'topics' => \App\Services\ContactRules::TOPICS, 'mailReady' => false], 'layouts/admin', ['&lt;script&gt;alert(1)', 'Outgoing mail is not set up']);
// other languages: right-to-left and translated text
\App\Services\Lang::set('ar');
render('login in Arabic', 'auth/login', ['title' => 'x', 'canRegister' => true], 'layouts/auth', ['dir="rtl"', 'lang="ar"', 'bootstrap.rtl.min.css', 'تسجيل الدخول', 'hreflang="ja"']);
\App\Services\Lang::set('de');
render('unsubscribe in German', 'tracking/unsubscribe', ['title' => 'x', 'email' => 'a@b.co', 'tid' => 'abc', 'preview' => false], 'layouts/auth', ['dir="ltr"', 'Abbestellen', '<strong>a@b.co</strong>']);
\App\Services\Lang::set('en');
render('error 404', 'errors/error', ['title' => 'x', 'code' => 404, 'message' => 'm'], 'layouts/auth', ['404']);
render('install', 'install/index', ['title' => 'Install', 'host' => 'a.com', 'selfHosted' => false, 'checks' => [['label' => 'PHP', 'ok' => true, 'required' => true]]], 'layouts/auth', ['Install', 'Founder']);
render('install (self-hosted)', 'install/index', ['title' => 'Install', 'host' => 'a.com', 'selfHosted' => true, 'checks' => [['label' => 'PHP', 'ok' => true, 'required' => true]]], 'layouts/auth', ['Your account (the owner)']);
render('dashboard (customer)', 'dashboard/index', ['title' => 'D', 'user' => $user, 'lic' => $lic, 'counts' => ['contacts' => 5, 'campaigns' => 2, 'sent' => 100, 'queued' => 1],
    'flow' => ['attempted' => 200, 'delivered' => 190, 'opened' => 80, 'clicked' => 20, 'bounced' => 10, 'unsubscribed' => 2],
    'daily' => ['2026-11-30' => 50, '2026-12-01' => 150], 'inboxUnread' => 3, 'contactsTotal' => 9,
    'recent' => [['id' => 1, 'name' => 'Black Friday', 'subject' => 'Deals', 'status' => 'completed', 'total_recipients' => 200, 'finished' => 200, 'opened' => 80]],
    'upcoming' => [['id' => 2, 'name' => 'Newsletter', 'scheduled_at' => '2026-12-05 09:00:00', 'timezone' => 'Africa/Lagos']],
    'setup' => ['smtp' => true, 'contacts' => false, 'templates' => false, 'campaign' => true]], 'layouts/app', ['Starter', 'ends in <strong>6 day', 'Delivery, last 30 days', 'Black Friday', 'Get ready to send']);
\App\Services\Lang::set('es');
render('dashboard in Spanish', 'dashboard/index', ['title' => 'D', 'user' => $user, 'lic' => $lic, 'counts' => ['contacts' => 5, 'campaigns' => 2, 'sent' => 100, 'queued' => 1],
    'flow' => ['attempted' => 200, 'delivered' => 190, 'opened' => 80, 'clicked' => 20, 'bounced' => 10, 'unsubscribed' => 2],
    'daily' => ['2026-11-30' => 50, '2026-12-01' => 150], 'inboxUnread' => 3, 'contactsTotal' => 9,
    'recent' => [['id' => 1, 'name' => 'Black Friday', 'subject' => 'Deals', 'status' => 'completed', 'total_recipients' => 200, 'finished' => 200, 'opened' => 80]],
    'upcoming' => [['id' => 2, 'name' => 'Newsletter', 'scheduled_at' => '2026-12-05 09:00:00', 'timezone' => 'Africa/Lagos']],
    'setup' => ['smtp' => true, 'contacts' => false, 'templates' => false, 'campaign' => true]], 'layouts/app', ['Starter', 'termina en <strong>6 días', 'Entrega, últimos 30 días', 'Black Friday', 'Prepárate para enviar', 'Completada']);
\App\Services\Lang::set('en');
render('dashboard (empty)', 'dashboard/index', ['title' => 'D', 'user' => $user, 'lic' => $lic, 'counts' => ['contacts' => 0, 'campaigns' => 0, 'sent' => 0, 'queued' => 0]], 'layouts/app', ['Nothing sent in the last 30 days', 'No campaigns yet']);
render('license page', 'license/index', ['title' => 'L', 'user' => $user, 'lic' => $lic, 'selfHosted' => false, 'lastCheck' => null, 'lastError' => null], 'layouts/app', ['License active']);

echo "Vendor admin\n";
$tok = ['id' => 1, 'token_hint' => 'ABCDE', 'plan_name' => 'Starter', 'issued_to' => 'Bob', 'holder_email' => 'b@x.co', 'grant_type' => 'paid', 'status' => 'active',
    'domains' => 'a.com', 'active_domains' => 1, 'max_activations' => 1, 'expires_at' => $now];
render('admin tokens', 'admin/tokens/index', ['title' => 'T', 'tokens' => [$tok], 'newTokens' => ['MF-AAAAA-BBBBB-CCCCC-DDDDD'], 'status' => '', 'search' => '',
    'counts' => ['unused' => 1, 'active' => 1, 'suspended' => 0, 'revoked' => 0, 'expired' => 0]], 'layouts/app', ['MF-AAAAA-BBBBB-CCCCC-DDDDD', 'Suspend']);
render('admin token create', 'admin/tokens/create', ['title' => 'G', 'plans' => [$plan]], 'layouts/admin', ['Generate', 'self-hosted']);
render('admin users', 'admin/users/index', ['title' => 'U', 'me' => $user, 'users' => [['id' => 7, 'name' => 'Bob', 'email' => 'b@x.co', 'role' => 'owner', 'status' => 'active',
    'owner_id' => null, 'company' => 'Green Agric', 'team_count' => 2, 'owner_name' => null, 'owner_company' => null, 'last_login_at' => $now, 'token_hint' => 'ABCDE', 'token_status' => 'active', 'expires_at' => null, 'plan_name' => 'Starter'],
    ['id' => 8, 'name' => 'Eve', 'email' => 'e@x.co', 'role' => 'member', 'status' => 'active', 'owner_id' => 7, 'company' => null, 'team_count' => 0, 'owner_name' => 'Bob', 'owner_company' => 'Green Agric',
    'last_login_at' => $now, 'token_hint' => 'ABCDE', 'token_status' => 'active', 'expires_at' => null, 'plan_name' => 'Starter']]], 'layouts/app', ['Suspend', 'Green Agric', '2 team member(s)', 'Team of Bob', 'Company']);
render('admin plans', 'admin/plans/index', ['title' => 'P', 'plans' => [$plan], 'terms' => []], 'layouts/admin', ['New plan', 'Other lengths and their prices', 'term_days[]', 'Add another length']);
render('admin plans (with year price)', 'admin/plans/index', ['title' => 'P', 'plans' => [$plan], 'terms' => [(int) $plan['id'] => [['days' => 365, 'price' => '150000.00']]]], 'layouts/admin', ['value="365"', 'value="150000.00"']);

echo "Settings\n";
render('settings profile', 'settings/profile', ['title' => 'S', 'tab' => 'profile', 'user' => $user, 'zones' => ['Africa/Lagos', 'UTC']], 'layouts/app', ['Change password']);
render('smtp list', 'settings/smtp_index', ['title' => 'S', 'tab' => 'smtp', 'accounts' => [$smtp], 'limit' => 1, 'me' => $user], 'layouts/app', ['Send test', '1 / 1 used']);
render('smtp list (empty)', 'settings/smtp_index', ['title' => 'S', 'tab' => 'smtp', 'accounts' => [], 'limit' => null, 'me' => $user], 'layouts/app', ['No sending account']);
render('smtp form (new)', 'settings/smtp_form', ['title' => 'S', 'tab' => 'smtp', 'a' => null], 'layouts/app', ['Quick fill', 'Gmail', 'Trust this server']);
render('smtp form (edit)', 'settings/smtp_form', ['title' => 'S', 'tab' => 'smtp', 'a' => $smtp], 'layouts/app', ['Leave blank to keep']);
render('mailbox list', 'settings/mailbox_index', ['title' => 'S', 'tab' => 'mailboxes', 'mailboxes' => [$mbox]], 'layouts/app', ['Login failed', 'Inbox + bounces']);
\App\Services\Lang::set('es');
render('settings profile in Spanish', 'settings/profile', ['title' => 'S', 'tab' => 'profile', 'user' => $user, 'zones' => ['Africa/Lagos']], 'layouts/app', ['Cambiar contraseña', 'Zona horaria', 'Seguridad']);
\App\Services\Lang::set('de');
render('smtp list in German', 'settings/smtp_index', ['title' => 'S', 'tab' => 'smtp', 'accounts' => [$smtp], 'limit' => 1, 'me' => $user], 'layouts/app', ['Test senden', '1 / 1 verwendet']);
\App\Services\Lang::set('fr');
render('mailbox list in French', 'settings/mailbox_index', ['title' => 'S', 'tab' => 'mailboxes', 'mailboxes' => [$mbox]], 'layouts/app', ['Réception + rebonds']);
\App\Services\Lang::set('en');
render('api keys', 'settings/api', ['title' => 'S', 'tab' => 'api', 'keys' => [['id' => 1, 'label' => 'Site <b>', 'key_hint' => 'ab12c', 'is_active' => 1, 'last_used_at' => null]], 'newKey' => 'mf_' . str_repeat('a', 40), 'base' => 'https://x.test', 'max' => 10], 'layouts/app', ['Your new API key', 'Site &lt;b&gt;', 'mf_…ab12c', 'Bearer mf_aaaa']);
render('api keys (empty)', 'settings/api', ['title' => 'S', 'tab' => 'api', 'keys' => [], 'newKey' => null, 'base' => 'https://x.test', 'max' => 10], 'layouts/app', ['No API keys yet', 'mf_YOUR_KEY']);
render('setup check', 'settings/health', ['title' => 'S', 'tab' => 'health', 'rows' => [['group' => 'Server', 'label' => 'PHP <version>', 'status' => 'ok', 'detail' => '8.3'], ['group' => 'Cron jobs', 'label' => 'Cron: sending queue', 'status' => 'fail', 'detail' => 'Has never run.']], 'summary' => ['ok' => 1, 'warn' => 0, 'fail' => 1], 'cronLines' => ['* * * * * /usr/bin/php /x/cron/send_queue.php']], 'layouts/app', ['must be fixed', 'PHP &lt;version&gt;', 'Has never run', 'send_queue.php']);
render('deliverability (no account)', 'settings/deliverability', ['title' => 'S', 'tab' => 'deliverability', 'domains' => [], 'result' => null], 'layouts/app', ['Add a sending account first']);
render('deliverability (result)', 'settings/deliverability', ['title' => 'S', 'tab' => 'deliverability', 'domains' => ['example.com' => ['a@example.com']], 'selector' => 'g',
    'result' => ['domain' => 'example.com', 'selector' => 'g', 'lookupFailed' => false, 'spf' => ['status' => 'ok', 'record' => 'v=spf1 ~all <x>', 'notes' => ['Looks good.']], 'dkim' => null,
        'dmarc' => ['status' => 'warn', 'record' => null, 'policy' => null, 'notes' => ['No DMARC record.']]]], 'layouts/app', ['v=spf1 ~all &lt;x&gt;', 'Not checked', 'No DMARC record', 'Habits that keep you']);
render('license (self-hosted)', 'license/index', ['title' => 'L', 'lic' => ['valid' => true, 'reason' => '', 'token' => ['token_hint' => 'ABCDE', 'expires_at' => null], 'plan' => ['name' => 'Pro'], 'days_left' => null, 'domain' => 'shop.example.com', 'admin' => false], 'user' => ['owner_id' => null, 'role' => 'owner'], 'selfHosted' => true, 'lastCheck' => '2026-12-01 10:00:00', 'lastError' => 'Could not <reach>'], 'layouts/app', ['Check license now', 'Release license', 'Last confirmed with the vendor', 'Could not &lt;reach&gt;']);
render('license (hosted)', 'license/index', ['title' => 'L', 'lic' => ['valid' => false, 'reason' => 'Not yet', 'token' => null, 'plan' => null, 'days_left' => null, 'domain' => 'x.com', 'admin' => false], 'user' => ['owner_id' => null, 'role' => 'owner'], 'selfHosted' => false, 'lastCheck' => null, 'lastError' => null], 'layouts/app', ['License not valid', 'Enter a license token']);
render('admin installations', 'admin/installations/index', ['title' => 'I', 'q' => '', 'state' => '', 'counts' => ['online' => 1, 'quiet' => 0, 'lapsed' => 0, 'blocked' => 0, 'never' => 0, 'released' => 0],
    'rows' => [['id' => 1, 'domain' => 'shop.<x>.com', 'app_version' => '1.0', 'integrity_status' => 'modified', 'integrity_detail' => '1 file(s): app/a.php', 'ip_address' => '1.2.3.4', 'last_check_at' => '2026-12-01 10:00:00', 'created_at' => '2026-11-01 10:00:00', 'is_active' => 1, 'token_id' => 2, 'token_hint' => 'ABCDE', 'token_status' => 'active', 'issued_to' => 'Ada & Co', 'expires_at' => null, 'plan_name' => 'Pro',
        'health' => ['state' => 'online', 'label' => 'Online', 'class' => 'success', 'detail' => 'ok']]]], 'layouts/app', ['shop.&lt;x&gt;.com', 'Ada &amp; Co', 'Online', 'Modified', 'Strict mode']);
render('admin installations (empty)', 'admin/installations/index', ['title' => 'I', 'q' => '', 'state' => '', 'counts' => [], 'rows' => []], 'layouts/admin', ['No installations here yet']);
render('updates (pending)', 'settings/updates', ['title' => 'S', 'tab' => 'updates', 'version' => '1.2.0', 'pending' => ['010_x.sql'], 'history' => [['filename' => '009_editions.sql', 'applied_at' => '2026-12-01 10:00:00']]], 'layouts/app', ['Temail 1.2.0', 'Update database (1)', '010_x.sql', '009_editions.sql']);
render('updates (current)', 'settings/updates', ['title' => 'S', 'tab' => 'updates', 'version' => '1.0.0', 'pending' => [], 'history' => []], 'layouts/app', ['Database is up to date']);
\App\Services\Lang::set('fr');
render('updates in French', 'settings/updates', ['title' => 'S', 'tab' => 'updates', 'version' => '1.0.0', 'pending' => [], 'history' => []], 'layouts/app', ['Version installée', 'La base de données est à jour']);
\App\Services\Lang::set('pt');
render('backup in Portuguese', 'settings/backup', ['title' => 'Backup', 'tab' => 'backup', 'zip' => false, 'counts' => ['contacts' => 0, 'groups' => 0, 'templates' => 0, 'campaigns' => 0]], 'layouts/app', ['Baixe seus dados', 'Restaurar modelos']);
\App\Services\Lang::set('es');
render('deliverability in Spanish', 'settings/deliverability', ['title' => 'S', 'tab' => 'deliverability', 'domains' => [], 'result' => null], 'layouts/app', ['Primero añade una cuenta de envío']);
\App\Services\Lang::set('de');
render('setup check in German', 'settings/health', ['title' => 'S', 'tab' => 'health', 'rows' => [['group' => 'Server', 'label' => 'PHP <version>', 'status' => 'ok', 'detail' => '8.3'], ['group' => 'Cron jobs', 'label' => 'Cron: sending queue', 'status' => 'fail', 'detail' => 'Has never run.']], 'summary' => ['ok' => 1, 'warn' => 0, 'fail' => 1], 'cronLines' => ['* * * * * /usr/bin/php /x/cron/send_queue.php']], 'layouts/app', ['Cron-Zeilen']);
\App\Services\Lang::set('en');
render('mailbox form (new)', 'settings/mailbox_form', ['title' => 'S', 'tab' => 'mailboxes', 'm' => null, 'smtp' => [$smtp]], 'layouts/app', ['Reply from', 'Trust this server']);
render('mailbox form (edit)', 'settings/mailbox_form', ['title' => 'S', 'tab' => 'mailboxes', 'm' => $mbox, 'smtp' => [$smtp]], 'layouts/app', ['help@example.com']);
\App\Services\Lang::set('de');
render('smtp form in German', 'settings/smtp_form', ['title' => 'S', 'tab' => 'smtp', 'a' => null], 'layouts/app', ['SMTP-Konto hinzufügen', 'Schnellauswahl', 'Tageslimit']);
\App\Services\Lang::set('pt');
render('mailbox form in Portuguese', 'settings/mailbox_form', ['title' => 'S', 'tab' => 'mailboxes', 'm' => null, 'smtp' => [$smtp]], 'layouts/app', ['Adicionar caixa de correio', 'Usado para', 'Somente IMAP']);
\App\Services\Lang::set('en');

echo "Contacts and groups\n";
render('contacts list', 'contacts/index', ['title' => 'C', 'contacts' => [$contact], 'groupsOf' => [9 => [['id' => 3, 'name' => 'VIP <b>', 'color' => '#ff0000']]],
    'groups' => [$group], 'filters' => ['q' => 'bo"b', 'status' => 'subscribed', 'group' => '3', 'sort' => 'email'], 'total' => 60, 'page' => 2, 'pages' => 3,
    'allCount' => 60, 'limit' => 1000], 'layouts/app', ['bob@x.co', 'VIP &lt;b&gt;', '&lt;script&gt;', 'page=3', 'bo&quot;b']);
render('contacts list (empty)', 'contacts/index', ['title' => 'C', 'contacts' => [], 'groupsOf' => [], 'groups' => [], 'filters' => ['q' => '', 'status' => '', 'group' => '', 'sort' => 'newest'],
    'total' => 0, 'page' => 1, 'pages' => 1, 'allCount' => 0, 'limit' => null], 'layouts/app', ['No contacts yet']);
\App\Services\Lang::set('fr');
render('contact form in French', 'contacts/form', ['title' => 'C', 'c' => null, 'groups' => [], 'selected' => []], 'layouts/app', ['Ajouter un contact', 'Champs personnalisés', 'Ajouter un champ']);
\App\Services\Lang::set('de');
render('import form in German', 'contacts/import', ['title' => 'I', 'groups' => [], 'room' => 40, 'recent' => []], 'layouts/app', ['Kontakte importieren', 'CSV-Datei']);
\App\Services\Lang::set('pt');
render('inbox in Portuguese', 'inbox/index', ['title' => 'I', 'messages' => [], 'folder' => 'inbox', 'q' => '', 'unreadOnly' => false, 'unread' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'hasMailbox' => false, 'syncedAt' => null, 'errors' => []], 'layouts/app', ['Lixeira', 'Verificar e-mails', 'Nada aqui.']);
\App\Services\Lang::set('en');
render('contact form (new)', 'contacts/form', ['title' => 'C', 'c' => null, 'groups' => [$group], 'selected' => []], 'layouts/app', ['Add contact']);
render('contact form (edit)', 'contacts/form', ['title' => 'C', 'c' => $contact, 'groups' => [$group], 'selected' => [3]], 'layouts/app', ['value="city"', 'value="Lagos"', 'cf_key[]', 'Add another field', 'checked']);
render('contact form (bounced is locked)', 'contacts/form', ['title' => 'C', 'c' => ['status' => 'bounced'] + $contact, 'groups' => [], 'selected' => []], 'layouts/app', ['cannot be changed']);
render('import form', 'contacts/import', ['title' => 'I', 'groups' => [$group], 'room' => 40, 'recent' => [['filename' => 'a.csv', 'created_at' => $now, 'total_rows' => 5, 'imported' => 3, 'duplicates' => 1, 'invalid' => 1]]], 'layouts/app', ['a.csv', '40']);
render('groups list', 'groups/index', ['title' => 'G', 'groups' => [$group]], 'layouts/app', ['VIP &lt;b&gt;', 'Can be emailed']);
\App\Services\Lang::set('pt');
render('groups in Portuguese', 'groups/index', ['title' => 'G', 'groups' => [$group]], 'layouts/app', ['VIP &lt;b&gt;', 'Podem receber e-mails', 'Novo grupo']);
render('contacts in Portuguese (empty)', 'contacts/index', ['title' => 'C', 'contacts' => [], 'groupsOf' => [], 'groups' => [], 'filters' => ['q' => '', 'status' => '', 'group' => '', 'sort' => 'newest'], 'total' => 0, 'page' => 1, 'pages' => 1, 'allCount' => 0, 'limit' => null], 'layouts/app', ['Ainda sem contatos', 'Importar CSV', 'id="sel-count">0</span>']);
\App\Services\Lang::set('en');

echo "Templates, campaigns, tracking\n";
$tpl = ['id' => 6, 'user_id' => 5, 'name' => 'Welcome <i>', 'category' => 'Onboarding', 'subject' => 'Hi {{first_name|there}}', 'html_body' => '<p>Hello {{first_name}}</p>',
    'text_body' => null, 'updated_at' => $now];
$camp = ['id' => 11, 'user_id' => 5, 'name' => 'Black <b>Friday', 'subject' => 'Deals "now"', 'html_body' => '<p>Hi</p>', 'text_body' => null, 'template_id' => 6,
    'smtp_account_id' => 2, 'status' => 'sending', 'scheduled_at' => $now, 'timezone' => 'Africa/Lagos', 'repeat_rule' => 'weekly', 'repeat_until' => null,
    'batch_size' => 50, 'delay_seconds' => 1, 'track_opens' => 1, 'track_clicks' => 1, 'total_recipients' => 40, 'started_at' => $now, 'completed_at' => null,
    'last_error' => 'Sending account rejected the login', 'finished' => 10, 'opened' => 4];
$stats = ['total' => 40, 'pending' => 30, 'sent' => 10, 'accepted' => 9, 'delivered' => 4, 'bounced' => 1, 'failed' => 0, 'skipped' => 0, 'opened' => 4, 'clicked' => 2, 'unsubscribed' => 1];
$rcpt = ['id' => 1, 'email' => 'bob@x.co', 'status' => 'delivered', 'sent_at' => $now, 'open_count' => 2, 'click_count' => 1, 'unsubscribed_at' => null, 'error_message' => null];
render('templates list', 'templates/index', ['title' => 'T', 'templates' => [$tpl], 'q' => ''], 'layouts/app', ['Welcome &lt;i&gt;', 'Onboarding', 'sandbox=""']);
\App\Services\Lang::set('de');
render('template form in German', 'templates/form', ['title' => 'T', 't' => null, 'starters' => [], 'chosen' => ''], 'layouts/app', ['Neue Vorlage', 'Vorlagenname', 'Vorlage speichern', 'E-Mail-Text (HTML)', 'Visuellen Editor öffnen', 'data-builder-url', 'Rückgängig']);
\App\Services\Lang::set('es');
render('templates list in Spanish', 'templates/index', ['title' => 'T', 'templates' => [], 'q' => ''], 'layouts/app', ['Nueva plantilla', 'Crea tu primera plantilla']);
render('compose in Spanish', 'compose/index', ['title' => 'Compose', 'smtp' => [], 'tz' => 'UTC', 'localTime' => '', 'prefill' => [], 'recent' => []], 'layouts/app', ['Enviar desde', 'Mensajes recientes', 'Primero necesitas una cuenta de envío.']);
\App\Services\Lang::set('en');
render('templates list (empty)', 'templates/index', ['title' => 'T', 'templates' => [], 'q' => ''], 'layouts/app', ['No templates yet']);
render('template form (new)', 'templates/form', ['title' => 'T', 't' => null, 'starters' => \App\Services\StarterTemplates::all(), 'chosen' => ''], 'layouts/app', ['Newsletter', 'Merge', 'Open visual builder', 'data-builder-open']);
render('template form (edit)', 'templates/form', ['title' => 'T', 't' => $tpl, 'starters' => [], 'chosen' => ''], 'layouts/app', ['Edit template', 'Hello {{first_name}}']);
render('campaigns list', 'campaigns/index', ['title' => 'C', 'campaigns' => [$camp], 'status' => '', 'total' => 1, 'page' => 1, 'pages' => 1], 'layouts/app', ['Black &lt;b&gt;Friday', '10 / 40', 'rejected the login']);
render('campaigns list (empty)', 'campaigns/index', ['title' => 'C', 'campaigns' => [], 'status' => 'paused', 'total' => 0, 'page' => 1, 'pages' => 1], 'layouts/app', ['No campaigns with this status']);
render('campaign form (new)', 'campaigns/form', ['title' => 'C', 'c' => null, 'groups' => [$group], 'smtp' => [$smtp], 'templates' => [$tpl], 'selected' => [], 'tz' => 'Africa/Lagos',
    'localTime' => '', 'untilDate' => '', 'attachments' => [], 'copyFrom' => 0], 'layouts/app', ['Schedule for later', 'data-template-picker', 'VIP &lt;b&gt;', 'multipart/form-data']);
\App\Services\Lang::set('de');
render('campaign form in German', 'campaigns/form', ['title' => 'C', 'c' => null, 'groups' => [$group], 'smtp' => [$smtp], 'templates' => [$tpl], 'selected' => [], 'tz' => 'Africa/Lagos',
    'localTime' => '', 'untilDate' => '', 'attachments' => [], 'copyFrom' => 0], 'layouts/app', ['Für später planen', 'Nachricht', 'Wer erhält sie', 'Abbrechen', 'A/B-Test der Betreffzeile', 'Sendegeschwindigkeit', 'cp-modal-files', 'cp-modal-who', 'Details bearbeiten', 'name="subject_b"']);
\App\Services\Lang::set('en');
render('campaign form (copy, with files)', 'campaigns/form', ['title' => 'C', 'c' => null, 'groups' => [$group], 'smtp' => [$smtp], 'templates' => [], 'selected' => [], 'tz' => 'Africa/Lagos', 'localTime' => '', 'untilDate' => '', 'attachments' => [['id' => 9, 'original_name' => 'Plan <1>.pdf', 'stored_name' => str_repeat('a', 32), 'mime_type' => 'application/pdf', 'size_bytes' => 204800]], 'copyFrom' => 4], 'layouts/app', ['Plan &lt;1&gt;.pdf', '200 KB', 'copy_attachments_from']);
render('campaign form (edit)', 'campaigns/form', ['title' => 'C', 'c' => ['status' => 'scheduled'] + $camp, 'groups' => [$group], 'smtp' => [$smtp], 'templates' => [], 'selected' => [3], 'tz' => 'Africa/Lagos',
    'localTime' => '2026-12-01T09:00', 'untilDate' => '2027-01-01', 'attachments' => [['id' => 9, 'original_name' => 'Plan <1>.pdf', 'stored_name' => str_repeat('a', 32), 'mime_type' => 'application/pdf', 'size_bytes' => 204800]], 'copyFrom' => 0], 'layouts/app', ['2026-12-01T09:00', 'checked', 'remove_attachments', 'Plan &lt;1&gt;.pdf']);
render('campaign report', 'campaigns/show', ['title' => 'C', 'c' => $camp, 'stats' => $stats, 'groups' => [['id' => 3, 'name' => 'VIP <b>', 'color' => '#f00']], 'acct' => $smtp,
    'links' => [['id' => 1, 'url' => 'https://x.co/a?b=1&c=2', 'click_total' => 3]], 'recipients' => [$rcpt], 'filter' => '', 'page' => 1, 'pages' => 1, 'audience' => null, 'attachments' => [['id' => 9, 'original_name' => 'Plan <1>.pdf', 'stored_name' => str_repeat('a', 32), 'mime_type' => 'application/pdf', 'size_bytes' => 204800]]],
    'layouts/app', ['Plan &lt;1&gt;.pdf', 'bob@x.co', 'data-autorefresh', 'Pause', '25%', 'https://x.co/a?b=1&amp;c=2']);
\App\Services\Lang::set('fr');
render('campaign report in French', 'campaigns/show', ['title' => 'C', 'c' => $camp, 'stats' => $stats, 'groups' => [], 'acct' => $smtp, 'links' => [['id' => 1, 'url' => 'https://x.co/a', 'click_total' => 3]], 'attachments' => [], 'recipients' => [$rcpt], 'filter' => '', 'page' => 1, 'pages' => 1, 'audience' => null], 'layouts/app', ['Détails', 'Envoyer un test', 'Clics sur les liens']);
\App\Services\Lang::set('en');
render('campaign report (draft)', 'campaigns/show', ['title' => 'C', 'c' => ['status' => 'draft', 'total_recipients' => 0, 'last_error' => null] + $camp, 'stats' => ['total' => 0] + $stats, 'groups' => [],
    'acct' => null, 'links' => [], 'recipients' => [], 'filter' => '', 'page' => 1, 'pages' => 1, 'audience' => 12], 'layouts/app', ['Send now', 'account deleted']);
render('unsubscribe confirm', 'tracking/unsubscribe', ['title' => 'U', 'email' => 'b**@x.co', 'tid' => str_repeat('a', 32), 'preview' => false], 'layouts/auth', ['Yes, unsubscribe me']);
render('unsubscribe preview', 'tracking/unsubscribe', ['title' => 'U', 'email' => 'you@example.com', 'tid' => '', 'preview' => true], 'layouts/auth', ['preview link']);
render('unsubscribed', 'tracking/unsubscribed', ['title' => 'U', 'email' => 'b**@x.co'], 'layouts/auth', ['You are unsubscribed']);

echo "Inbox\n";
$im = ['id' => 21, 'user_id' => 5, 'mailbox_id' => 4, 'from_name' => 'Bob <i>', 'from_email' => 'bob@x.co', 'to_emails' => 'help@example.com', 'cc_emails' => '', 'subject' => 'Re: Offer <b>',
    'snippet' => "Thanks\nI am in", 'folder' => 'inbox', 'is_read' => 0, 'is_starred' => 1, 'has_attachments' => 1, 'received_at' => $now, 'thread_key' => str_repeat('a', 40),
    'body_html' => '<p>Hello <b>there</b></p><img src="https://t.example/p.gif">', 'body_text' => 'Hello there', 'related_campaign_id' => 11, 'message_id' => 'm@x'];
render('inbox list', 'inbox/index', ['title' => 'I', 'messages' => [$im], 'folder' => 'inbox', 'q' => 'of"fer', 'unreadOnly' => true, 'unread' => ['inbox' => 3], 'total' => 61, 'page' => 2, 'pages' => 3,
    'hasMailbox' => true, 'syncedAt' => $now, 'errors' => ['Support: Login failed']], 'layouts/app', ['Bob &lt;i&gt;', 'Re: Offer &lt;b&gt;', 'Login failed', 'page=3', 'of&quot;fer', 'Check mail']);
render('inbox list (empty, no mailbox)', 'inbox/index', ['title' => 'I', 'messages' => [], 'folder' => 'trash', 'q' => '', 'unreadOnly' => false, 'unread' => [], 'total' => 0, 'page' => 1, 'pages' => 1,
    'hasMailbox' => false, 'syncedAt' => null, 'errors' => []], 'layouts/app', ['Nothing here', 'Settings → Mailboxes']);
$doc = \App\Services\MailView::document($im['body_html'], false);
render('message (html, images blocked)', 'inbox/show', ['title' => 'M', 'm' => $im, 'doc' => $doc, 'textHtml' => '', 'images' => false, 'attachments' => [['id' => 3, 'original_name' => 'Invoice <x>.pdf', 'stored_name' => str_repeat('b', 32), 'mime_type' => 'application/pdf', 'size_bytes' => 52000], ['id' => 4, 'original_name' => 'setup.exe', 'stored_name' => '', 'mime_type' => 'application/x-msdownload', 'size_bytes' => 30000000]], 'thread' => [['id' => 20, 'from_name' => 'Me', 'from_email' => 'me@x.co',
    'subject' => 's', 'folder' => 'sent', 'received_at' => $now, 'snippet' => 'Hi']], 'campaign' => ['id' => 11, 'name' => 'Black Friday']], 'layouts/app',
    ['inbox/attachment/3', 'Invoice &lt;x&gt;.pdf', '51 KB', 'could be unsafe', 'too large to keep', 'sandbox=', 'Remote images were blocked', 'Reply to campaign', 'Rest of this conversation', 'Bob &lt;i&gt;']);
render('message (text only)', 'inbox/show', ['title' => 'M', 'm' => ['body_html' => null, 'has_attachments' => 0] + $im, 'doc' => null, 'textHtml' => \App\Services\MailView::text('Hello <there>'), 'images' => false,
    'attachments' => [], 'thread' => [], 'campaign' => null], 'layouts/app', ['Hello &lt;there&gt;']);
render('compose (new)', 'inbox/compose', ['title' => 'C', 'c' => ['to' => '', 'subject' => '', 'body' => '', 'reply_to_id' => 0, 'smtp_account_id' => 0], 'smtp' => [$smtp]], 'layouts/app', ['One recipient per message', 'name="attachments[]"', 'multipart/form-data']);
render('compose (reply)', 'inbox/compose', ['title' => 'C', 'c' => ['to' => 'bob@x.co', 'subject' => 'Re: x', 'body' => "\n\n> q", 'reply_to_id' => 21, 'smtp_account_id' => 2], 'smtp' => [$smtp]], 'layouts/app', ['bob@x.co', '&gt; q', 'selected']);

echo "Sign-up forms, reports, suppression\n";
$form = ['id' => 8, 'user_id' => 5, 'name' => 'Footer <form>', 'public_key' => str_repeat('a', 32), 'group_id' => 3, 'group_name' => 'VIP <b>', 'double_opt_in' => 1,
    'success_message' => 'Thanks "you"', 'is_active' => 1, 'joined' => 12, 'waiting' => 3];
render('forms list', 'forms/index', ['title' => 'F', 'forms' => [$form], 'base' => 'https://app.example'], 'layouts/app', ['Footer &lt;form&gt;', 'VIP &lt;b&gt;', 'Double', 'https://app.example/f/' . str_repeat('a', 32)]);
render('forms list (empty)', 'forms/index', ['title' => 'F', 'forms' => [], 'base' => 'https://app.example'], 'layouts/app', ['No forms yet']);
render('form (new)', 'forms/form', ['title' => 'F', 'f' => [], 'id' => null, 'key' => null, 'groups' => [$group], 'base' => 'https://app.example', 'defs' => []], 'layouts/app', ['After you save', 'checked', 'Add a question', 'Extra questions']);
render('form (edit, embed code)', 'forms/form', ['title' => 'F', 'f' => $form, 'id' => 8, 'key' => $form['public_key'], 'groups' => [$group], 'base' => 'https://app.example'], 'layouts/app',
    ['&lt;iframe src=&quot;https://app.example/f/', 'name=&quot;website&quot;', 'Thanks &quot;you&quot;', 'Delete']);
render('public form', 'public/form', ['title' => 'x', 'f' => $form, 'error' => 'Please enter a valid email address.', 'old' => ['email' => 'a"b@x.co', 'first_name' => '', 'last_name' => '']], 'layouts/auth', ['name="website"', 'a&quot;b@x.co', 'valid email']);
render('public confirm button', 'public/confirm', ['title' => 'x', 'token' => 'abc.def'], 'layouts/auth', ['Yes, subscribe me', 'f/confirm/abc.def']);
render('public message', 'public/message', ['title' => 'x', 'heading' => 'Check your email', 'text' => 'We sent <you> an email', 'ok' => true], 'layouts/auth', ['Check your email', 'We sent &lt;you&gt;']);
$rep = ['days' => 30, 'since' => $now, 'totals' => ['sent' => 100, 'opened' => 40, 'clicked' => 10, 'bounced' => 3, 'hard' => 2, 'unsub' => 1],
    'daily' => array_map(static fn($i) => ['date' => '2026-11-' . sprintf('%02d', $i + 1), 'sent' => $i * 3, 'opened' => $i], range(0, 29)),
    'campaigns' => [['id' => 11, 'name' => 'Black <b>', 'status' => 'completed', 'last_sent' => $now, 'sent' => 100, 'opened' => 40, 'clicked' => 10, 'bounced' => 3, 'unsub' => 1]],
    'bounces' => [['email' => 'gone@x.co', 'error_message' => 'Bounced: 550 no such user', 'status' => 'bounced_hard', 'campaign_id' => 11, 'campaign' => 'Black', 'sent_at' => $now]],
    'links' => [['url' => 'https://x.co/?a=1&b=2', 'clicks' => 7, 'campaigns' => 1]],
    'contacts' => ['by_status' => ['subscribed' => 90, 'pending' => 2], 'new' => 12, 'suppressed' => 4], 'replies' => 5];
render('reports', 'reports/index', ['title' => 'R', 'r' => $rep], 'layouts/app', ['Black &lt;b&gt;', '40.0%', 'gone@x.co', 'https://x.co/?a=1&amp;b=2', 'Last 90 days', 'Do-not-email list (4)']);
render('reports (nothing sent)', 'reports/index', ['title' => 'R', 'r' => ['totals' => array_map(static fn() => 0, $rep['totals']), 'campaigns' => [], 'bounces' => [], 'links' => []] + $rep], 'layouts/app', ['Nothing was sent in this period', 'No clicks yet']);
render('suppression list', 'reports/suppression', ['title' => 'S', 'rows' => [['id' => 1, 'email' => 'a@x.co', 'reason' => 'unsubscribed', 'created_at' => $now], ['id' => 2, 'email' => 'b@x.co', 'reason' => 'hard_bounce', 'created_at' => $now]],
    'q' => '', 'reason' => '', 'total' => 2, 'page' => 1, 'pages' => 1], 'layouts/app', ['a@x.co', 'Remove', 'protected']);
\App\Services\Lang::set('de');
render('reports in German', 'reports/index', ['title' => 'R', 'r' => $rep], 'layouts/app', ['Letzte 7 Tage', 'Meistgeklickte Links']);
\App\Services\Lang::set('ru');
render('suppression in Russian', 'reports/suppression', ['title' => 'S', 'rows' => [['id' => 1, 'email' => 'a@x.co', 'reason' => 'unsubscribed', 'created_at' => $now], ['id' => 2, 'email' => 'b@x.co', 'reason' => 'hard_bounce', 'created_at' => $now]],
    'q' => '', 'reason' => '', 'total' => 2, 'page' => 1, 'pages' => 1], 'layouts/app', ['Список исключений', 'Адрес']);
\App\Services\Lang::set('en');

echo "Autoresponders\n";
$ar = ['id' => 4, 'user_id' => 5, 'name' => 'Welcome <series>', 'trigger_group_id' => 3, 'group_name' => 'VIP <b>', 'smtp_account_id' => 2, 'include_existing' => 0, 'is_active' => 1,
    'steps' => 2, 'in_progress' => 7, 'finished' => 3];
render('autoresponders list', 'autoresponders/index', ['title' => 'A', 'items' => [$ar]], 'layouts/app', ['Welcome &lt;series&gt;', 'VIP &lt;b&gt;', 'on']);
render('autoresponders list (empty)', 'autoresponders/index', ['title' => 'A', 'items' => []], 'layouts/app', ['No autoresponders yet']);
$tpls = [['id' => 6, 'name' => 'Welcome <i>', 'subject' => 's', 'category' => null, 'updated_at' => $now]];
render('autoresponder form (new)', 'autoresponders/form', ['title' => 'A', 'a' => [], 'id' => null, 'steps' => [], 'stats' => [], 'progress' => null, 'groups' => [$group], 'smtp' => [$smtp], 'templates' => $tpls],
    'layouts/app', ['Send after joining', 'data-step-template', 'Also start it for people already in the group', 'Welcome &lt;i&gt;']);
render('autoresponder form (edit, with stats)', 'autoresponders/form', ['title' => 'A', 'a' => $ar, 'id' => 4,
    'steps' => [['id' => 1, 'step_order' => 1, 'template_id' => 6, 'delay_hours' => 0, 'campaign_id' => 31], ['id' => 2, 'step_order' => 2, 'template_id' => 6, 'delay_hours' => 48, 'campaign_id' => 32]],
    'stats' => [31 => ['sent' => 10, 'opened' => 4, 'clicked' => 1], 32 => ['sent' => 5, 'opened' => 2, 'clicked' => 0]], 'progress' => ['active' => 7, 'completed' => 3, 'stopped' => 1],
    'groups' => [$group], 'smtp' => [$smtp], 'templates' => $tpls], 'layouts/app', ['10 sent', 'full report', 'campaigns/32', 'Stopped', 'value="48"']);
$autoCamp = ['automation_step_id' => 31] + $camp;
render('campaign report (autoresponder step: no action buttons)', 'campaigns/show', ['title' => 'C', 'c' => $autoCamp, 'stats' => $stats, 'groups' => [], 'acct' => $smtp, 'links' => [], 'recipients' => [$rcpt],
    'filter' => '', 'page' => 1, 'pages' => 1, 'audience' => null], 'layouts/app', ['Part of an autoresponder', 'bob@x.co']);

// ---- Paystack checkout, receipt, admin payments, integrity column
$plan1 = ['id' => 1, 'name' => 'Starter <b>', 'price' => '15000.00', 'max_contacts' => 1000, 'max_emails_month' => 5000, 'duration_days' => 365];
render('buy', 'buy/index', ['title' => 'Buy', 'wide' => true, 'plans' => [$plan1], 'currency' => 'NGN', 'ready' => true, 'picked' => 1], 'layouts/auth', ['Pay with Paystack', 'Starter &lt;b&gt;', '₦15,000', 'On my own domain']);
\App\Services\Lang::set('fr');
render('buy in French', 'buy/index', ['title' => 'Buy', 'wide' => true, 'plans' => [$plan1], 'currency' => 'NGN', 'ready' => true, 'picked' => 1], 'layouts/auth', ['Payer avec Paystack', 'Acheter Temail', 'contacts,']);
\App\Services\Lang::set('en');
\App\Services\Lang::set('de');
render('renew page in German', 'buy/renew_find', ['title' => 'Renew', 'token' => ''], 'layouts/auth', ['Lizenz verlängern', 'Meine Lizenz finden']);
\App\Services\Lang::set('en');
render('buy (not ready)', 'buy/index', ['title' => 'Buy', 'wide' => true, 'plans' => [], 'currency' => 'NGN', 'ready' => false, 'picked' => 0], 'layouts/auth', ['not switched on']);
$pay = ['id' => 1, 'reference' => 'TM-261202-ABCDEF123456', 'buyer_name' => 'Ada <x>', 'email' => 'ada@x.co', 'edition' => 'selfhosted', 'plan_id' => 1, 'access_key' => str_repeat('a', 32), 'discount_minor' => 0, 'currency' => 'NGN', 'amount_minor' => 1500000, 'upgrade_token_id' => null, 'renews_token_id' => null];
render('receipt paid', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => $pay, 'state' => 'paid', 'message' => '', 'token' => 'TM-AAAAA-BBBBB-CCCCC-DDDDD', 'plan' => $plan1, 'receiptUrl' => 'https://temail.com/pay/return/k'], 'layouts/auth', ['TM-AAAAA-BBBBB-CCCCC-DDDDD', 'Payment received', 'Ada &lt;x&gt;']);
render('receipt pending', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => $pay, 'state' => 'pending', 'message' => 'Waiting', 'token' => null, 'plan' => $plan1, 'receiptUrl' => 'x'], 'layouts/auth', ['Confirming your payment']);
render('receipt failed', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => $pay, 'state' => 'failed', 'message' => 'No', 'token' => null, 'plan' => $plan1, 'receiptUrl' => 'x'], 'layouts/auth', ['Payment not completed', 'TM-261202-ABCDEF123456']);
$payRow = $pay + ['plan_name' => 'Starter', 'amount_minor' => 1500000, 'currency' => 'NGN', 'status' => 'paid', 'created_at' => $now, 'token_hint' => 'DDDDD', 'token_status' => 'unused', 'refunded_at' => null, 'token_enc' => 'x', 'renews_token_id' => null, 'upgrade_token_id' => null, 'discount_minor' => 0, 'coupon_id' => null, 'emailed_at' => null];
render('admin payments', 'admin/payments/index', ['title' => 'P', 'rows' => [$payRow], 'status' => '', 'sum' => [['currency' => 'NGN', 'total' => 1500000, 'n' => 1]], 'configured' => true, 'testMode' => true, 'webhook' => 'https://temail.com/api/paystack/webhook', 'currency' => 'NGN'], 'layouts/admin', ['Test mode', 'api/paystack/webhook', '₦15,000', 'Receipt link']);
render('admin payments (refunded)', 'admin/payments/index', ['title' => 'P', 'rows' => [['status' => 'refunded', 'refunded_at' => $now] + $payRow], 'status' => 'refunded', 'sum' => [], 'configured' => true, 'testMode' => false, 'webhook' => 'x', 'currency' => 'NGN'], 'layouts/admin', ['Refunded']);
render('admin payments (empty, not configured)', 'admin/payments/index', ['title' => 'P', 'rows' => [], 'status' => '', 'sum' => [], 'configured' => false, 'testMode' => false, 'webhook' => 'x', 'currency' => 'NGN'], 'layouts/admin', ['Paystack is not set up', 'No payments yet']);

// ---- team, invitations, renewals
$owner = ['id' => 1, 'name' => 'Ada <Owner>', 'email' => 'ada@x.co', 'role' => 'owner', 'owner_id' => null];
$smtpRows = [['id' => 5, 'label' => 'Main SMTP', 'from_email' => 'hi@x.co']];
$boxRows = [['id' => 7, 'label' => 'Support box', 'email' => 'support@x.co']];
render('team', 'team/index', ['title' => 'Team', 'tab' => 'team', 'me' => $owner,
    'members' => [['id' => 9, 'name' => 'Bola <b>', 'email' => 'bola@x.co', 'team_role' => 'viewer', 'status' => 'suspended', 'last_login_at' => null, 'created_at' => $now]],
    'invites' => [['id' => 3, 'name' => 'Chi', 'email' => 'chi@x.co', 'team_role' => 'editor', 'expires_at' => '2026-12-12 10:00:00', 'created_at' => $now]],
    'seats' => ['max' => 5, 'members' => 1, 'pending' => 1], 'smtp' => $smtpRows, 'boxes' => $boxRows,
    'newLink' => ['link' => 'https://x.co/invite/' . str_repeat('a', 40), 'name' => 'Chi', 'email' => 'chi@x.co', 'note' => null]],
    'layouts/app', ['Add a team member', 'Bola &lt;b&gt;', 'Suspended', 'Main SMTP', 'Support box', '2 of 5 seats used', 'invite/' . str_repeat('a', 40), 'Viewer']);
render('team (no seats)', 'team/index', ['title' => 'Team', 'tab' => 'team', 'me' => $owner, 'members' => [], 'invites' => [], 'seats' => ['max' => 1, 'members' => 0, 'pending' => 0], 'smtp' => [], 'boxes' => [], 'newLink' => null], 'layouts/app', ['Your plan has one seat']);
render('team member edit', 'team/edit', ['title' => 'Bola', 'tab' => 'team', 'me' => $owner, 'm' => ['id' => 9, 'name' => 'Bola', 'email' => 'bola@x.co', 'team_role' => 'editor', 'status' => 'active', 'last_login_at' => $now, 'created_at' => $now],
    'smtp' => $smtpRows, 'boxes' => $boxRows, 'access' => ['smtp' => [5], 'mailbox' => []]], 'layouts/app', ['Save changes', 'Suspend', 'Remove from account', 'value="5" id="s5" checked']);
render('invite page', 'team/invite', ['title' => 'Join', 'inv' => ['owner_name' => 'Ada <x>', 'team_role' => 'editor', 'email' => 'chi@x.co', 'name' => 'Chi'], 'token' => str_repeat('a', 40)], 'layouts/auth', ['Ada &lt;x&gt;', 'Create my login', 'Editor']);
render('invite page (expired)', 'team/invite', ['title' => 'Join', 'inv' => null, 'token' => str_repeat('a', 40)], 'layouts/auth', ['no longer valid']);
$tok = ['id' => 4, 'token_hint' => 'ZZZZZ', 'expires_at' => '2027-01-01 00:00:00', 'status' => 'active', 'edition' => 'hosted', 'plan_id' => 1];
$renewPlans = [['id' => 1, 'name' => 'Starter', 'price' => '15000', 'max_contacts' => 1000, 'max_emails_month' => 5000, 'max_team_members' => 3, 'duration_days' => 365]];
render('renew (in app)', 'buy/renew', ['title' => 'Renew', 'wide' => true, 'appLayout' => 'layouts/app', 't' => $tok, 'plan' => $renewPlans[0], 'plans' => $renewPlans, 'canRenew' => true, 'why' => '', 'ready' => true, 'currency' => 'NGN', 'action' => 'license/renew', 'raw' => null, 'name' => 'Ada', 'email' => 'ada@x.co'], 'layouts/app', ['Pay with Paystack', '₦15,000', 'adds 365 days', 'renewing early loses nothing']);
render('renew (public, cannot)', 'buy/renew', ['title' => 'Renew', 'wide' => true, 'appLayout' => 'layouts/auth', 't' => ['status' => 'revoked'] + $tok, 'plan' => $renewPlans[0], 'plans' => $renewPlans, 'canRenew' => false, 'why' => 'This license was cancelled and cannot be renewed. Contact support.', 'ready' => true, 'currency' => 'NGN', 'action' => 'renew/checkout', 'raw' => 'TM-AAAAA-BBBBB-CCCCC-DDDDD', 'name' => '', 'email' => ''], 'layouts/auth', ['cannot be renewed']);
render('renew (public form)', 'buy/renew', ['title' => 'Renew', 'wide' => true, 'appLayout' => 'layouts/auth', 't' => $tok, 'plan' => $renewPlans[0], 'plans' => $renewPlans, 'canRenew' => true, 'why' => '', 'ready' => true, 'currency' => 'NGN', 'action' => 'renew/checkout', 'raw' => 'TM-AAAAA-BBBBB-CCCCC-DDDDD', 'name' => '', 'email' => ''], 'layouts/auth', ['name="token" value="TM-AAAAA-BBBBB-CCCCC-DDDDD"', 'Your name']);
render('renew find', 'buy/renew_find', ['title' => 'Renew', 'wide' => true, 'token' => ''], 'layouts/auth', ['Find my license']);
render('receipt renewed', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => $pay, 'state' => 'paid', 'message' => '', 'token' => null, 'plan' => $plan1, 'receiptUrl' => 'x', 'renewed' => $tok], 'layouts/auth', ['License renewed', '01 Jan 2027', 'Check license now']);
render('receipt attention', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => $pay, 'state' => 'attention', 'message' => 'Payment received, but ...', 'token' => null, 'plan' => $plan1, 'receiptUrl' => 'x', 'renewed' => null], 'layouts/auth', ['We received your payment']);

// ---- two-step sign-in
render('login 2fa', 'auth/mfa', ['title' => 'Two-step sign-in'], 'layouts/auth', ['Enter your code', 'name="code"', 'recovery']);
$me2 = ['id' => 1, 'name' => 'Ada', 'email' => 'ada@x.co', 'role' => 'owner', 'owner_id' => null];
render('security (off)', 'settings/security', ['title' => 'Security', 'tab' => 'security', 'on' => false, 'left' => 0, 'secret' => '', 'uri' => '', 'codes' => null, 'events' => []], 'layouts/app', ['Set up two-step sign-in', 'Off', 'Nothing recorded yet']);
render('security (enrol)', 'settings/security', ['title' => 'Security', 'tab' => 'security', 'on' => false, 'left' => 0, 'secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'uri' => 'otpauth://totp/x?secret=A', 'codes' => null, 'events' => []], 'layouts/app', ['GEZD GNBV', 'Turn on', 'authenticator', '<svg', 'scan this code', 'Cannot scan', 'never sent to another website']);
render('security (enrol, link too long for a QR code: key only)', 'settings/security', ['title' => 'Security', 'tab' => 'security', 'on' => false, 'left' => 0, 'secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'uri' => 'otpauth://totp/' . str_repeat('x', 400), 'codes' => null, 'events' => []], 'layouts/app', ['GEZD GNBV', 'add an account with the key below']);
render('security (on, codes)', 'settings/security', ['title' => 'Security', 'tab' => 'security', 'on' => true, 'left' => 1, 'secret' => '', 'uri' => '', 'codes' => ['abcd-2345', 'wxyz-6789'], 'events' => [['action' => 'auth.login', 'ip_address' => '1.2.3.4', 'created_at' => $now], ['action' => 'auth.login_failed', 'ip_address' => '5.6.7.8', 'created_at' => $now]]], 'layouts/app', ['abcd-2345', 'Save your recovery codes', '1 recovery code(s) left', 'Turn off', 'Recent sign-ins', 'Signed in', 'Wrong password entered', '5.6.7.8', 'Sign out everywhere else']);
\App\Services\Lang::set('fr');
render('security in French', 'settings/security', ['title' => 'Security', 'tab' => 'security', 'on' => true, 'left' => 3, 'secret' => '', 'uri' => '', 'codes' => ['abcd-2345'], 'events' => [['action' => 'auth.login', 'ip_address' => '1.2.3.4', 'created_at' => gmdate('Y-m-d H:i:s')]]], 'layouts/app', ['Connexion en deux étapes', 'Enregistrez vos codes de récupération', 'Il reste 3 code(s)']);
\App\Services\Lang::set('en');

// ---- help
render('help', 'help/index', ['title' => 'Help', 'steps' => \App\Controllers\HelpController::STEPS], 'layouts/app', ['Quick guide', 'Connect your sending account', 'Keep a backup']);
\App\Services\Lang::set('de');
render('de help', 'help/index', ['title' => 'Help', 'steps' => \App\Controllers\HelpController::STEPS], 'layouts/app', ['Kurzanleitung', 'Hilfe']);
\App\Services\Lang::set('en');

// ---- coupons
\App\Services\Lang::set('de');
render('de referral coupons', 'admin/coupons/index', ['title' => 'Coupons', 'currency' => 'NGN', 'plans' => [], 'coupons' => [['id' => 1, 'code' => 'BEN10', 'kind' => 'percent', 'value' => '10.00', 'plan_id' => null, 'plan_name' => null, 'max_uses' => null, 'uses' => 2, 'expires_at' => null, 'is_active' => 1, 'note' => null, 'referrer_name' => 'Ben', 'referrer_email' => null, 'commission_percent' => '10.00', 'revenue_minor' => 5000000]]], 'layouts/admin', ['Empfehlungscode (optional)', 'Empfehler', 'Geschuldet']);
\App\Services\Lang::set('en');
render('admin coupons', 'admin/coupons/index', ['title' => 'Coupons', 'currency' => 'NGN', 'plans' => $renewPlans,
    'coupons' => [['id' => 1, 'code' => 'LAUNCH20', 'kind' => 'percent', 'value' => '20.00', 'plan_id' => null, 'plan_name' => null, 'max_uses' => 10, 'uses' => 3, 'expires_at' => '2026-12-31 23:59:59', 'is_active' => 1, 'note' => 'for <Ada>', 'referrer_name' => 'Ben <B>', 'referrer_email' => 'b@x.co', 'commission_percent' => '10.00', 'revenue_minor' => 5000000],
                  ['id' => 2, 'code' => 'OFF2500', 'kind' => 'fixed', 'value' => '2500.00', 'plan_id' => 1, 'plan_name' => 'Starter', 'max_uses' => null, 'uses' => 0, 'expires_at' => null, 'is_active' => 0, 'note' => null, 'referrer_name' => null, 'referrer_email' => null, 'commission_percent' => null, 'revenue_minor' => 0]]],
    'layouts/app', ['Brought in ₦50,000', 'Owed ₦5,000 (10%)', 'Ben &lt;B&gt;', '?ref=LAUNCH20', 'Referral code (optional)', 'LAUNCH20', '20% off', '3 of 10', '₦2,500 off', 'Disabled', 'for &lt;Ada&gt;', 'Create coupon']);
render('admin coupons (empty)', 'admin/coupons/index', ['title' => 'Coupons', 'currency' => 'NGN', 'plans' => [], 'coupons' => []], 'layouts/admin', ['No coupons yet']);
render('receipt with coupon', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => ['discount_minor' => 300000] + $pay, 'state' => 'paid', 'message' => '', 'token' => null, 'plan' => $plan1, 'receiptUrl' => 'x', 'renewed' => $tok], 'layouts/auth', ['You saved ₦3,000 with your coupon']);

// ---- upgrade
$bigger = ['id' => 2, 'name' => 'Pro', 'price' => '40000', 'max_contacts' => 20000, 'max_emails_month' => 100000, 'max_team_members' => 10, 'duration_days' => 365, 'is_active' => 1];
render('upgrade page', 'buy/upgrade', ['title' => 'Upgrade', 'wide' => true, 't' => $tok, 'plan' => $renewPlans[0], 'options' => [['plan' => $bigger, 'minor' => 1234500]], 'days' => 40, 'why' => '', 'ready' => true, 'currency' => 'NGN'], 'layouts/app', ['Pay ₦12,345', 'Pro', '40 days left', 'pay only the difference']);
render('upgrade page (none)', 'buy/upgrade', ['title' => 'Upgrade', 'wide' => true, 't' => $tok, 'plan' => $renewPlans[0], 'options' => [], 'days' => 3, 'why' => 'Choose a bigger plan than your current one.', 'ready' => true, 'currency' => 'NGN'], 'layouts/app', ['Choose a bigger plan']);
render('receipt upgraded', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => ['upgrade_token_id' => 4, 'edition' => 'hosted'] + $pay, 'state' => 'paid', 'message' => '', 'token' => null, 'plan' => $bigger, 'receiptUrl' => 'x', 'renewed' => $tok], 'layouts/auth', ['Plan upgraded', 'still ends on', '01 Jan 2027']);

// ---- usage warnings on the dashboard
$planSmall = ['name' => 'Tiny', 'max_contacts' => 10, 'max_emails_month' => 100, 'max_smtp_accounts' => 1, 'max_team_members' => 1];
$licSmall = ['plan' => $planSmall] + $lic;
render('dashboard (near limit)', 'dashboard/index', ['title' => 'D', 'user' => $user, 'lic' => $licSmall, 'upgradeUrl' => 'https://x.co/license/upgrade', 'counts' => ['contacts' => 5, 'campaigns' => 2, 'sent' => 85, 'queued' => 0]], 'layouts/app', ['You have used 85 of 100 emails', '85%', 'Upgrade plan', 'license/upgrade']);
render('dashboard (at limit)', 'dashboard/index', ['title' => 'D', 'user' => $user, 'lic' => $licSmall, 'upgradeUrl' => 'https://x.co/license', 'counts' => ['contacts' => 10, 'campaigns' => 2, 'sent' => 100, 'queued' => 0]], 'layouts/app', ['reached your plan', 'See your plan', 'alert-danger']);

// ---- platform status
render('admin status', 'admin/status/index', ['title' => 'S', 'rows' => [['group' => 'Scheduled jobs', 'label' => 'Sending (send_queue)', 'status' => 'fail', 'detail' => 'Has never run <x>.'], ['group' => 'Money', 'label' => 'Paystack', 'status' => 'ok', 'detail' => 'Live key configured.']], 'summary' => ['ok' => 1, 'warn' => 0, 'fail' => 1],
    'errors' => [['job' => 'fetch_mail', 'started_at' => $now, 'errors' => 2, 'note' => 'mailboxes 3 <b>']]], 'layouts/app', ['Platform status', '1 thing(s) need fixing now', 'Has never run &lt;x&gt;.', 'Live key configured.', 'fetch_mail', 'mailboxes 3 &lt;b&gt;']);
render('admin status (clean)', 'admin/status/index', ['title' => 'S', 'rows' => [], 'summary' => ['ok' => 0, 'warn' => 0, 'fail' => 0], 'errors' => []], 'layouts/admin', ['Everything looks healthy', 'None recorded']);

// ---- A/B subject test
$abRes = \App\Services\AbTest::compare(['a' => ['sent' => 500, 'opened' => 200, 'clicked' => 40], 'b' => ['sent' => 500, 'opened' => 140, 'clicked' => 20]]);
render('campaign report (A/B)', 'campaigns/show', ['title' => 'C', 'c' => ['subject_b' => 'Big <news>'] + $camp, 'stats' => $stats, 'groups' => [], 'acct' => $smtp, 'links' => [], 'attachments' => [], 'recipients' => [], 'filter' => '', 'page' => 1, 'pages' => 1, 'audience' => null, 'ab' => $abRes],
    'layouts/app', ['A/B test', 'Big &lt;news&gt;', 'Ahead', '40.0%', '28.0%', 'unlikely to be luck']);
render('campaign form (A/B)', 'campaigns/form', ['title' => 'C', 'c' => ['status' => 'draft', 'subject_b' => 'Second <one>'] + $camp, 'groups' => [$group], 'smtp' => [$smtp], 'templates' => [$tpl], 'selected' => [], 'tz' => 'Africa/Lagos', 'localTime' => '', 'untilDate' => '', 'attachments' => [], 'copyFrom' => 0], 'layouts/app', ['Subject B', 'Second &lt;one&gt;']);

// ---- forgot / reset password
render('forgot password', 'auth/forgot', ['title' => 'F', 'sent' => false], 'layouts/auth', ['Forgot your password?', 'Send the link', 'name="email"']);
render('forgot password (sent)', 'auth/forgot', ['title' => 'F', 'sent' => true], 'layouts/auth', ['If an account uses that email address', '60 minutes']);
render('reset password', 'auth/reset', ['title' => 'R', 'valid' => true, 'token' => str_repeat('a', 64), 'twoStep' => true], 'layouts/auth', ['Choose a new password', 'reset-password/' . str_repeat('a', 64), 'Two-step sign-in stays on']);
render('reset password (bad link)', 'auth/reset', ['title' => 'R', 'valid' => false, 'token' => 'x', 'twoStep' => false], 'layouts/auth', ['no longer works', 'Get a new link']);

// ---- onboarding checklist
$obSteps = \App\Services\Onboarding::steps(['smtp_verified' => 1, 'contacts' => 0, 'campaigns' => 0, 'sent' => 0, 'cron_seen' => false]);
render('dashboard (get started)', 'dashboard/index', ['title' => 'D', 'user' => $user, 'lic' => $lic, 'upgradeUrl' => 'x', 'counts' => ['contacts' => 0, 'campaigns' => 0, 'sent' => 0, 'queued' => 0], 'onboarding' => ['steps' => $obSteps] + \App\Services\Onboarding::progress($obSteps)],
    'layouts/app', ['Get started', '1 of 5 done', 'Add your contacts', 'Do this next', 'text-decoration-line-through']);

// ---- backup
render('backup', 'settings/backup', ['title' => 'Backup', 'tab' => 'backup', 'zip' => true, 'counts' => ['contacts' => 1234, 'groups' => 3, 'templates' => 5, 'campaigns' => 9]], 'layouts/app', ['Download everything (ZIP)', '(1,234)', 'Restore templates', 'enctype="multipart/form-data"', 'settings/backup/download/contacts']);
render('backup (no zip)', 'settings/backup', ['title' => 'Backup', 'tab' => 'backup', 'zip' => false, 'counts' => ['contacts' => 0, 'groups' => 0, 'templates' => 0, 'campaigns' => 0]], 'layouts/app', ['no ZIP support']);

// ---- webhooks
$hook = ['id' => 1, 'label' => 'CRM', 'url' => 'https://example.com/h', 'events' => 'open,unsubscribe', 'is_active' => 1, 'failures' => 2, 'last_error' => 'Connection refused', 'last_success_at' => null, 'last_status' => null];
render('webhooks', 'settings/webhooks', ['title' => 'Settings', 'tab' => 'webhooks', 'hooks' => [$hook, ['is_active' => 0, 'last_success_at' => '2026-12-08 10:00:00'] + $hook], 'newSecret' => 'whsec_abc', 'max' => 5], 'layouts/app', ['whsec_abc', 'CRM', 'Email opened, Unsubscribed', 'Connection refused', 'Send test', 'X-Temail-Signature']);
render('webhooks (empty)', 'settings/webhooks', ['title' => 'Settings', 'tab' => 'webhooks', 'hooks' => [], 'newSecret' => null, 'max' => 5], 'layouts/app', ['No webhooks yet']);
\App\Services\Lang::set('de');
render('webhooks in German', 'settings/webhooks', ['title' => 'Settings', 'tab' => 'webhooks', 'hooks' => [], 'newSecret' => null, 'max' => 5], 'layouts/app', ['Webhook hinzufügen', 'Noch keine Webhooks.']);
\App\Services\Lang::set('es');
render('api keys in Spanish', 'settings/api', ['title' => 'S', 'tab' => 'api', 'keys' => [], 'newKey' => null, 'base' => 'https://x.test', 'max' => 5], 'layouts/app', ['Crear una clave', 'Uso de la API']);
\App\Services\Lang::set('en');

render('campaign report (direct message: no edit or duplicate)', 'campaigns/show', ['title' => 'C', 'c' => ['kind' => 'direct', 'status' => 'scheduled', 'total_recipients' => 1, 'last_error' => null] + $camp, 'stats' => ['total' => 1] + $stats, 'groups' => [],
    'acct' => $smtp, 'links' => [], 'recipients' => [], 'filter' => '', 'page' => 1, 'pages' => 1, 'audience' => null, 'attachments' => []], 'layouts/app', ['New message', 'Cancel']);

// ---- compose, schedule, calendar
$sm = [['id' => 1, 'from_name' => 'Ada <Co>', 'from_email' => 'ada@x.co']];
render('compose', 'compose/index', ['title' => 'Compose', 'smtp' => $sm, 'tz' => 'Africa/Lagos', 'localTime' => '', 'prefill' => ['to' => 'bob@x.co'], 'recent' => [['id' => 4, 'name' => 'To bob@x.co: Hi', 'status' => 'completed', 'scheduled_at' => '2026-12-08 10:00:00', 'started_at' => null, 'total_recipients' => 1]]],
    'layouts/app', ['bob@x.co', 'Ada &lt;Co&gt;', 'Send now', 'Schedule for later', 'enctype="multipart/form-data"', 'Recent messages', 'campaigns/4', 'no unsubscribe footer', 'href="' . url('schedule') . '"', 'href="' . url('calendar') . '"']);
render('compose (no sender)', 'compose/index', ['title' => 'Compose', 'smtp' => [], 'tz' => 'UTC', 'localTime' => '2026-12-10T09:00', 'prefill' => ['mode' => 'later'], 'recent' => []], 'layouts/app', ['You need a sending account', 'disabled', 'Messages you send from here', '2026-12-10T09:00']);
$sc = ['id' => 7, 'name' => 'Offer <b>', 'kind' => 'bulk', 'status' => 'scheduled', 'scheduled_at' => '2026-12-09 08:00:00', 'started_at' => null, 'completed_at' => null, 'timezone' => 'UTC', 'repeat_rule' => 'weekly', 'total_recipients' => 120, 'last_error' => null];
render('schedule', 'schedule/index', ['title' => 'Schedule', 'tz' => 'Africa/Lagos', 'byDay' => ['2026-12-09' => [$sc, ['id' => 8, 'kind' => 'direct', 'name' => 'To a@b.co: Hi'] + $sc]], 'today' => '2026-12-08', 'active' => [['status' => 'sending'] + $sc], 'recent' => [['status' => 'completed', 'completed_at' => '2026-12-01 10:00:00'] + $sc], 'drafts' => 2, 'overdue' => 1, 'overdueBefore' => ''],
    'layouts/app', ['Tomorrow', 'Offer &lt;b&gt;', 'Message', 'weekly', 'Sending now', 'Recently finished', 'Setup check', '2 drafts', '09:00']);
render('schedule (empty)', 'schedule/index', ['title' => 'Schedule', 'tz' => 'UTC', 'byDay' => [], 'today' => '2026-12-08', 'active' => [], 'recent' => [], 'drafts' => 0, 'overdue' => 0, 'overdueBefore' => ''], 'layouts/app', ['Nothing is scheduled']);
render('calendar', 'calendar/index', ['title' => 'Calendar', 'year' => 2026, 'month' => 12, 'weeks' => \App\Services\CalendarRules::grid(2026, 12), 'today' => '2026-12-08', 'prev' => '2026-11', 'next' => '2027-01', 'tz' => 'Africa/Lagos', 'thisMonth' => '2026-12',
    'days' => ['2026-12-09' => [['id' => 7, 'name' => 'Offer <b>', 'kind' => 'bulk', 'status' => 'scheduled', 'time' => '09:00', 'projected' => false, 'sort' => '09:000'], ['id' => 7, 'name' => 'Offer <b>', 'kind' => 'bulk', 'status' => 'scheduled', 'time' => '10:00', 'projected' => true, 'sort' => '10:001']]]],
    'layouts/app', ['December 2026', 'Offer &lt;b&gt;', 'calendar?month=2027-01', 'compose?date=2026-12-10', 'campaigns/create?date=2026-12-10', 'proj', 'This month, in order', 'repeat']);
render('calendar (other month, empty)', 'calendar/index', ['title' => 'Calendar', 'year' => 2027, 'month' => 2, 'weeks' => \App\Services\CalendarRules::grid(2027, 2), 'today' => '2026-12-08', 'prev' => '2027-01', 'next' => '2027-03', 'tz' => 'UTC', 'thisMonth' => '2026-12', 'days' => []], 'layouts/app', ['February 2027', 'Nothing sent or planned this month', 'href="' ]);
\App\Services\Lang::set('es');
render('autoresponders in Spanish', 'autoresponders/index', ['title' => 'A', 'items' => []], 'layouts/app', ['Aún no hay autorespuestas.', 'Nueva autorespuesta']);
\App\Services\Lang::set('de');
render('schedule in German', 'schedule/index', ['title' => 'Schedule', 'tz' => 'UTC', 'byDay' => [], 'today' => '2026-12-08', 'active' => [], 'recent' => [], 'drafts' => 0, 'overdue' => 0, 'overdueBefore' => ''], 'layouts/app', ['Demnächst', 'Nichts geplant.']);
\App\Services\Lang::set('fr');
render('calendar in French', 'calendar/index', ['title' => 'Calendar', 'year' => 2027, 'month' => 2, 'weeks' => \App\Services\CalendarRules::grid(2027, 2), 'today' => '2026-12-08', 'prev' => '2027-01', 'next' => '2027-03', 'tz' => 'UTC', 'thisMonth' => '2026-12', 'days' => []], 'layouts/app', ['Mois précédent', 'Lun', 'Rien d’envoyé ni de planifié ce mois-ci.']);
\App\Services\Lang::set('en');

// ---- Part 32: plan lengths, form questions, company, releases
$yr = \App\Services\PlanTerms::options($plan1, [['days' => 30, 'price' => '2000.00']]);
render('buy (choose a length)', 'buy/index', ['title' => 'Buy', 'wide' => true, 'plans' => [$plan1], 'lengths' => [(int) $plan1['id'] => $yr], 'currency' => 'NGN', 'ready' => true, 'picked' => 1], 'layouts/auth', ['name="term[' . (int) $plan1['id'] . ']"', '1 month: ₦2,000', '1 year: ₦15,000', 'pick 1 of 2 lengths']);
$qs = [['key' => 'role', 'label' => 'Your <role>', 'type' => 'select', 'required' => true, 'options' => ['Owner', 'Staff']], ['key' => 'city', 'label' => 'City', 'type' => 'text', 'required' => false, 'options' => []]];
render('form (edit, with questions)', 'forms/form', ['title' => 'F', 'f' => $form, 'id' => 8, 'key' => $form['public_key'], 'groups' => [$group], 'base' => 'https://app.example', 'defs' => $qs], 'layouts/app', ['Your &lt;role&gt;', 'fields[1][label]', 'name=&quot;x_role&quot; required', 'name=&quot;x_city&quot;', 'fields[0][key]']);
render('public form (questions)', 'public/form', ['title' => 'x', 'f' => $form, 'error' => null, 'old' => ['x_city' => 'La"gos'], 'defs' => $qs], 'layouts/auth', ['name="x_role" required', 'La&quot;gos', '>Owner</option>', 'Your &lt;role&gt;']);
render('receipt with download', 'buy/receipt', ['title' => 'R', 'wide' => true, 'p' => ['term_days' => 365] + $pay, 'state' => 'paid', 'message' => '', 'token' => 'TM-AAAAA-BBBBB-CCCCC-DDDDD', 'plan' => $plan1, 'receiptUrl' => 'x'], 'layouts/auth', ['Download Temail', 'pay/download/' . str_repeat('a', 32), '1 year', 'public</code> folder']);
$rel = ['id' => 2, 'version' => '1.0.0', 'notes' => 'First <b>', 'size_bytes' => 5242880, 'sha256' => str_repeat('ab', 32), 'is_current' => 1, 'created_at' => '2026-12-17 10:00:00'];
render('admin releases', 'admin/releases/index', ['title' => 'Releases', 'releases' => [$rel, ['id' => 1, 'version' => '0.9.0', 'is_current' => 0] + $rel], 'maxUpload' => '64M'], 'layouts/admin', ['Buyers get this', 'First &lt;b&gt;', '5.0 MB', 'Make current', 'enctype="multipart/form-data"', '7-day download link']);
render('admin releases (empty)', 'admin/releases/index', ['title' => 'Releases', 'releases' => [], 'maxUpload' => '2M'], 'layouts/admin', ['cannot download Temail']);

// ---- Part 33: staff
$srow = ['id' => 2, 'name' => 'Ife <b>', 'email' => 'ife@temail.com', 'status' => 'active', 'last_login_at' => $now, 'has_2fa' => 1, 'must_change_password' => 1, 'role_id' => 2, 'role_name' => 'Finance', 'is_founder' => 0];
$roleRows = [['id' => 1, 'name' => 'Founder', 'permissions' => '["*"]', 'is_founder' => 1, 'members' => 1], ['id' => 2, 'name' => 'Finance', 'permissions' => '["payments","refunds"]', 'is_founder' => 0, 'members' => 1], ['id' => 3, 'name' => 'Empty', 'permissions' => '[]', 'is_founder' => 0, 'members' => 0]];
$logRows = [['staff_name' => 'Ife <b>', 'action' => 'staff.create', 'detail' => 'x@y.co as Finance', 'created_at' => $now, 'ip_address' => '1.2.3.4']];
render('staff sign-in', 'admin/auth/login', ['title' => 'Staff sign-in'], 'layouts/auth', ['Staff sign-in', 'action="/admin/login"', 'type="password"']);
render('staff 2-step', 'admin/auth/mfa', ['title' => 'x'], 'layouts/auth', ['admin/login/2fa', 'name="code"']);
render('admin home (founder)', 'admin/home', ['title' => 'Overview', 'me' => $staffMe, 'cards' => [['Customer accounts', 4, 'admin/users']]], 'layouts/admin', ['Hello, Founder', 'Customer accounts', 'Staff and roles', 'Activity log', 'Founder', 'admin/logout']);
$finance = ['role_name' => 'Finance', 'perms' => ['payments', 'refunds']] + $staffMe;
$sref->getProperty('staff')->setValue(null, $finance);
render('admin menu follows the role', 'admin/home', ['title' => 'Overview', 'me' => $finance, 'cards' => []], 'layouts/admin', ['Payments', 'Your role has no dashboard numbers']);
$html = View::render('admin/home', ['title' => 'Overview', 'me' => $finance, 'cards' => []], 'layouts/admin');
if (str_contains($html, 'Staff and roles') || str_contains($html, 'License tokens') || str_contains($html, 'Releases')) { $fail++; echo "  FAIL finance menu shows pages it cannot open\n"; } else { echo "  ok   finance menu hides pages it cannot open\n"; }
$sref->getProperty('staff')->setValue(null, $staffMe);
render('staff page', 'admin/staff/index', ['title' => 'Staff', 'me' => $staffMe, 'staff' => [$srow, ['id' => 1, 'role_name' => 'Founder', 'is_founder' => 1, 'has_2fa' => 1, 'must_change_password' => 0, 'status' => 'active', 'last_login_at' => null, 'name' => 'Founder One', 'email' => 'f@temail.com', 'role_id' => 1]], 'roles' => $roleRows, 'perms' => \App\Services\StaffRules::PERMISSIONS, 'recent' => $logRows, 'created' => ['email' => 'ife@temail.com', 'password' => 'abcd1234-efgh5678z']],
    'layouts/admin', ['Ife &lt;b&gt;', 'Must change password', 'abcd1234-efgh5678z', 'Reset password', 'Reset 2-step', 'This role is locked', 'Everything', 'name="perms[]"', 'value="refunds" id="r2_refunds" checked', 'admin/roles/3/delete', 'New role']);
render('audit page', 'admin/audit/index', ['title' => 'Log', 'rows' => $logRows, 'staff' => [$srow], 'who' => 0], 'layouts/admin', ['staff.create', 'Ife &lt;b&gt;', '1.2.3.4']);
render('staff security (needs 2-step)', 'admin/security/index', ['title' => 'S', 's' => ['must_change_password' => 1] + $staffMe, 'on' => false, 'left' => 0, 'secret' => '', 'uri' => '', 'codes' => null], 'layouts/admin', ['Required', 'Set up two-step sign-in', 'Choose your own now', 'admin/security/password']);
render('staff security (setup)', 'admin/security/index', ['title' => 'S', 's' => $staffMe, 'on' => false, 'left' => 0, 'secret' => 'JBSWY3DPEHPK3PXP', 'uri' => 'otpauth://totp/x?secret=JBSWY3DPEHPK3PXP', 'codes' => null], 'layouts/admin', ['<svg', 'JBSW Y3DP', 'Turn on']);
render('staff security (on, with codes)', 'admin/security/index', ['title' => 'S', 's' => $staffMe, 'on' => true, 'left' => 7, 'secret' => '', 'uri' => '', 'codes' => ['AAAA-BBBB']], 'layouts/admin', ['AAAA-BBBB', '7 recovery code(s) left', 'Staff cannot turn this off']);

\App\Services\Lang::set('de');
render('admin menu and messages in German', 'admin/messages/index', ['title' => 'Nachrichten', 'rows' => [$mrow], 'counts' => ['new' => 1, 'answered' => 0, 'closed' => 0], 'status' => ''], 'layouts/admin', ['lang="de"', 'Kunden', 'Zahlungen', 'Aktivitätsprotokoll', 'Eingegangen', 'Beantwortet']);
\App\Services\Lang::set('ar');
render('admin security in Arabic', 'admin/security/index', ['title' => 'S', 's' => $staffMe, 'on' => true, 'left' => 7, 'secret' => '', 'uri' => '', 'codes' => null], 'layouts/admin', ['dir="rtl"', 'bootstrap.rtl.min.css', 'تسجيل الخروج من كل مكان']);
\App\Services\Lang::set('fr');
render('staff sign-in in French', 'admin/auth/login', ['title' => 'x'], 'layouts/auth', ['Connexion du personnel', 'Mot de passe']);
\App\Services\Lang::set('es');
render('admin home in Spanish', 'admin/home', ['title' => 'Resumen', 'me' => $staffMe, 'cards' => [['Customer accounts', 4, 'admin/users']]], 'layouts/admin', ['Cuentas de clientes']);
\App\Services\Lang::set('en');

$tokRow = ['id' => 1, 'token_hint' => 'ABCDE', 'plan_name' => 'Starter', 'issued_to' => 'Bob', 'holder_email' => 'b@x.co', 'grant_type' => 'paid', 'status' => 'active', 'domains' => 'a.com', 'active_domains' => 1, 'max_activations' => 1, 'expires_at' => $now];
\App\Services\Lang::set('es');
render('admin tokens in Spanish', 'admin/tokens/index', ['title' => 'T', 'tokens' => [$tokRow], 'newTokens' => [], 'status' => '', 'search' => '', 'counts' => ['active' => 1]], 'layouts/admin', ['Tokens de licencia', 'Generar tokens', 'Emitido a', 'Gestionar', 'Suspender']);
\App\Services\Lang::set('fr');
render('admin token create in French', 'admin/tokens/create', ['title' => 'G', 'plans' => [$plan]], 'layouts/admin', ['Générer des jetons', 'Accordé (gratuit)', 'Combien de jetons']);
\App\Services\Lang::set('de');
render('admin payments in German', 'admin/payments/index', ['title' => 'P', 'rows' => [], 'status' => '', 'sum' => [['currency' => 'NGN', 'total' => 1500000, 'n' => 2]], 'configured' => false, 'testMode' => false, 'webhook' => 'x', 'currency' => 'NGN'], 'layouts/admin', ['Zahlungen', 'Paystack ist nicht eingerichtet', '2 bezahlte Bestellung(en)', 'Noch keine Zahlungen']);
\App\Services\Lang::set('en');

\App\Services\Lang::set('de');
render('admin plans in German', 'admin/plans/index', ['title' => 'P', 'plans' => [$plan], 'terms' => []], 'layouts/admin', ['Neuer Tarif', 'Weitere Laufzeiten und ihre Preise', 'Laufzeit hinzufügen']);
\App\Services\Lang::set('ru');
render('admin coupons in Russian', 'admin/coupons/index', ['title' => 'Купоны', 'currency' => 'NGN', 'plans' => [],
    'coupons' => [['id' => 1, 'code' => 'LAUNCH20', 'kind' => 'percent', 'value' => '20.00', 'plan_id' => null, 'plan_name' => null, 'max_uses' => 10, 'uses' => 3, 'expires_at' => '2026-12-31 23:59:59', 'is_active' => 0, 'note' => null]]], 'layouts/admin', ['Скидка', '3 из 10', 'Отключён', 'Любой тариф', 'Создать купон', '31 дек.']);
\App\Services\Lang::set('ja');
render('admin releases in Japanese', 'admin/releases/index', ['title' => 'R', 'releases' => [$rel], 'maxUpload' => '64M'], 'layouts/admin', ['購入者にはこれが配布されます', '新しいバージョンをアップロード', '7日間のダウンロードリンクを作成']);
\App\Services\Lang::set('en');

// ---- vendor admin: installations, staff, status in German
\App\Services\Lang::set('de');
render('de admin installations', 'admin/installations/index', ['title' => 'I', 'rows' => [], 'counts' => [], 'q' => '', 'state' => '', 'strict' => true], 'layouts/admin', ['Strenger Modus: an', 'Noch keine Installationen', 'selbst gehostete Kopien']);
render('de admin status', 'admin/status/index', ['title' => 'S', 'rows' => [['group' => 'G', 'status' => 'warn', 'label' => 'L', 'detail' => 'D']], 'summary' => ['fail' => 0, 'warn' => 2], 'errors' => []], 'layouts/admin', ['2 Punkt(e) sollten Sie ansehen.', 'Keine erfasst.']);
\App\Services\Lang::set('en');

// ---- license and installer pages in German
\App\Services\Lang::set('de');
$licU = ['id' => 1, 'owner_id' => null];
render('de license active', 'license/index', ['title' => 'L', 'lic' => ['admin' => false, 'valid' => true, 'domain' => 'mail.example.com', 'plan' => ['name' => 'Pro'], 'token' => ['token_hint' => 'ABCD', 'expires_at' => '2027-03-01 00:00:00'], 'days_left' => 5, 'reason' => ''], 'user' => $licU, 'selfHosted' => false, 'lastCheck' => null, 'lastError' => null, 'renewUrl' => '/license/renew', 'renewToken' => null], 'layouts/app', ['Lizenz aktiv', 'noch 5 Tag(e)', 'Lizenz verlängern', 'Lizenz verlängern oder ersetzen']);
render('de license invalid', 'license/index', ['title' => 'L', 'lic' => ['admin' => false, 'valid' => false, 'domain' => 'x.com', 'plan' => null, 'token' => null, 'days_left' => null, 'reason' => t('This token has expired.')], 'user' => $licU, 'selfHosted' => true, 'lastCheck' => null, 'lastError' => null, 'renewUrl' => '', 'renewToken' => null], 'layouts/app', ['Lizenz ungültig', 'Dieses Token ist abgelaufen.', 'Lizenz jetzt prüfen']);
render('de install', 'install/index', ['title' => 'I', 'checks' => [['label' => t('mysqli extension'), 'ok' => true, 'required' => true]], 'host' => 'x.com', 'selfHosted' => true], 'layouts/auth', ['mysqli-Erweiterung', 'Datenbankname', 'Erkannte Domain']);
\App\Services\Lang::set('en');

// ---- error page in German
\App\Services\Lang::set('de');
render('de error page', 'errors/error', ['title' => 'Page not found', 'code' => 404, 'message' => 'Template not found.'], 'layouts/auth', ['Seite nicht gefunden', 'Vorlage nicht gefunden.', 'Zur Startseite']);
\App\Services\Lang::set('en');

// ---- campaign comparison in German
\App\Services\Lang::set('de');
$cmpRows = \App\Services\CampaignAnalytics::compare([
    ['id' => 1, 'name' => 'Alpha', 'subject' => 'S1', 'started_at' => '2027-01-01 10:00:00', 'sent' => 100, 'opened' => 40, 'clicked' => 10, 'bounced' => 5, 'unsub' => 2],
    ['id' => 2, 'name' => 'Beta', 'subject' => 'S2', 'started_at' => '2027-01-02 10:00:00', 'sent' => 200, 'opened' => 60, 'clicked' => 30, 'bounced' => 2, 'unsub' => 1],
]);
render('de compare', 'reports/compare', ['title' => 'C', 'ids' => [1, 2], 'cmp' => $cmpRows, 'choices' => [['id' => 1, 'name' => 'Alpha', 'started_at' => '2027-01-01 10:00:00', 'status' => 'completed']], 'tooFew' => false], 'layouts/app', ['Kampagnen vergleichen', 'Beste', 'Alpha', 'Beta', 'Zurück zu den Berichten']);
\App\Services\Lang::set('en');

// ---- segments in German
\App\Services\Lang::set('de');
$segRow = ['id' => 5, 'name' => 'Aktive', 'match_type' => 'all', 'conditions' => [['type' => 'opened', 'value' => 30], ['type' => 'in_group', 'value' => 3]]];
render('de segments list', 'segments/index', ['title' => 'S', 'segments' => [$segRow], 'names' => [3 => 'VIP'], 'used' => [5 => 2]], 'layouts/app', ['Segmente', 'Hat eine in den letzten 30 Tagen gesendete E-Mail geöffnet', 'Ist auch in der Gruppe: VIP', 'Alle Bedingungen', 'Verwendet von 2 noch nicht gesendeten Kampagne(n).']);
render('de segments form', 'segments/form', ['title' => 'S', 's' => $segRow, 'groups' => [['id' => 3, 'name' => 'VIP']], 'old' => []], 'layouts/app', ['Segment bearbeiten', 'Bedingung wählen', 'Passende Kontakte zählen', 'Hat eine in den letzten N Tagen gesendete E-Mail geöffnet']);
\App\Services\Lang::set('en');

echo $fail === 0 ? "\nAll views render cleanly\n" : "\n{$fail} view(s) FAILED\n";
exit($fail === 0 ? 0 : 1);

