# TEmailBox (working name)

Bulk email platform: PHP 8.2+, MySQL (mysqli), Bootstrap 5, plain MVC (no framework).

**Built so far (modules 1-4):** MVC core, installer, login/register, token licensing bound to a domain, vendor admin (tokens, users, plans),
settings (profile, SMTP sending accounts with test email, receiving mailboxes), contacts & groups (CRUD, bulk actions, CSV import/export, suppression).
**Next:** templates, campaigns & scheduling (cron), tracking/bounces, inbox.

## Settings, contacts and mail engine (added in part 2)

- **SMTP accounts** (Settings → Sending): host/port/encryption/login, daily and hourly limits, default sender, **Send test** button
  (shows the server's real reply). Passwords are stored encrypted (AES-256-GCM, key = `APP_KEY` in `.env`;
  do not change that key after saving accounts or the saved passwords become unreadable).
- **Mailboxes** (Settings → Receiving): IMAP login test works now; syncing mail into the inbox arrives with the inbox module.
  Uses a built-in IMAP client, so the PHP `imap` extension is not required (it was removed from PHP core in 8.4).
- **Safety:** SMTP/IMAP hosts that resolve to private or loopback addresses are refused (stops the server being pointed at your internal network).
  For local development only, set `'allow_private_hosts' => true` in `config/config.php`. Set `'smtp_verify_peer' => false` only if a
  provider uses a self-signed certificate.
- **Contacts:** search, filter by status/group, sort, bulk add/remove group, unsubscribe/resubscribe, delete. Custom fields are
  `key=value` lines and become merge tags (`{{city}}`) in templates.
- **CSV import:** needs an `email` header; `first_name`, `last_name`, `phone`, `company` are recognised, any other column becomes a custom field.
  Duplicates and invalid emails are skipped and counted. Anyone who previously unsubscribed or bounced is imported as not-emailable, so importing never re-subscribes anyone.
- **Plan limits** (contacts, SMTP accounts) are enforced. Team members work inside their owner's data but cannot change SMTP/mailbox settings.

## Templates and campaigns (added in part 3)

- **Templates**: HTML editor with live preview, merge tags (`{{first_name}}`, `{{first_name|friend}}`, custom fields) and four starter layouts.
- **Campaigns**: pick template, groups and sending account; save as draft, send as soon as possible, or schedule (your time zone, stored as UTC); optional repeat daily/weekly/monthly.
- **Sending runs from cron, every minute**, otherwise nothing is ever sent:

```
* * * * * /usr/bin/php /full/path/to/temailbox/cron/send_queue.php >> /dev/null 2>&1
```

- Throttling per campaign (emails per run, pause between emails) plus per-account hourly/daily limits and the plan's monthly limit.
- Failed sends retry after 5, 15 and 60 minutes (3 attempts). Bad addresses are suppressed; a wrong SMTP password pauses the campaign.
- **Tracking and unsubscribe**: open pixel, click redirect and a one-click unsubscribe link (also sent as `List-Unsubscribe` headers). These need the correct `base_url`, which the installer takes from the domain you install on. Public routes: `/t/o/..`, `/t/c/..`, `/u/..`.
- **Existing installs**: run `database/migrations/003_campaign_last_error.sql` once.
- Status meanings: *Sent* = the receiving server accepted it; *Delivered* = confirmed by an open or click; *Bounced* = a failure report came back (see part 4).

## Inbox and bounces (added in part 4)

- **Second cron job** (receiving mail). Every 5 minutes is enough; the inbox also has a "Check mail" button:

```
*/5 * * * * /usr/bin/php /full/path/to/temailbox/cron/fetch_mail.php >> /dev/null 2>&1
```

- Add a mailbox under **Settings → Mailboxes** (IMAP). It is read-only on the server: nothing is deleted or marked read there. The first sync imports the latest 50 messages, later syncs only new ones.
- **Bounce detection**: failure reports (standard delivery-status reports and old-style text bounces) are matched to the campaign recipient by Message-ID. A hard bounce marks the recipient and contact as bounced and adds the address to the suppression list. Soft bounces (mailbox full, blocked as spam, temporary) are recorded, and the third soft bounce for one address counts as hard. Out-of-office replies are ignored. For this to work, set the mailbox of your **sending address** to "Inbox and bounce notices".
- **Inbox**: folders, star, search, bulk actions, conversation threads, replies from the right sending account, and replies to a campaign are flagged. Received HTML is shown in a locked-down sandbox; remote images are blocked until you click "Show images".
- **Not included yet**: downloading attachments (they are listed as "had attachments"), POP3 (IMAP only), and sending with attachments from the inbox.
- **Existing installs**: run `database/migrations/004_inbox.sql` once.

## Sign-up forms, reports and the do-not-email list (added in part 5)

- **Forms** (menu: Forms): create a form, choose the group new subscribers join, and share the hosted link, an iframe, or a plain HTML form. The public pages live at `/f/{key}` and need no login.
- **Double opt-in** (on by default): the person gets an email through your *default sending account* and is only subscribed after clicking the link (links expire after 7 days). Until then the contact shows as *Pending* and is never emailed. Add at least one sending account and make sure `base_url` is right, otherwise confirmation emails cannot be sent (failures are written to the activity log as `form.confirm_failed`).
- **Abuse protection**: hidden honeypot field, 8 submissions per IP per 10 minutes, one confirmation email per address per 10 minutes, identical answers whether or not an address already exists, bounced/complained/blocked addresses silently ignored, and anyone who unsubscribed can only return through a confirmation link.
- **Reports**: totals, per-day chart, per-campaign table, clicked links, recent bounces and contact counts for the last 7, 30 or 90 days.
- **Do-not-email list** (Reports → Do-not-email list): search, block addresses by hand, and remove unsubscribed/manual entries. Bounces and complaints are protected and cannot be removed.
- **Existing installs**: run `database/migrations/005_signup_forms.sql` once.
- The sign-up pages are the only places that may be framed by other websites; everything else sends `X-Frame-Options: SAMEORIGIN`.

## Autoresponders (added in part 6)

- **Autoresponders** (menu): a welcome series that starts when someone joins a group, however they join (sign-up form, import, added by hand). Up to 10 emails; each waits N hours after the previous one (24 = 1 day). Anyone who unsubscribes, bounces or is blocked leaves the series.
- **Third cron job**, and the sender must keep running too, because the sender does the actual delivery:

```
*/5 * * * * /usr/bin/php /full/path/to/temailbox/cron/autoresponders.php >> /dev/null 2>&1
* * * * * /usr/bin/php /full/path/to/temailbox/cron/webhooks.php >> /dev/null 2>&1
```

- By default only people who join **after** the autoresponder is created are included; tick "Also start it for people already in the group" when creating it to include everyone. That choice cannot be changed later.
- Every email in a series has its own hidden campaign, so tracking, unsubscribe links, throttling, plan limits, retries, bounce handling and reports all work as for normal campaigns. Their reports are on the autoresponder's edit page and in Reports; they are not listed under Campaigns.
- Template edits apply to emails sent from then on. If a step's sending account has a problem (for example a wrong password) it pauses itself and is retried every 30 minutes.
- Deleting an autoresponder keeps the reports of what it already sent (shown as cancelled campaigns).
- **Existing installs**: run `database/migrations/006_autoresponders.sql` once.

