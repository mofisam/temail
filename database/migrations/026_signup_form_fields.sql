-- Part 32: sign-up forms can ask extra questions (stored with each contact as custom fields).
ALTER TABLE signup_forms ADD COLUMN extra_fields TEXT NULL COMMENT 'JSON list of extra questions: key, label, type, required, options';
