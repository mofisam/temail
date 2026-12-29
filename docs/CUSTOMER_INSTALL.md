# TEmailBox: installation guide (self-hosted)

You need: a domain with an SSL certificate (https), PHP 8.2 or newer, MySQL/MariaDB, and the ability to add cron jobs. Most shared hosting and any VPS qualify.

## 1. Upload
1. Create an empty MySQL database and a database user for it (your hosting panel's "MySQL Databases").
2. Upload and unzip the TEmailBox package.
3. Make the web address of your domain point to the **`public`** folder inside it. On shared hosting where you cannot change this, keep the files in the main folder: the included `.htaccess` forwards everything to `public`.
4. Make the `config`, `storage/logs` and `storage/uploads` folders writable (permission 775).

## 2. Install
Open your domain in a browser. Enter the database details and the name, email and password for **your owner account**, then press Install. The installer locks itself when it is done.

## 3. Activate your license
Sign in. You will be taken to the **License** page. Paste the token you received from the vendor and press Activate. The token is tied to this domain. Your copy contacts the vendor's server to confirm it, so the server needs internet access.

## 4. Add the cron jobs
In your hosting panel's "Cron jobs", add the four lines shown under **Settings → Setup check** (the path to PHP may be `/usr/bin/php` or `/usr/local/bin/php`):

```
* * * * *    php /path/to/temailbox/cron/send_queue.php
*/5 * * * *  php /path/to/temailbox/cron/fetch_mail.php
*/5 * * * *  php /path/to/temailbox/cron/autoresponders.php
* * * * *  php /path/to/temailbox/cron/webhooks.php
0 */6 * * *  php /path/to/temailbox/cron/license_check.php
```
Without cron nothing is sent and the license cannot be re-confirmed.

## 5. Set up sending
1. **Settings → Sending:** add your SMTP account and press the test button.
2. **Settings → Receiving:** add your mailbox (IMAP) to use the inbox and catch bounces.
3. **Settings → Deliverability:** follow the checks for SPF, DKIM and DMARC so your mail reaches inboxes.
4. Open **Settings → Setup check** until nothing is red.

## Good to know
* **Moving to another domain:** open License → **Release license**, move the site, then enter the token on the new domain. If the old site is gone, ask the vendor to reset the domain.
* **If the license shows "could not be re-checked":** the server could not reach the vendor for 3 days. Check the internet connection, that the cron job exists, and the server's date and time, then press **Check license now**.
* **Back up** the database and the `storage/uploads` folder regularly.
* **Updates:** upload the new files over the old ones (never overwrite `.env` or `config/config.php`), then run any new files from `database/migrations/` that the vendor lists.

## Please do not edit program files

TEmailBox checks its own program files against a signed list and tells the vendor if any differ. Normal settings (`.env`, `config/config.php`, `.htaccess`, uploads) are fine to change. If you edit anything under `app/`, `public/` or `cron/`, the license may stop working. To restore, upload the original files from your download again.

## Team members and renewing
- Add people under **Settings → Team** (invite link, role, and which SMTP accounts and mailboxes they may use). The number of seats depends on your plan.
- Renew from **License → Renew**; your license is extended after payment and no re-install is needed.
