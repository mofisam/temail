-- Part 21: mid-term plan upgrades (hosted/vendor site).

ALTER TABLE payments
ADD COLUMN upgrade_token_id INT UNSIGNED NULL
AFTER coupon_id;

ALTER TABLE payments
MODIFY COLUMN upgrade_token_id INT UNSIGNED NULL
COMMENT 'set when this payment moves an existing license to a bigger plan';

ALTER TABLE payments ADD COLUMN upgrade_from_plan_id INT UNSIGNED NULL AFTER upgrade_token_id;