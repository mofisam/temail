ALTER TABLE coupons
  ADD COLUMN referrer_name       VARCHAR(120) NULL COMMENT 'set = this is a referral code; who brought the buyer',
  ADD COLUMN referrer_email      VARCHAR(190) NULL,
  ADD COLUMN commission_percent  DECIMAL(5,2) NULL COMMENT 'share of money received that the referrer is owed';
