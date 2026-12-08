-- Part 25: "sign out everywhere". Raising the number ends every other signed-in session of that person.
ALTER TABLE users ADD COLUMN session_epoch INT UNSIGNED NOT NULL DEFAULT 0 AFTER recovery_codes_json;
