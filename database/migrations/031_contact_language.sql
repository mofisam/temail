-- Public contact form (vendor site only) and a language choice per user.
CREATE TABLE IF NOT EXISTS contact_messages (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(120) NOT NULL,
  email            VARCHAR(190) NOT NULL,
  topic            VARCHAR(20) NOT NULL DEFAULT 'other',
  message          TEXT NOT NULL,
  status           ENUM('new','answered','closed') NOT NULL DEFAULT 'new',
  lang             VARCHAR(8) NULL,
  ip_address       VARCHAR(45) NULL,
  reply            TEXT NULL,
  replied_by_name  VARCHAR(120) NULL,
  replied_at       DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_contact_status (status, created_at),
  INDEX idx_contact_ip (ip_address, created_at),
  INDEX idx_contact_email (email, created_at)
) ENGINE=InnoDB;
ALTER TABLE users ADD COLUMN language VARCHAR(8) NULL DEFAULT NULL;
UPDATE staff_roles SET permissions = REPLACE(permissions, '"users"', '"users","messages"') WHERE name = 'Support' AND permissions NOT LIKE '%messages%';
