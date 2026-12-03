-- Part 13: tamper reports from self-hosted copies, and Paystack payments (hosted edition).
ALTER TABLE license_activations ADD COLUMN integrity_status VARCHAR(20) NULL COMMENT 'ok, modified, no_manifest, ... as reported by the copy' AFTER app_version;
ALTER TABLE license_activations ADD COLUMN integrity_detail VARCHAR(500) NULL AFTER integrity_status;
CREATE TABLE payments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference     VARCHAR(64) NOT NULL UNIQUE COMMENT 'our Paystack transaction reference',
  access_key    CHAR(32) NOT NULL UNIQUE COMMENT 'secret in the buyer receipt link',
  email         VARCHAR(190) NOT NULL,
  buyer_name    VARCHAR(120) NOT NULL,
  plan_id       INT UNSIGNED NOT NULL,
  edition       ENUM('hosted','selfhosted') NOT NULL DEFAULT 'hosted',
  amount_minor  BIGINT UNSIGNED NOT NULL COMMENT 'price at checkout time, in kobo/cents',
  currency      CHAR(3) NOT NULL DEFAULT 'NGN',
  status        ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
  gateway_id    VARCHAR(40) NULL COMMENT 'Paystack transaction id',
  channel       VARCHAR(30) NULL,
  token_id      INT UNSIGNED NULL,
  token_enc     TEXT NULL COMMENT 'the license token, encrypted, so the buyer can open the receipt again',
  ip_address    VARCHAR(45) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at       DATETIME NULL,
  INDEX idx_pay_status (status, created_at),
  INDEX idx_pay_email (email),
  FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;
