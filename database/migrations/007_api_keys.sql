-- Run once on installs made before part 7.
ALTER TABLE api_keys ADD COLUMN key_hint CHAR(5) NOT NULL DEFAULT '' COMMENT 'last 5 characters, so people can recognise a key' AFTER key_hash;
ALTER TABLE api_keys ADD COLUMN rate_window INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'minute number of the current rate-limit window' AFTER key_hint;
ALTER TABLE api_keys ADD COLUMN rate_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER rate_window;
