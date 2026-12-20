-- Part 33: vendor staff live in their own tables, away from customer accounts (hosted edition only).
CREATE TABLE staff_roles (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(60) NOT NULL UNIQUE,
  permissions TEXT NOT NULL COMMENT 'JSON list of permission keys; ["*"] = everything',
  is_founder  TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the all-powerful role; cannot be edited or deleted',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE staff (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(120) NOT NULL,
  email          VARCHAR(190) NOT NULL UNIQUE,
  password_hash  VARCHAR(255) NOT NULL,
  role_id        INT UNSIGNED NOT NULL,
  status         ENUM('active','suspended') NOT NULL DEFAULT 'active',
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  totp_secret_enc TEXT NULL,
  totp_last_step BIGINT NULL,
  recovery_codes_json TEXT NULL,
  failed_logins  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until   DATETIME NULL,
  session_epoch  INT UNSIGNED NOT NULL DEFAULT 0,
  last_login_at  DATETIME NULL,
  last_login_ip  VARCHAR(45) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (role_id) REFERENCES staff_roles(id)
) ENGINE=InnoDB;
CREATE TABLE staff_log (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_id   INT UNSIGNED NULL,
  staff_name VARCHAR(120) NULL COMMENT 'kept even if the person is removed later',
  action     VARCHAR(60) NOT NULL,
  target     VARCHAR(40) NULL,
  target_id  INT UNSIGNED NULL,
  detail     VARCHAR(500) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_stafflog_time (created_at),
  INDEX idx_stafflog_staff (staff_id, created_at)
) ENGINE=InnoDB;
INSERT IGNORE INTO staff_roles (name, permissions, is_founder) VALUES
  ('Founder', '["*"]', 1),
  ('Finance', '["payments","refunds","coupons","plans","status"]', 0),
  ('Support', '["users","tokens","installations","status"]', 0),
  ('Release manager', '["releases","installations","status"]', 0);
INSERT IGNORE INTO staff (name, email, password_hash, role_id, status, totp_secret_enc, totp_last_step, recovery_codes_json, must_change_password)
  SELECT name, email, password_hash, (SELECT id FROM staff_roles WHERE is_founder = 1 LIMIT 1), 'active', totp_secret_enc, totp_last_step, recovery_codes_json, 0
    FROM users WHERE role = 'super_admin';
DELETE FROM users WHERE role = 'super_admin';
ALTER TABLE users MODIFY role ENUM('owner','member') NOT NULL DEFAULT 'owner';
