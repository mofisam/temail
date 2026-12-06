-- Part 15: receipt emails and renewal reminders (hosted edition).
ALTER TABLE payments ADD COLUMN emailed_at DATETIME NULL COMMENT 'when the receipt email was sent' AFTER paid_at;
CREATE TABLE license_reminders (
  token_id   INT UNSIGNED NOT NULL,
  kind       VARCHAR(10) NOT NULL COMMENT 'd14, d3 or expired',
  expires_on DATE NOT NULL COMMENT 'the expiry this reminder was about; a renewal changes it, so reminders start again',
  sent_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (token_id, kind, expires_on),
  FOREIGN KEY (token_id) REFERENCES license_tokens(id) ON DELETE CASCADE
) ENGINE=InnoDB;
