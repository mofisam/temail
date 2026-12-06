-- Part 17: two-step sign-in (authenticator app) with recovery codes.
ALTER TABLE users ADD COLUMN totp_secret_enc TEXT NULL COMMENT 'encrypted authenticator secret; NULL = two-step sign-in is off' AFTER locked_until;
ALTER TABLE users ADD COLUMN totp_last_step BIGINT NULL COMMENT 'last accepted 30-second step, so a code cannot be reused' AFTER totp_secret_enc;
ALTER TABLE users ADD COLUMN recovery_codes_json TEXT NULL COMMENT 'sha256 hashes of unused recovery codes' AFTER totp_last_step;
