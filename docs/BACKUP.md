# Backup and restore

## What to back up
1. The **database** (all your customers, contacts, campaigns, licenses).
2. `.env` (database password, Paystack key, license private key on the vendor site). Without the **license private key** on the vendor site, every installed customer copy stops working. Keep a second copy of it offline.
3. `config/config.php` and `config/installed.lock`.
4. `storage/uploads` (attachments).

The code itself is not part of the backup; you can always unpack the package again.

## Make a backup
On the server (needs `mysqldump` and `tar`):

    php tools/backup.php

It writes `storage/backups/temailbox-<date>.tar.gz` and keeps the newest 14 (`--keep=30` to change). Use `--dir=/home/you/backups` to store it outside the web folder.

Nightly at 02:30 from cron:

    30 2 * * * /usr/bin/php /path/to/temailbox/tools/backup.php >> /path/to/temailbox/storage/logs/backup.log 2>&1

**Copy backups off the server** (another machine or cloud storage). A backup on the same disk does not survive a lost server. The archive contains secrets, so keep it private.

## Restore
1. Install the code package on the new server and make an empty database.
2. Unpack the backup somewhere private: `tar -xzf temailbox-20270101-023000.tar.gz -C /tmp/restore`
3. Import: `mysql -u USER -p DBNAME < /tmp/restore/database.sql`
4. Copy `.env`, `config/config.php`, `config/installed.lock` into the project (update DB_* in `.env` if the new database differs) and `storage/uploads` into `storage/`.
5. Make sure the cron jobs exist again (see README) and sign in.

Test a restore on a spare database now and then; a backup you have never restored is only a hope.

## Customer copies
Self-hosted customers can run the same script on their server. Settings → Backup inside the app exports only contacts, groups and templates; it is not a full backup.