## Install

1. Upload the project. Point the web root at `public/`.
   On shared hosting where you cannot change the web root, the root `.htaccess` forwards everything to `public/`.
2. Make `config/` and `storage/` writable by PHP.
3. Create an **empty** MySQL database and user.
4. Open `https://your-domain/install`, fill in the database and your super admin account.
   The installer imports `database/schema.sql`, writes `.env` (passwords and keys) and `config/config.php` (non-secret settings) and locks itself.
5. Sign in, go to **Plans** (edit the three seeded ones if needed), then **License tokens → Generate**.

## How licensing works

- Only the super admin (you) can generate tokens. Format: `TM-XXXXX-XXXXX-XXXXX-XXXXX` (100 bits of randomness).
- Only a SHA-256 hash is stored. The raw token is displayed **once** after generation. Copy it then.
- A customer registers with a token (or enters one later under **License**). On first use the token is
  bound to the domain the app is running on and the expiry clock starts (plan duration; blank = lifetime).
- Every request re-checks: token active, not expired, not suspended/revoked, and activated for the **current domain**.
  Failing any check sends the user to the License page. Super admins are exempt.
- Admin actions per token: suspend, reactivate, revoke, reset domain binding (lets the holder move domains), extend by days, delete (unused only).
- "Domains per token" lets one token cover several domains. Default is 1.
- To force a fixed domain instead of using the Host header, set `license.domain` in `config/config.php`.

### Be aware
This is a self-contained check. If customers receive the source code and run it on their own server, a
determined person can edit the check out. For that case you would need a remote license server that each
install calls; the current design is solid when **you** host the app and customers only log in.

## Security built in

Prepared statements everywhere, Argon2id passwords, CSRF tokens on every POST, session fixation protection,
HttpOnly/SameSite cookies, account lockout (5 failures = 15 min) and per-IP throttling, security headers,
output escaping, private folders blocked by `.htaccess`.
Bootstrap/Icons load from the jsDelivr CDN; download them into `public/assets` if you need them offline.

## Folder map

```
public/            web root: index.php (front controller), assets/
app/Core/          Router, Database (mysqli), Model, Session, Csrf, View, Request, Config
app/Controllers/   Auth, Dashboard, License, Install, Admin/{Token,User,Plan}
app/Models/        User, Plan, LicenseToken, Setting, ActivityLog
app/Services/      Auth, LicenseService
app/Middleware/    Guest, Auth, License, Admin
app/Views/         layouts, auth, license, dashboard, admin, install
config/            config.php (generated, no secrets), config.sample.php
.env              (generated) passwords and keys; copy .env.example to make one by hand
database/          schema.sql
cron/              (scheduled jobs: added with the campaign module)
storage/           logs, uploads (not web-accessible)
tests/             smoke.php
```

## Tests

None of these need a database:

```
php tests/smoke.php        tokens, passwords, router patterns, helpers
php tests/logic_test.php  merge tags, link tracking, sanitising, scheduling and retry rules
php tests/inbox_test.php  mail parsing, bounce detection, safe display of received HTML
php tests/signup_test.php  double opt-in tokens, confirmation email, report helpers
php tests/autoresponder_test.php  sequence rules and timing
php tests/mail_test.php    encryption, host guard, MIME builder, CSV, SMTP + IMAP clients against local fake servers
php tests/views_test.php   renders every page with sample data and fails on any PHP warning
php tests/routes_test.php  every route maps to a real controller method and sits behind the license check
```

## Part 7: API keys

Other websites and apps can add contacts and read campaign stats. Owners create keys in **Settings → API** (shown once; only a SHA-256 hash is stored; max 10 per account; can be turned off or deleted).

