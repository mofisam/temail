-- Part 29: outbound webhooks (delivered, opened, clicked, bounced, unsubscribed events sent to the owner's own URL).
CREATE TABLE webhooks (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  label            VARCHAR(80) NOT NULL,
  url              VARCHAR(500) NOT NULL,
  secret_enc       TEXT NOT NULL COMMENT 'signing secret, encrypted',
  events           VARCHAR(200) NOT NULL COMMENT 'comma list of event types',
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  last_event_id    BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'email_events cursor: everything up to here has been handled',
  failures         INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'consecutive failures',
  next_attempt_at  DATETIME NULL,
  last_status      INT NULL,
  last_error       VARCHAR(255) NULL,
  last_success_at  DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user (user_id),
  INDEX idx_active (is_active, next_attempt_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
