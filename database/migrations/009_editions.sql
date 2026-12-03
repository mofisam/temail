-- Run once on installs made before part 10 (hosted edition).
ALTER TABLE license_tokens ADD COLUMN edition ENUM('hosted','selfhosted') NOT NULL DEFAULT 'hosted' COMMENT 'where this token may be used' AFTER token_hint;
ALTER TABLE license_activations MODIFY user_id INT UNSIGNED NULL COMMENT 'NULL for self-hosted copies, which have no account on this server';
ALTER TABLE license_activations ADD COLUMN instance_id CHAR(32) NULL COMMENT 'random id of a self-hosted installation' AFTER domain;
ALTER TABLE license_activations ADD COLUMN app_version VARCHAR(20) NULL AFTER instance_id;
CREATE TABLE license_api_hits (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  ok         TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_hits_ip (ip_address, created_at)
) ENGINE=InnoDB;