* Auth: `Authorization: Bearer mf_...` (or `X-API-Key`). Account must be active with a valid license (otherwise 402). 120 requests/minute per key (429 + `Retry-After`).
* Endpoints (`/api/v1/`): `ping`, `groups`, `POST contacts` (upsert; groups must exist; never re-subscribes anyone who unsubscribed/bounced/complained; respects the plan's contact limit), `GET contacts/{email}`, `POST contacts/{email}/unsubscribe`, `GET campaigns`, `GET campaigns/{id}` (with stats).
* Existing installs: run `database/migrations/007_api_keys.sql`.
* Apache must pass the Authorization header; the shipped `.htaccess` files do it. On servers that still drop it, use `X-API-Key`.
* Test: `php tests/api_test.php`.

## Part 8: Attachments

* **Campaigns:** attach up to 5 files (5 MB each, 10 MB total) on the campaign form. Everyone on the list gets the same files. Duplicating a campaign offers to copy its files. Files are removed when you delete the campaign or untick them while editing. "Send test" includes them. If a file goes missing from the server, the campaign pauses with a clear message instead of sending without it.
* **Blocked file types** (.exe, .js, .bat, .scr, .jar, .iso …) cannot be attached; mail providers reject them anyway.
* **Inbox:** attachments of received mail are saved during mail sync (up to 10 MB each, 25 MB per message; bigger ones are listed as "too large to keep"). Messages fetched before this update only show a notice. Downloads are always forced (never opened inside the app) and risky types carry a warning badge. Messages larger than about 14 MB are not fully downloaded, so their attachments are not kept.
* **Compose:** you can attach files to replies and new messages; the Sent copy keeps them.
* **Storage:** `storage/uploads/{campaigns|inbox}/{account id}/{random name}`; never web-accessible. Back this folder up with the database. Deleting a message from Trash, a campaign or a mailbox deletes its files too.
* **Server limits:** `public/.user.ini` raises PHP's upload limits (works on PHP-FPM/CGI hosting). If uploads fail with "too large", raise `upload_max_filesize` (8M) and `post_max_size` (20M) in php.ini or your hosting panel.
* Existing installs: run `database/migrations/008_attachments.sql`.
* Test: `php tests/attachment_test.php`.

## Part 9: Go-live checklist, setup check and deliverability

**In the app (Settings):**
* **Setup check** tests PHP version and extensions, writable folders, HTTPS, debug mode, the installer lock, the saved site address, upload limits and whether the three cron jobs have run recently. It also prints the exact cron lines for your server.
* **Deliverability** looks up the SPF, DKIM (give it your selector) and DMARC records of your sending domains and explains what to fix. It only checks domains of your own sending accounts.

**Before you sell or share it:**
1. Use a domain with a valid HTTPS certificate; point the web root at `public/` (or use the root `.htaccess` on shared hosting).
2. Install, then open Settings → Setup check until nothing is red.
3. Add the three cron jobs (`send_queue` every minute, `fetch_mail` and `autoresponders` every 5 minutes).
4. Keep `APP_DEBUG` false (or `debug` false in `config/config.php`). Delete the `tests/` folder on the live server.
5. Make a first super-admin token, activate it, and test the whole flow with a real SMTP account: send a test, run a tiny campaign to your own address, reply from the inbox.
6. Set up SPF, DKIM and DMARC for the sending domain (Settings → Deliverability).
7. Back up the database and `storage/uploads/` regularly.
8. Run the SQL migrations `003`–`008` in `database/migrations/` if you upgraded from an earlier part.

**Known limits** (worth telling customers): IMAP only for receiving (no POP3); the domain-bound token only protects you if the vendor hosts the app; for a self-hosted product you need a remote license server; the database code was written without access to MySQL, so run through every screen once after installing and report any SQL errors.

## Part 10: Two editions (your hosted site and customers' self-hosted copies)

One code base, two packages made by `tools/build_editions.php`:

| | **Hosted edition** (your site) | **Self-hosted edition** (customers) |
|---|---|---|
| Vendor admin (tokens, plans, users) | yes | **not in the files** |
| Registration | per your settings | closed; the installer creates one owner |
| License check | own database | asks **your** server; trusts only answers **signed** with your key |
| License server (`/api/license/v1/...`) | yes | not in the files |
| Needs | database | database + cron `license_check.php` + internet access to your site |

### How the self-hosted license works
1. You create a token in **Admin → License tokens** and choose **"In a customer's own installation (self-hosted)"**. Tokens only work in the edition they were made for.
2. The customer installs their copy, logs in and enters the token on the License page. Their copy sends the token, its domain and a random installation id to `https://your-site/api/license/v1/activate`.
3. Your server applies the same rules as before (status, expiry, number of domains) and answers with a message **signed with your private key (Ed25519)**. The answer contains the plan limits, so a customer cannot raise their own limits.
4. The copy stores the signed answer and re-checks the signature on every request. `cron/license_check.php` re-confirms every 6 hours. An answer stays valid for **3 days**, so a short outage of either side does not stop sending.
5. Suspend or revoke a token, or let it expire, and the copy locks at its next check (within about 6 hours). **Reset domain** in the admin frees a token to be activated on another domain. Customers can also press **Release license** on their License page.
6. The signed answer is bound to the token, domain, installation and a one-time random value, so an old answer cannot be replayed and an answer cannot be copied to another site. A wrong system clock is detected.

### One-time setup on your hosted site
```
php tools/make_license_keys.php --write      # existing installs; new installs make the keys automatically
mysql ... < database/migrations/009_editions.sql   # existing installs only
php tools/build_editions.php --server=https://your-site.com
```
This writes `dist/temailbox-hosted.zip` and `dist/temailbox-selfhosted.zip`. The build **stops** if the customer package would contain vendor code or a secret. Send customers only the self-hosted zip. Rebuild it whenever you release an update.

**Never lose or change the private key** (`LICENSE_PRIVATE_KEY` in `.env`; back it up). Changing it locks out every installed customer. Your site must stay reachable at the address you built in; that address is inside every customer package.

### Customer installation
Upload the self-hosted zip, point the web root at `public/`, open the site, run the installer, sign in, enter the token on the License page, and add the cron lines shown under Settings → Setup check (four, including the license check).

### What this does and does not protect
It stops token sharing and sharing of the files, because a copy without a valid, signed, domain-bound confirmation locks, and customers cannot forge your signatures. It cannot stop a **skilled developer who edits the PHP files** to remove the check: any PHP source you hand over can be changed. If that matters to you, additionally encode the self-hosted package with a PHP encoder (ionCube or SourceGuardian) before you ship it, and keep valuable features server-side behind your API. The domain binding on the hosted edition is fully enforced because you control that code.

### Customer guide and monitoring
`docs/CUSTOMER_INSTALL.md` ships in both packages: give it to customers. **Admin → Installations** lists every self-hosted copy with its domain, customer, plan, version and last check-in, and flags copies that went silent (they lock themselves after 3 days).

### Tests
`php tests/edition_test.php` covers signatures, the server rules, replay and tamper attempts, offline grace, revocation, domain moves, and the customer client against an in-memory fake vendor. The database parts of the license server (`LicenseServer.php`) have not been run against real MySQL.

## Part 11: Updates (versions and database migrations)

* The release number lives in `app/version.php`. Customers see it under **Settings → Updates**, and a self-hosted copy reports it to your license server (visible under Admin → Installations).
* Every database change is a numbered file in `database/migrations/` (`010_something.sql`: only `ALTER TABLE` / `CREATE TABLE` / index statements). The installer marks all existing files as applied; **Settings → Updates** (or `php cron/migrate.php`) applies the new ones, once each, in order. "Already exists" errors count as done, so installs that ran earlier files by hand upgrade cleanly. If a statement fails, the update stops and shows the file and message; nothing after it runs. MySQL cannot roll back schema changes, so tell customers to back up first.
* When the files are newer than the database, the owner sees a yellow "database update is waiting" bar on every page.

### Shipping a new version
1. Make your code changes; if the database changes, add the next numbered migration file **and** update `database/schema.sql` the same way (fresh installs use the schema, upgrades use the migration).
2. Raise the number in `app/version.php`.
3. Run `php tests/update_test.php` (it checks the migration files and that `schema.sql` is in step) and the other tests.
4. `php tools/build_editions.php --server=https://your-site.com`, then give customers the new self-hosted zip. Upgrade your own hosted site the same way.
* Hosted-only migrations (those touching vendor tables) are excluded from the customer package by the build tool's list; list a file in `VENDOR_ONLY` inside `tools/build_editions.php` if you add one.
* Test: `php tests/update_test.php`. The runner itself (`Migrator::run`) has not been run against real MySQL: try it on a copy of a database first.

## Part 12 – Interface redesign

New visual system in `public/assets/css/app.css` (Bootstrap is still the base): Harbour sidebar with grouped navigation, slim top bar, Lagoon/Signal palette, Bricolage Grotesque + Figtree (Google Fonts), automatic dark mode from the system setting, soft status badges, settings sub-navigation, split-screen sign-in pages. The dashboard now shows a 30-day delivery flow (sent → delivered → opened → clicked), a 14-day sending chart, plan usage meters, recent and scheduled campaigns, unread replies and a setup checklist that hides itself when done. No JavaScript behaviour changed.

## Part 13 – TEmailBox name, protecting self-hosted copies, Paystack

**Name.** The product is now TEmailBox (tokens start with `TM-`; old `MF-` tokens still work).

**What a self-hosting customer can and cannot do.** They own the server, so they can read and edit anything on it. TEmailBox is built so that this gets them very little:
- *Editing the database does not unlock anything.* The license is an Ed25519-signed answer from your server, stored and re-verified on every request. Plan limits come from that signed answer, not from a table they can edit. Only your server holds the signing key; the customer package holds the public key only.
- *Editing files is detected.* Each customer package contains `app/integrity.json`, a list of every program file (PHP, JS, CSS, SQL) with its hash, signed by you when you run `tools/build_editions.php`. On every license check the copy re-hashes its files and reports the result to your server. Admin → Installations shows **Intact / Modified / Unverified** per customer, with the changed file names. `.htaccess`, `config/config.php` and uploads are not counted, so normal server tuning is not flagged.
- *Strict mode* (Admin → Installations): when on, a copy that reports modified files is refused its license at the next check (within hours; it also loses the 3-day grace). Leave it off until you have seen a few real reports.
- *The license server address and your public key live in program code* (`app/license_anchor.php`), not in an editable config file, so pointing a copy at a fake license server is itself a reported file change.
- *Domain binding and reset* work as before: one token, one domain, reset only by you.

**Honest limit.** Anyone who controls PHP source can remove checks, including the reporting code. No PHP-only design can stop a skilled person from doing that; it can only make it visible, inconvenient and a breach of your licence terms. To raise the bar substantially, encode the customer package with **ionCube** or **SourceGuardian** after `build_editions.php` (encode `app/` and keep `app/integrity.json` and `app/license_anchor.php` as they are); the check still works on encoded files. Also put a licence agreement in front of every sale, and prefer licensing self-hosted copies by time and domain rather than by monthly email counts, because a copy that sends through its own SMTP can reset its own usage counters.

**Paystack (hosted site only).**
1. In the `.env` file on temailbox.com add `PAYSTACK_SECRET_KEY="sk_live_…"` and `PAYSTACK_CURRENCY="NGN"` (use an `sk_test_` key first).
2. In the Paystack dashboard (Settings → API Keys & Webhooks) set the webhook URL to `https://temailbox.com/api/paystack/webhook`. Admin → Payments shows the exact address.
3. Set a **price** on each plan (Admin → Plans). Plans priced 0 are not sold online.
4. Run the update (Settings → Updates, or `php cron/migrate.php`) to create the new `payments` table.
5. Customers go to `https://temailbox.com/buy`, choose a plan and either *hosted* or *my own domain*, and pay on Paystack. The token is created **only after** Paystack's API confirms the payment, with the exact amount and currency stored at checkout. It appears on the receipt page, which stays reachable through a private link. The browser return and the webhook both finish the order, and it can only be finished once.
Not built: refunds (do them in Paystack, then revoke the token in Admin → Tokens), emailing the token (the receipt link is the delivery; Admin → Payments lets you find and resend it), and subscriptions (a plan with a duration is a one-off purchase; renewing is buying again).

### Where secrets live (`.env`)
Passwords and keys are **not** in code or in `config/config.php`. They are in a `.env` file in the project folder, one level above `public/`, so the web server never serves it:

| `.env` name | What it is |
|---|---|
| `APP_KEY` | Encrypts stored SMTP/IMAP passwords. Never change it once data exists. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Database login. |
| `LICENSE_PRIVATE_KEY` | Vendor site only. Signs license answers. |
| `PAYSTACK_SECRET_KEY`, `PAYSTACK_CURRENCY` | Vendor site only. |
| `APP_DEBUG` | `true` only while developing. |

The installer creates it (mode 640). To make one by hand copy `.env.example`. Real server environment variables with the same names override the file. Rules: keep `.env` out of git (already in `.gitignore`), never upload it into `public/`, never email it, and keep it when updating (upload new files over the old ones but do not replace `.env`). `tools/build_editions.php` never copies it and now stops the build if any of your secret values (license private key, app key, database password, Paystack key) appears in a customer package. Settings → Setup check warns if secrets are still in `config.php`, if `.env` is missing, or if it is world-readable. If you already installed with an earlier version, move `app_key`, the `db` password and `license.private_key` from `config/config.php` into `.env`, then delete them from `config.php`.

## Part 14 — renewals, teams, collapsible sidebar

**Renewing a license (self-service)**
- Hosted customers: *License → Renew* (`/license/renew`). Pick a plan, pay with Paystack; the same token is extended (days are added after the current expiry, so renewing early loses nothing). A banner appears on the dashboard 30 days before expiry.
- Self-hosted customers: the *License* page has a Renew button that sends them to your site (`/renew`), where they paste their token and pay. Their install sees the new date at the next verify, or via "Check license now".
- Revoked, suspended, unused and lifetime tokens cannot be renewed.

**Team members** (*Settings → Team*)
- Owner creates an invite (name, email, role: editor or viewer). The link is shown once, expires in 7 days and can be emailed through the owner's own SMTP. The member sets their own password.
- Viewers are read-only. Members cannot open Settings, Team, License or Admin.
- The owner ticks which SMTP accounts and mailboxes each member may use; nothing is shared by default.
- Seats come from the plan (`max_team_members`); the owner counts as one seat and pending invites count too.

**Sidebar**: on desktop, the button at the top of the sidebar collapses it to icons (remembered per browser).

Run `database/migrations/011_team_renewals.sql` when upgrading an existing install (fresh installs get it via schema.sql). The SQL has not been run against a real MySQL server yet; please report any SQL errors.

## Part 15 — receipt emails and renewal reminders (hosted/vendor site)
- Put the vendor mailbox in `.env`: `APP_URL`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM`, `MAIL_FROM_NAME` (see `.env.example`).
- After a Paystack payment is confirmed, the buyer gets a receipt email with their private receipt link (the license token itself is only shown on that page, never emailed in clear). Sent once per payment; if sending fails it is retried the next time the receipt page or webhook runs.
- Add a daily cron on the vendor site: `0 8 * * * php /path/to/temailbox/cron/renewal_reminders.php`. Customers get one email 14 days before expiry, one at 3 days, and one after it ends (each once per expiry date; a renewal restarts the cycle). Self-hosted customers' emails link to `/renew`.
- Upgrade existing installs with `database/migrations/012_notices.sql`. These files are vendor-only and are not shipped in the customer package. The SQL has not been run against a real MySQL server yet.

## Part 16 — refunds (hosted/vendor site)
- Admin → Payments: each paid order has a **Refund** button. It asks Paystack to refund the full amount, then takes back what the payment gave: a new license is revoked; a renewal loses the days it added (if that puts the end date in the past, the license becomes expired).
- Refunds started in the Paystack dashboard are picked up too: tick the `refund.processed` event for your webhook in Paystack. The action runs once even if both happen.
- Upgrade existing installs with `database/migrations/013_refunds.sql`. The SQL has not been run against a real MySQL server yet.

## Part 17 — two-step sign-in
- Settings → Security (every signed-in person, members included): scan or type the key into an authenticator app (Google Authenticator, Authy, 1Password), confirm with a 6-digit code, and save the 8 one-time recovery codes shown once.
- After the password, sign-in asks for the code. A code can't be reused; five wrong tries cancel the attempt; the step times out after 10 minutes. The secret is stored encrypted, the recovery codes only as hashes.
- Turning it off needs the password and a code (or a recovery code).
- If an owner loses both phone and recovery codes, a vendor admin with database access can clear `totp_secret_enc`, `totp_last_step` and `recovery_codes_json` on that user.
- Upgrade existing installs with `database/migrations/014_two_factor.sql`. The SQL has not been run against a real MySQL server yet.

## Part 18 — sign-in history
- Settings → Security now lists the person's last 15 sign-ins and security changes (signed in, wrong password, wrong two-step code, lock-out, password change, two-step on/off, recovery code used) with the IP address and time, so an owner can spot something unfamiliar. No database change: it reads the existing activity log. Failed passwords for real accounts are now recorded too.

## Part 19 — TLS problems when testing SMTP / IMAP
- Failed TLS handshakes now say why (certificate issued for another name, not trusted, expired, protocol mismatch) instead of a generic error. The client also asks for TLS 1.2/1.3 explicitly.
- New per-account option **Trust this server's certificate** (SMTP accounts and mailboxes). Shared hosts often present a certificate for the server's own name rather than `mail.yourdomain.com`; tick it and the connection stays encrypted but this site stops checking the server's name. Prefer using the host name in the certificate when you know it.
- Upgrade existing installs with `database/migrations/015_trust_cert.sql`. The SQL has not been run against a real MySQL server yet.

## Part 20 — coupons (hosted/vendor site)
- Admin → Coupons: create a code that takes a percentage (1–99) or a fixed amount off, optionally for one plan only, with a maximum number of paid uses and a last day. Disable it any time; unused coupons can be deleted.
- Buyers type the code in the "Coupon code" box on the buy page and on the renewal page. The discount is taken off before the order goes to Paystack, so Paystack charges, and the amount check verifies, the discounted price. The receipt shows what they saved.
- A coupon can never make an order free (the charge must stay at 1.00 or more); issue a token by hand for free licenses. Uses are counted on paid payments, so two buyers paying at the same moment can both squeeze under the last use.
- Upgrade existing installs with `database/migrations/016_coupons.sql`. The SQL has not been run against a real MySQL server yet.

## Part 21 — upgrade a plan mid-term (hosted customers)
- License → **Upgrade plan** (shown while the license is running). The customer sees each bigger plan with the price for the days they have left: the difference in daily price × days remaining. Paying moves the same license to the bigger plan straight away; the end date does not change.
- The price is recalculated on the server when they pay. Downgrades, ended, suspended and lifetime licenses are refused; if the difference is under 1.00 they are told to renew into the bigger plan instead. Coupons do not apply to upgrades.
- Refunding an upgrade from Admin → Payments puts the license back on its previous plan. The receipt email says "plan upgrade".
- Self-hosted customers upgrade by renewing into the bigger plan on the vendor's `/renew` page.
- Upgrade existing installs with `database/migrations/017_upgrades.sql`. The SQL has not been run against a real MySQL server yet.

## Part 22 — usage warnings
- The owner's dashboard shows a yellow banner when emails sent this month, or contacts, reach 80% of the plan, and a red one at 100%. It says what happens at the limit (campaigns pause; no more contacts can be added) and links to **Upgrade plan** on the hosted site, or to the License page on a self-hosted install. Team members don't see it. No database change.

## Part 23 — platform status (hosted/vendor site)
- Admin → **Status** shows, in one page: whether each cron job ran recently (sending, inbox/bounces, autoresponders and the daily renewal reminders, which now record their runs), campaigns that were due but never started, paused campaigns, **paid orders that delivered nothing**, whether Paystack is on a live key, whether receipt/reminder email and `APP_URL` are set, whether the code still matches its signed manifest, and the latest job runs with errors. No database change.

## Part 24 — A/B test of subject lines
- On the campaign form, fill in **Subject B** to test two subject lines. Each recipient is assigned a subject at random when the campaign is queued (a 50/50 split, fixed per recipient). Leave it empty for a normal campaign. Repeating campaigns keep the test; Duplicate copies both subjects.
- The campaign page shows, per subject: emails sent, opened, clicked, and the rates. It marks a leader only when each subject has at least 30 emails sent and the gap in opens is statistically clear (95% confidence); otherwise it says there is no clear winner yet. Open counts depend on tracking images, so small gaps should not be trusted.
- It is a split test, not an automatic "send the winner to the rest" test; copy the campaign and use the winning subject for the next send.
- Upgrade existing installs with `database/migrations/018_ab_subject.sql`. The SQL has not been run against a real MySQL server yet.

## Part 25 — sign out everywhere
- Settings → Security has **Sign out everywhere else**: every other browser and device of that person is signed out at its next click; the current browser stays signed in. Changing the password does the same automatically. It works by a counter on the user (`users.session_epoch`) that each session must match, so it also works for sessions stored on other servers.
- Upgrade existing installs with `database/migrations/019_session_epoch.sql` (people already signed in stay signed in). The SQL has not been run against a real MySQL server yet.
- (A "forgot password" email flow was added in Part 26.)

## Part 26 — forgot password
- The sign-in page has **Forgot password?**. The person enters their email and always sees the same answer, whether or not the account exists. If it does, a single-use link valid for 60 minutes is emailed. Only a hash of the link is stored. Limits: 3 links an hour per account and 10 per IP, silently enforced.
- Who sends the email: on temailbox.com it uses the vendor mailbox from `.env` (`MAIL_*`); on a self-hosted install it uses the account owner's own SMTP account (team members use their owner's), so a self-hosted install needs one working SMTP account, which it needs anyway. If none exists the link is not sent and the reason is written to the PHP error log.
- Setting a new password signs the person out of every device, clears a lock-out, and does **not** switch off two-step sign-in (the authenticator code is still asked at sign-in). It is recorded in Security → Recent sign-ins.
- Upgrade existing installs with `database/migrations/020_password_resets.sql`. The SQL and the email sending have not been run against a real MySQL/SMTP server yet.

## Part 27 — "Get started" checklist
- New owners see a checklist at the top of the dashboard: connect a verified sending account, add contacts, write a first campaign, switch on the sending job (it ticks once the sending cron has finished a run), and send. It highlights the next step with a button and disappears when all five are done. Team members don't see it. No database change.

## Part 28 — Backup and restore templates

Settings → Backup (owners only) lets an account download its own data: contacts (CSV, with groups and custom fields), groups (CSV), templates (JSON), and a campaign summary (CSV). "Download everything" builds one ZIP when PHP's ZipArchive is available; otherwise each file downloads separately. Contacts load back through Contacts → Import. Templates restore from `templates.json` on the same page: they are added next to existing ones, and a taken name becomes "Name (restored)". Spreadsheet formulas in exported cells are neutralised. Rules are in `app/Services/BackupRules.php`, tested by `tests/backup_test.php`.

## Part 29 — Webhooks

Settings → Webhooks (owners only) sends email events (sent, delivered, opened, clicked, soft/hard bounce, complaint, unsubscribed) to up to 5 https addresses the owner chooses. `cron/webhooks.php` runs every minute and reads `email_events` in order, using a per-webhook cursor (`last_event_id`), so each event is sent at least once and in order; a new webhook only receives events from the moment it is created. Each request is JSON with an `X-TEmailBox-Signature: t=…,v1=HMAC_SHA256(secret, t.body)` header; the signing secret is shown once and stored encrypted. A receiver must answer 2xx. Failures retry after 1, 5, 15 and 60 minutes, then every 3 hours, and the webhook turns itself off after 12 in a row. Addresses must be https and public (private/loopback hosts are refused, redirects are not followed). "Send test" sends a sample event immediately. Rules: `app/Services/WebhookRules.php`; sending: `WebhookService.php`; tests: `tests/webhook_test.php`, `tests/schema_test.php` (also new: it fails if `schema.sql` creates a table twice).

Fixed in this release: `database/schema.sql` created `password_resets` twice, which would have broken a fresh install.

## Part 30 — Compose, Schedule and Calendar

Three new sidebar pages.

- **Compose** (`/compose`, under Send): a plain-text message to 1–20 people, sent now or at a chosen time, with optional attachments and open tracking. It uses the normal campaign queue (`campaigns.kind = 'direct'`, migration `022_direct_messages.sql`), so limits, retries, bounces and the report all work the same. Personal messages carry no unsubscribe footer and no bulk-mail headers, are kept out of the Campaigns list, dashboard count and backup, and cannot be edited (cancel and write again). People on the do-not-email list are still skipped. The contacts list has an envelope button that opens Compose with the address filled in. (Inbox → Compose is separate: it sends from a mailbox and files the message in Sent.)
- **Schedule** (`/schedule`, under Plan): what is sending now, what is coming up grouped by day (campaigns and messages together), drafts without a time, and the last finished sends. It warns when scheduled sends are more than 15 minutes late (cron probably not running).
- **Calendar** (`/calendar?month=YYYY-MM`, under Plan): a Monday-first month grid in the person's time zone. Sent items sit on the day they started, planned ones on the day they are due, and the next runs of repeating campaigns are shown dashed. Hover a future day for shortcuts to Compose or New campaign on that day (09:00 by default). A list under the grid repeats the month in order for small screens and screen readers.

Rules: `ComposeRules.php`, `CalendarRules.php`; tests: `tests/compose_test.php` plus new view tests.

## Part 31 — Clearer connection tests, and a QR code for two-step sign-in

- **Connection advice.** When Settings → Sending → "Send test" or Settings → Mailboxes → "Test" fails at connecting or logging in, TEmailBox now adds plain-language help under the error (`ConnectionAdvice.php`). Gmail's "Application-specific password required" and "535 Username and Password not accepted" show the app-password steps and the right host/port; Yahoo/AOL and Microsoft 365 get their own short notes.
- **Who really answered.** The failed test also looks at the host and port (`ServerProbe.php`): the greeting line and the certificate (name and issuer). It never logs in and sends no password. If you asked for `smtp.gmail.com` and a different server answers (a common shared-hosting redirect), the result says "That is not Google", names the real server, and advises port 587, a host-provided mail server or a sending service, and not ticking "Trust this server's certificate". If it really is Google, it says the connection is fine and the login is the problem. The result is saved with the account so it stays visible after a reload (migration `023_longer_test_results.sql` makes the columns longer).
- **QR code for the authenticator app.** Settings → Security shows a QR code to scan (`QrCode.php`, a small encoder written in PHP, versions 1–10, levels L/M/Q/H). It is drawn on the server as an inline SVG, so the secret is never sent to a QR website. Typing the key and the "open in my authenticator app" link remain under "Cannot scan?".
- Tests: `tests/qr_test.php` (structure, and a real decode of 44 symbols with OpenCV when python3 + cv2 exist), `tests/advice_test.php` (advice text, plus live probes against throwaway local TLS servers).

## Part 32 — Plan lengths, form questions, company names, and delivering the install package

- **Different price for a different length.** Admin → Plans keeps the plan's main length and price (for example 30 days) and adds "Other lengths and their prices" (for example 365 days at a lower yearly price; up to 6 extra, migration `024_plan_terms.sql`). The buy page and the renew page show a length picker with the price and the saving against the main price. The price is always taken from the server, never from the browser. The bought length is stored on the payment and the license token, so activation, renewal and refunds use it. The receipt and the admin Payments list show it. Known limit: the upgrade quote still prices the remaining days from the plan's main length.
- **More inputs on forms.** Sign-up forms get "Extra questions" (short text or choose-one, required or not, up to 10; migration `026_signup_form_fields.sql`). They show on the hosted page and in the copy-paste embed code, and the answers are saved on the contact as custom fields. An existing contact's earlier answers are never overwritten by a stranger filling the form. The contact form's custom-fields box is now rows of name and value with "Add another field".
- **Company name.** Owners can set a company at sign-up and in Settings → Profile (migration `025_company_name.sql`). Admin → Users has a Company column (team members show the owner's company and "Team of …", owners show their team size) and a filter box.
- **How a buyer gets the code.** Admin → Releases (hosted edition only, migration `027_releases.sql`): build the customer package with `php tools/build_editions.php --server=https://temailbox.com`, then upload `temailbox-selfhosted.zip` with a version number. The upload is refused if it contains admin, payment or license-server code, `.env` or config. The paid receipt page of a self-hosted purchase now shows a Download button and the install steps. The download is tied to the receipt (max 20 downloads), and "Create a 7-day download link" makes a signed link for licenses you grant without payment. Files are kept in `storage/releases` (never shipped, not web-accessible). If the upload fails, raise `upload_max_filesize` and `post_max_size` in php.ini.
- Tests: `plan_terms_test.php`, `signup_fields_test.php`, `release_test.php`, more view tests, and `schema_test.php` now also checks that every column a migration adds is in `schema.sql`.

## Part 33 — Vendor staff, roles and a separate database

Your own admins no longer live in the `users` table. They are in `staff`, with roles (`staff_roles`), and every action is logged (`staff_log`).

- Sign in at `/admin/login`. Two-step sign-in is **required**, and a one-time temporary password must be changed on first use.
- Roles: Founder (everything, and the only role that can manage staff and roles), Finance, Support, Release manager. Create your own under Admin → Roles; each role is a list of permissions (tokens, installations, payments, refunds, users, plans, coupons, releases, status, audit).
- A role that is not allowed a page cannot see it in the menu or open it. A new admin page that is not mapped to a permission is blocked by default (`StaffRules::permissionFor`).
- Migration 028 moves any existing `super_admin` user into `staff` and removes that role from `users`. **Sign in at `/admin/login` afterwards and set up two-step sign-in.**
- There is always at least one active Founder; changing a person's role or status signs them out.

## Part 34 — Self-hosted copies: own database, plan control, API-gated core

- **Different database.** At build time `SchemaSplit` generates the customer's `schema.sql` and migrations: no plans, payments, coupons, tokens, releases or staff tables, and no `license_token_id` or admin role. Customers have roles `owner` and `member` only.
- **Which plans can be self-hosted.** Admin → Plans → "Can be self-hosted" (migration 029; plans that already had self-hosted tokens are switched on). A hosted-only plan cannot be bought or issued as a self-hosted token, and the license server will not bind a new install on it.
- **Who runs each copy.** The owner's name, email and company are sent with every license check (migration 030) and shown on Admin → Installations. The installer tells the customer this.
- **Core code from your API.** `CampaignSender` (the sending engine) is not in the customer package. After each accepted license answer the copy downloads it from `/api/license/v1/module`, sealed (signed by you, encrypted with a key tied to token + domain + install). It is only loaded while the stored license is valid. A copy with no valid license cannot send mail.
- Honest limit: code running on a customer's server can always be read or patched by a skilled customer. This raises the cost a lot (lease checks, signed answers, API-delivered engine, tamper reports); your licence terms cover the rest.

## Part 35 — Public contact page and interface languages

- **Contact page** (`/contact`, hosted site only). Anyone can write to you without an account. It has a hidden trap field, a signed timing check, a CSRF token, and limits of 5 messages per IP per hour and 3 per email per day. Messages are kept in Admin → Messages (permission `messages`, given to the Support role by migration 031), where staff can reply by email, close or reopen them. Put `CONTACT_TO="you@temailbox.com"` in `.env` to also get each new message by email (needs the `MAIL_*` settings). The login, register and reset pages link to it.
- **Languages.** English, Español, Français, Português, Deutsch, العربية (right-to-left), 中文, हिन्दी, Русский, 日本語 and Kiswahili. The choice order is: the visitor's pick (cookie, and saved on their account when signed in), then the browser language, then the default. A switcher is on the sign-in pages and in the top bar of the app.
- Text is translated by `t('English text')`; translations live in `app/lang/<code>.php` and a missing one shows English. To add a language: copy a file in `app/lang`, translate the values, and add the code to `Lang::LANGS`. `tests/lang_test.php` checks that every language has the same texts and placeholders.
- Translated today: the menu, sign-in, register, forgot/reset password, two-step code, the contact page, public sign-up forms, the unsubscribe pages (the pages recipients see) the checkout page (`/buy`), the renew, upgrade and receipt pages, the customer dashboard (including status labels and usage warnings), the Contacts and Groups list pages, the campaign list, campaign form, single-campaign report, the templates pages, the shared email editor, Compose, the inbox pages (list, message, reply), and the contact add/edit form and CSV import, autoresponders, the schedule and the calendar (month and weekday names follow the chosen language everywhere dates are shown), the Settings tabs, Profile, the SMTP and mailbox lists, the SMTP and mailbox add/edit forms, Settings → Security, API, Webhooks, Deliverability, Backup, Setup check and Updates, and the Reports pages (overview and do-not-email list) (the check results themselves still come from the server in English). The fixed success and error messages shown after an action (saved, deleted, password changed and so on) are translated too; messages that carry a name or a number are translated with the detail filled in; the details that come from the server (for example a mail server's error text), are still English. The validation messages (for example “Enter a valid email address”) are translated too. The emails the app sends to customers and buyers (password reset, receipts, renewal reminders, team invitations and the subscription confirmation) are written in the recipient’s language: the account language for reset and reminders, the language of the screen in use for receipts, invitations and confirmations. In the vendor admin, the layout and menu, staff sign-in and code pages, the overview, Customer accounts, Payments, License tokens (list and generate form), Plans, Coupons, Releases, Messages, Activity log and the staff Security page are translated (staff pick a language with the switcher in the top bar); the other vendor admin pages (these are now translated too, apart from the row text the platform status checks produce). Vendor admin controller messages, the License page, the installer and the license activation messages and the error pages are translated as well, the vendor’s own notification emails and the replies you write in Admin → Messages are English for now and are translated the same way, page by page.

## Part 36 — Protecting sender reputation

- **Spam complaints are detected automatically.** When a mailbox provider sends a feedback-loop report (ARF), the address is added to the do-not-email list as "complained", the contact is marked, and the event shows in the campaign report. The inbox/bounce mailbox must receive these reports (point your provider's feedback loop at it).
- **Warm-up.** Tick "Warm up this account" on a new SMTP account: 50 emails on day one, doubling every day until the account's own daily and hourly limits are reached. Smaller limits are never raised.
- **Auto-pause.** A campaign pauses itself (after at least 50 emails sent) when 10% or more bounced hard, or when complaints reach 0.3% (and at least 2). The campaign page says why; fix the list and press Resume.
- Migration `032_smtp_warmup.sql` adds `smtp_accounts.warmup_started_at` (also in `schema.sql`). Rules are in `app/Services/DeliveryGuard.php` with tests in `tests/delivery_guard_test.php`.
- Already present from earlier parts: hard/soft bounce detection from the mailbox, three soft bounces turn into a hard one, one-click unsubscribe headers, hourly and daily SMTP limits.

## Part 37 — Deeper campaign analytics

- **Opens over time.** Each sent campaign's page shows a bar per hour for the first 48 hours (unique opens) and how many of the opens came in the first hour.
- **Compare campaigns.** Reports → Compare campaigns: pick 2 to 4 sent campaigns and see sent, opened, clicked, bounced and unsubscribed side by side, with the best value on each measure marked. Ties and campaigns with nothing sent never get a "Best" badge.
- **Best time to send.** The Reports page shows the hour of day (in your time zone) with the most opens, once there are at least 20 opens in the period.
- Calculations live in `app/Services/CampaignAnalytics.php`, tested in `tests/analytics_test.php`. No schema change.

## Part 38 — Segments

- **Segments** (Contacts → Groups → Segments). A segment is a saved set of conditions that narrows the groups chosen for a campaign: opened or clicked an email in the last N days, was sent email but opened/clicked nothing, joined in/before the last N days, not emailed for N days, is (not) in another group, came from (manual/import/form/api), email domain, company contains, custom field equals. "All" or "any" condition can match. A "Count matching contacts" button shows the number before saving.
- **In a campaign**, step 2 has an optional segment list. The audience is: subscribed, not on the do-not-email list, in a chosen group, **and** matching the segment. The recipient list is frozen when sending starts, as before. Repeating campaigns keep their segment. Deleting a segment sends its unsent campaigns to the whole groups.
- Every typed value reaches MySQL as a bound parameter (the custom field path too, restricted to letters, numbers and underscore); `%` and `_` typed by the user are escaped for LIKE. A saved segment with an unknown condition matches nobody rather than everybody.
- Migration `033_segments.sql` adds `segments` and `campaigns.segment_id` (both in `schema.sql`). Rules in `app/Services/SegmentRules.php`, tests in `tests/segment_test.php`.

## Part 39 — Check before sending

A **Check before sending** button sits under the email editor (campaigns, templates, compose). It posts the subject and body to `POST /content-check` and lists plain-language advice with a 0–100 score (≤15 good, ≤40 could be better, above that likely to be filtered).

Rules live in `app/Services/ContentCheck.php` (pure, tested in `tests/content_check_test.php`): empty/long/shouting subjects, fake "Re:", emoji, spam words, image-only or very short bodies, HTML over ~100 KB (Gmail clipping), too many links, URL shorteners, IP links, link text that shows a different site than it opens, http links, script/form tags, hidden text, images without alt/relative/embedded, unbalanced `{{ }}`. Advice sentences are translated in all 11 languages.

These are rules of thumb. Gmail and Outlook use many more signals, so a good score is not a promise of inbox delivery.

## Part 40 — Full backup and restore

`php tools/backup.php` makes one `storage/backups/temailbox-<date>.tar.gz` with a `mysqldump` of the database, `.env`, `config/config.php`, `config/installed.lock` and `storage/uploads`, then keeps the newest 14 (`--keep=N`, `--dir=PATH`). The database password is passed to `mysqldump` through the environment, not the command line. `docs/BACKUP.md` has the cron line and the restore steps. On the vendor site the license private key in `.env` is the most important thing to keep a second copy of: losing it locks out every installed customer copy.

The script was tested with a stand-in `mysqldump`; it has not been run against a real MySQL server.

## Part 41 — Referral (affiliate) codes

A coupon can now also name a **referrer** (name, optional email, optional commission up to 50%). Admin → Coupons shows, per referral code, how much money paid purchases with that code brought in, the commission owed (rounded down, refunded payments excluded) and a share link `https://your-site/buy?ref=CODE` that pre-fills the coupon box at checkout. Rules are in `app/Services/ReferralRules.php` (`tests/referral_test.php`); migration `034_referral_coupons.sql`.

Commission is only calculated and shown; paying the referrer is done by you outside the app.

## Part 42 — In-app Help

A **Help** link in the sidebar (Account group) opens `/help`: an eight-step quick guide from connecting a sending account to backups, each step linking to the right page. The text lives in `HelpController::STEPS` and is translated into all 11 languages (`tests/lang_test.php` checks every step).

## Part 43 — Visual email builder

In the email editor (campaigns, templates, compose) a **Visual builder** switch lets people build an email from blocks (heading, text, image, button, divider, spacer, footer with unsubscribe link) instead of writing HTML. Blocks can be dragged (or moved with the arrow buttons), and the main colour and page background are changeable.

The browser only edits the block list. The HTML is always made on the server by `app/Services/EmailBlocks.php` (table layout with inline styles, escaped text, only https/http/mailto/merge-tag links, image addresses must be http(s)), through `POST /builder/render`. The block list is stored inside the HTML as a comment, so a saved design opens again in the builder (`/builder/import`); hand-written HTML is never converted, and the builder asks before replacing it. Tests: `tests/email_blocks_test.php`, including a check that builder output scores clean in the "Check before sending" rules.

Checked in a real Chromium (add, edit, up/down, drag and drop, error message for a bad address, quick submit, reopening a saved design, switching back to HTML). Not checked: touch-screen dragging (the arrow buttons are the fallback), and the Arabic right-to-left layout.

## Part 44 — Setup check and Platform status translated

The Setup check (Settings) and the vendor Admin → Platform status now come out in the user's language: group names, row labels and the advice text (90 texts, e.g. "Cron: sending queue", HTTPS/debug/.env warnings, "Last ran 5 min ago"). `tests/lang_test.php` checks them. Still English by design: the staff-facing "New contact message" email to the vendor's own staff, raw server/mail error text, and the server-reported value lines (PHP version, upload limits).

## Part 45 — Campaigns redesign

- **List** (`campaigns/index.php`): status chips with live counts (hidden when empty), and each campaign as a card with a colour rail by status, subject, when, repeat, progress (sent / total with a bar) and open rate; the whole card is clickable. New `Campaign::statusCounts()`.
- **Form** (`campaigns/form.php`): a step bar (Message, Who receives it, Sending, When) that highlights as you scroll, numbered sections, group choices that light up when ticked, delivery mode as three option cards, a sticky Save bar, and a **Summary** panel that updates live (subject, up to N subscribed contacts, sending account, when). The Save button names the chosen action (Save as draft / Send as soon as possible / Schedule for later). Field names are unchanged.
- **Report** (`campaigns/show.php`): four large figures (Sent, Opened, Clicked, Bounced with rates) and a quieter line for Delivered, Failed, Unsubscribed, Skipped.

Styles are the `.cp-*` block at the end of `public/assets/css/app.css` and follow the Lagoon/Harbour colours and dark mode. The summary and step bar were tested in Chromium; the final look with Bootstrap itself was not seen (the CDN is not reachable from the build machine), so please check the pages in your browser, in light and dark mode and on a phone.

## Part 46 — Template thumbnails

The Templates page shows a live miniature of every email on its card (a sandboxed, script-free iframe scaled to half size, loaded lazily). The list now loads the HTML of up to 120 templates (search results too) instead of 500 titles.

## Part 47 — Real-server smoke test

`php tools/sql_smoke.php` runs the database-heavy code against a real MySQL/MariaDB server in a throw-away database: loads `schema.sql`, replays every migration, inserts sample rows, then runs the campaign list/count queries, all 13 segment types (including the JSON custom-field filter), analytics and suppression handling, and prints `ok`/`FAIL` per step. `docs/REAL_MYSQL_TEST.md` is a 20-minute checklist (smoke test, install, click-through, cron, Paystack, backup). The script itself could only be syntax-checked here, because the build machine has no MySQL server.

## Part 48: Visual builder, Elementor style, and roomier campaign form

- **Full-screen builder.** "Open visual builder" (campaign and template forms) opens an editor that covers the page: the live email in the middle, a left panel with three tabs (Blocks, Settings for the selected block, Design). Click a block in the email to edit it; a small toolbar floats on it (up, down, duplicate, delete). Blocks can be dragged from the palette into the email and re-ordered by dragging inside it. Undo/redo (50 steps, Ctrl+Z / Ctrl+Y), desktop/mobile preview, Esc or Done to close.
- **Spacing per block.** Every block has its own top, right, bottom and left spacing (0–96 px, with a "link all sides" switch) and background colour. Headings and text get size and colour; images get width and rounded corners; buttons get corner radius and full width; footers get size.
- **Same safe design.** The browser only edits a list of blocks. `EmailBlocks` on the server (`/builder/render`) makes the HTML, so the saved email never contains editor tags (`data-bid` is only in the preview). Designs made with the older builder still open (missing fields get the old look).
- **Campaign form.** A/B subject, attachments and sending speed now live in pop-up windows, with a badge/summary on the page. Field names did not change.
- Files: `public/assets/js/builder.js`, `.vb-*` CSS in `app.css`, `app/Services/EmailBlocks.php`, `app/Views/partials/editor.php`. Translations: 28 new texts in 11 languages (1858 per language).
- Verified in headless Chromium: open, select, edit text/spacing/size, undo/redo, add/duplicate/delete/move, palette drag, mobile width, error on a bad link, Done, reopen. Not verified: Bootstrap look (CDN blocked in the sandbox), touch dragging, Arabic RTL layout, the real Bootstrap pop-ups.

### Part 48b: campaign form layout
The campaign form no longer has a summary side panel or numbered steps. Name, template and subject are grouped behind an **Edit details** button (the page shows the name and subject as one line). **Who receives it**, **Sending** and **When** are three compact rows, each with a one-line summary and a **Change** button that opens a pop-up. A field that fails validation inside a hidden panel or pop-up opens it automatically. The Save bar stays at the bottom.

### Part 48c: stylesheet cache
`asset()` now adds `?v=<file time and size>`, so after an update the browser loads the new CSS/JS instead of an old cached copy (an old cached `app.css` made the new campaign form and builder look unstyled).

### Part 49: more builder blocks and tools; campaign details back as before
- The campaign form shows name, template and subject normally again (no hidden panel). Who receives it / Sending / When stay as rows with pop-ups.
- New blocks: **Quote, List (bulleted or numbered), Columns (two), Social buttons, Coupon, Video (thumbnail + link), Menu (links)**. Every link and image address is checked by the server like before.
- New tools: **Layers** list (click to select, drag to re-order), **merge-field buttons** under text fields, Ctrl+D to duplicate, and **Design** options for font, email width, email background and corner radius.
- 24 new texts translated into 11 languages (1884 per language).

## Part 50: renamed to TEmailBox (a product of TechEmpery)
- The product is now **TEmailBox**, the vendor site is **temailbox.com**, and the company is **TechEmpery** ("A product of TechEmpery" shows in the page footers). The default app name is TEmailBox; installs that still have the old name saved show the new one.
- Technical names changed with it: database name in `database/schema.sql` (`temailbox`), package files (`temailbox-hosted.zip`, `temailbox-selfhosted.zip`), backup files, cron lock names, the webhook header (`X-TEmailBox-Signature`), and the folder name inside the packages (`temailbox/`).
- Old template backups (`temail-templates`) still import.
- **Before you go live:** set `APP_URL`, `MAIL_FROM` and `CONTACT_TO` in `.env` to temailbox.com; change the Paystack webhook URL to `https://temailbox.com/api/paystack/webhook`; rebuild the packages with `php tools/build_editions.php --server=https://temailbox.com`. Customers on an older build keep working only if their licence server address still answers, so point temail.com's old address to the new one if it was ever used.
- If you already created a database named `temail`, you do not need to rename it: the name comes from `.env`.

### Part 51: logo
Logo files are in `public/assets/brand/` (SVG, PNG, favicon). The sidebar, sign-in pages and browser tab now use them. Teal `#0f766e`, navy `#0f2a35`, amber `#f59e0b`; wordmark in Inter Bold (outlined, so no font is needed).
