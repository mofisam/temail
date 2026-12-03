-- Run once on a database that was installed BEFORE part 3 (fresh installs already have it).
-- phpMyAdmin: select your database, open the SQL tab, paste and run.
ALTER TABLE campaigns
  ADD COLUMN last_error VARCHAR(500) NULL COMMENT 'why it paused/stalled, shown on the report page'
  AFTER completed_at;
