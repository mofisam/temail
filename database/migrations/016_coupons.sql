-- Part 20: discount coupons (hosted/vendor site).
CREATE TABLE coupons (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code       VARCHAR(40) NOT NULL UNIQUE,
  kind       ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value      DECIMAL(10,2) NOT NULL COMMENT 'percent: 1-99; fixed: amount off, in the checkout currency',
  plan_id    INT UNSIGNED NULL COMMENT 'NULL = any plan',
  max_uses   INT UNSIGNED NULL COMMENT 'NULL = unlimited; counted on PAID payments',
  expires_at DATETIME NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  note       VARCHAR(190) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL
) ENGINE=InnoDB;
ALTER TABLE payments ADD COLUMN coupon_id INT UNSIGNED NULL AFTER renews_token_id;
ALTER TABLE payments ADD COLUMN discount_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER amount_minor;
