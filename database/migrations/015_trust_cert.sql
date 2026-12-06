-- Part 19: per-account "trust this server's certificate" (shared hosts often present a certificate for another name).
ALTER TABLE smtp_accounts ADD COLUMN verify_cert TINYINT(1) NOT NULL DEFAULT 1 AFTER encryption;
ALTER TABLE mailboxes ADD COLUMN verify_cert TINYINT(1) NOT NULL DEFAULT 1 AFTER encryption;
