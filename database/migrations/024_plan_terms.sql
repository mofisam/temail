-- Part 32: a plan can be sold for several lengths, each with its own price (for example 30 days and 365 days).
-- The plan's own price and duration_days stay as its main length; extra lengths live here.
CREATE TABLE plan_terms (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id   INT UNSIGNED NOT NULL,
  days      INT UNSIGNED NOT NULL,
  price     DECIMAL(10,2) NOT NULL,
  UNIQUE KEY uq_plan_days (plan_id, days),
  FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE license_tokens ADD COLUMN term_days INT UNSIGNED NULL COMMENT 'length that was bought; overrides the plan length when the license starts';
ALTER TABLE payments ADD COLUMN term_days INT UNSIGNED NULL COMMENT 'length that was bought (NULL = the plan length)';
