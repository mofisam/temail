# First real-server test (about 20 minutes)

Everything in this project was tested without a real MySQL server. Do this once, on the machine where you will host it, before real customers.

## 1. SQL smoke test (5 minutes)
1. Unpack the project, copy `.env.example` to `.env` and fill in `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` (a normal, empty database is fine).
2. Run: `php tools/sql_smoke.php`
   - It makes a throw-away database `<DB_NAME>_smoke`, loads `schema.sql`, replays all migrations, adds sample rows, runs campaign lists, every segment type, analytics and suppression queries, then drops the database.
   - If your MySQL user cannot create databases: make an empty one in your hosting panel and run `php tools/sql_smoke.php --db=thatname`.
3. Every line should say `ok`. **Copy every `FAIL` line and send it to me.** Also tell me the version line at the top (MySQL 5.7 / 8 / MariaDB 10.x).

## 2. Install (5 minutes)
Open `/install` in the browser and complete it. Then check:
- You can sign in, and Settings → Setup check shows no red rows (cron rows stay red until step 4).
- Settings → Updates says there is nothing to apply.

## 3. Click through (10 minutes)
Using the app as an owner, with a real SMTP account (Settings → Sending accounts → Test):
1. Create a group and add three contacts, one of them your own address. Import a small CSV.
2. Create a template with the **Visual builder**, press **Check before sending**, save it.
3. Create a segment (Groups → Segments), press Preview.
4. Create a campaign to the group, send a test to yourself, then "Send as soon as possible".
5. Run the cron by hand: `php cron/send_queue.php` (twice). Open the email, click a link, then open the campaign report: opens and clicks should appear and the 48-hour chart should show them.
6. Press Unsubscribe in the email, then check the contact is unsubscribed and the next campaign skips it.
7. Reports → Compare: pick two campaigns.
8. Switch the language (e.g. German, Arabic) and look over Dashboard, Campaigns, Templates, Settings.
9. Check the pages in dark mode and on a phone.

## 4. Cron (5 minutes)
Add the cron lines from the README, wait ten minutes, and check Setup check shows the cron rows green.

## 5. Vendor site only
Set `PAYSTACK_SECRET_KEY` (test key first) in `.env`, buy a plan from `/buy`, and confirm the receipt, token and license appear. Run `php tools/backup.php` once and open the archive.

## What to send me
Any `FAIL` line, any error page (the exact text), and a screenshot of anything that looks broken. Include the PHP and MySQL versions.
