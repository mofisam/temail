-- Run once on installs made before part 5.
ALTER TABLE contacts MODIFY status ENUM('subscribed','pending','unsubscribed','bounced','complained','blocked') NOT NULL DEFAULT 'subscribed';
ALTER TABLE contacts ADD COLUMN confirm_sent_at DATETIME NULL COMMENT 'last double opt-in email, for cooldown' AFTER last_emailed_at;
CREATE TABLE IF NOT EXISTS signup_hits (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address  VARCHAR(45) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip (ip_address, created_at)
) ENGINE=InnoDB;
