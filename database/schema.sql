-- =====================================================================
--  TEmailBox (working name) - Bulk mailing platform
--  Stack: PHP 8.2+ / MySQL (mysqli) / MVC
--  Charset: utf8mb4, Engine: InnoDB
-- =====================================================================

CREATE DATABASE IF NOT EXISTS temailbox
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE temailbox;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. ACCESS CONTROL & LICENSING
-- ---------------------------------------------------------------------

-- Plans define limits. A token is tied to a plan (or has custom limits).
CREATE TABLE plans (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name              VARCHAR(80)  NOT NULL,
  max_contacts      INT UNSIGNED NOT NULL DEFAULT 1000,
  max_emails_month  INT UNSIGNED NOT NULL DEFAULT 5000,
  max_smtp_accounts TINYINT UNSIGNED NOT NULL DEFAULT 1,
  max_team_members  TINYINT UNSIGNED NOT NULL DEFAULT 1,
  price             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  duration_days     INT UNSIGNED NULL COMMENT 'NULL = lifetime',
  is_active         TINYINT(1) NOT NULL DEFAULT 1,
  allow_selfhost    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = may be bought and activated on a customer''s own domain',
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Tokens YOU generate (admin). Store only a hash; show the raw token once.
CREATE TABLE license_tokens (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash     CHAR(64) NOT NULL UNIQUE COMMENT 'SHA-256 of raw token',
  token_hint     VARCHAR(12) NOT NULL COMMENT 'last 4-6 chars, for admin display',
  plan_id        INT UNSIGNED NOT NULL,
  issued_to      VARCHAR(190) NULL COMMENT 'name/email of buyer',
  edition        ENUM('hosted','selfhosted') NOT NULL DEFAULT 'hosted' COMMENT 'where this token may be used',
  grant_type     ENUM('paid','granted','trial') NOT NULL DEFAULT 'paid',
  payment_ref    VARCHAR(120) NULL,
  max_activations TINYINT UNSIGNED NOT NULL DEFAULT 1,
  term_days      INT UNSIGNED NULL COMMENT 'length that was bought; overrides the plan length when the license starts',
  status         ENUM('unused','active','suspended','revoked','expired') NOT NULL DEFAULT 'unused',
  activated_at   DATETIME NULL,
  expires_at     DATETIME NULL,
  notes          VARCHAR(255) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;

-- Which user/domain/machine a token is bound to.
CREATE TABLE license_activations (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_id     INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NULL COMMENT 'NULL for self-hosted copies, which have no account on this server',
  domain       VARCHAR(190) NULL,
  instance_id  CHAR(32) NULL COMMENT 'random id of a self-hosted installation',
  app_version  VARCHAR(20) NULL,
  integrity_status VARCHAR(20) NULL COMMENT 'ok, modified, no_manifest, ... as reported by the copy',
  integrity_detail VARCHAR(500) NULL,
  ip_address   VARCHAR(45)  NULL,
  owner_name   VARCHAR(120) NULL COMMENT 'who installed it, as reported by the copy',
  owner_email  VARCHAR(190) NULL,
  owner_company VARCHAR(120) NULL,
  owner_reported_at DATETIME NULL,
  last_check_at DATETIME NULL,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (token_id) REFERENCES license_tokens(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE license_reminders (
  token_id   INT UNSIGNED NOT NULL,
  kind       VARCHAR(10) NOT NULL COMMENT 'd14, d3 or expired',
  expires_on DATE NOT NULL COMMENT 'the expiry this reminder was about; a renewal changes it, so reminders start again',
  sent_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (token_id, kind, expires_on),
  FOREIGN KEY (token_id) REFERENCES license_tokens(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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
  referrer_name       VARCHAR(120) NULL COMMENT 'set = this is a referral code; who brought the buyer',
  referrer_email      VARCHAR(190) NULL,
  commission_percent  DECIMAL(5,2) NULL COMMENT 'share of money received that the referrer is owed',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference     VARCHAR(64) NOT NULL UNIQUE COMMENT 'our Paystack transaction reference',
  access_key    CHAR(32) NOT NULL UNIQUE COMMENT 'secret in the buyer receipt link',
  email         VARCHAR(190) NOT NULL,
  buyer_name    VARCHAR(120) NOT NULL,
  plan_id       INT UNSIGNED NOT NULL,
  term_days     INT UNSIGNED NULL COMMENT 'length that was bought (NULL = the plan length)',
  downloads     SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'times the package was downloaded with this receipt',
  edition       ENUM('hosted','selfhosted') NOT NULL DEFAULT 'hosted',
  amount_minor  BIGINT UNSIGNED NOT NULL COMMENT 'price at checkout time, in kobo/cents',
  discount_minor INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'already taken off amount_minor by a coupon',
  currency      CHAR(3) NOT NULL DEFAULT 'NGN',
  status        ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  gateway_id    VARCHAR(40) NULL COMMENT 'Paystack transaction id',
  channel       VARCHAR(30) NULL,
  token_id      INT UNSIGNED NULL,
  renews_token_id INT UNSIGNED NULL COMMENT 'set when this payment extends an existing license instead of creating one',
  coupon_id     INT UNSIGNED NULL,
  upgrade_token_id INT UNSIGNED NULL COMMENT 'set when this payment moves an existing license to a bigger plan',
  upgrade_from_plan_id INT UNSIGNED NULL,
  token_enc     TEXT NULL COMMENT 'the license token, encrypted, so the buyer can open the receipt again',
  ip_address    VARCHAR(45) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at       DATETIME NULL,
  emailed_at    DATETIME NULL COMMENT 'when the receipt email was sent',
  refunded_at   DATETIME NULL,
  INDEX idx_pay_status (status, created_at),
  INDEX idx_pay_email (email),
  FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;

-- Which files from database/migrations/ have been applied (filled by the installer and Settings → Updates).
CREATE TABLE schema_migrations (
  filename   VARCHAR(100) NOT NULL PRIMARY KEY,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Calls to the license API (self-hosted copies checking in); used for rate limiting.
CREATE TABLE license_api_hits (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  ok         TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_hits_ip (ip_address, created_at)
) ENGINE=InnoDB;

-- Vendor staff (separate from customer accounts; not in the customer package)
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
CREATE TABLE contact_messages (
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
INSERT INTO staff_roles (name, permissions, is_founder) VALUES
  ('Founder', '["*"]', 1),
  ('Finance', '["payments","refunds","coupons","plans","status"]', 0),
  ('Support', '["users","messages","tokens","installations","status"]', 0),
  ('Release manager', '["releases","installations","status"]', 0);

-- ---------------------------------------------------------------------
-- 2. USERS
-- ---------------------------------------------------------------------

CREATE TABLE users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(120) NOT NULL,
  company        VARCHAR(120) NULL COMMENT 'account owners: company name; team members show their owner''s',
  email          VARCHAR(190) NOT NULL UNIQUE,
  password_hash  VARCHAR(255) NOT NULL COMMENT 'password_hash(PASSWORD_ARGON2ID)',
  role           ENUM('owner','member') NOT NULL DEFAULT 'owner',
  owner_id       INT UNSIGNED NULL COMMENT 'for team members: the account owner',
  team_role      ENUM('editor','viewer') NULL COMMENT 'members only: editor works in the account, viewer is read-only',
  license_token_id INT UNSIGNED NULL, -- @vendor
  timezone       VARCHAR(64) NOT NULL DEFAULT 'Africa/Lagos',
  language       VARCHAR(8) NULL DEFAULT NULL COMMENT 'interface language code; NULL = follow the browser',
  status         ENUM('active','suspended','pending') NOT NULL DEFAULT 'pending',
  email_verified_at DATETIME NULL,
  last_login_at  DATETIME NULL,
  failed_logins  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until   DATETIME NULL,
  totp_secret_enc TEXT NULL COMMENT 'encrypted authenticator secret; NULL = two-step sign-in is off',
  totp_last_step BIGINT NULL COMMENT 'last accepted 30-second step, so a code cannot be reused',
  recovery_codes_json TEXT NULL COMMENT 'sha256 hashes of unused recovery codes',
  session_epoch  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'raised to sign the person out of every other device',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (license_token_id) REFERENCES license_tokens(id) ON DELETE SET NULL, -- @vendor
  FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE member_access (
  member_id    INT UNSIGNED NOT NULL,
  kind         ENUM('smtp','mailbox') NOT NULL,
  resource_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (member_id, kind, resource_id),
  FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE team_invites (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id    INT UNSIGNED NOT NULL,
  email       VARCHAR(190) NOT NULL,
  name        VARCHAR(120) NOT NULL,
  team_role   ENUM('editor','viewer') NOT NULL DEFAULT 'editor',
  access_json VARCHAR(4000) NOT NULL DEFAULT '{"smtp":[],"mailbox":[]}' COMMENT 'sending accounts and mailboxes the member will get',
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  DATETIME NOT NULL,
  accepted_at DATETIME NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invite_owner (owner_id, accepted_at),
  FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE api_keys (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  label       VARCHAR(80) NOT NULL,
  key_hash    CHAR(64) NOT NULL UNIQUE,
  key_hint    CHAR(5) NOT NULL DEFAULT '' COMMENT 'last 5 characters, so people can recognise a key',
  rate_window INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'minute number of the current rate-limit window',
  rate_count  INT UNSIGNED NOT NULL DEFAULT 0,
  last_used_at DATETIME NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. SETTINGS
-- ---------------------------------------------------------------------

-- System-wide (admin) key/value settings: app name, license server, defaults
CREATE TABLE system_settings (
  setting_key   VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Per-user preferences: default from name, footer, tracking on/off, etc.
CREATE TABLE user_settings (
  user_id       INT UNSIGNED NOT NULL,
  setting_key   VARCHAR(100) NOT NULL,
  setting_value TEXT NULL,
  PRIMARY KEY (user_id, setting_key),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Sending identities (SMTP). Passwords stored ENCRYPTED (AES-256, app key in config).
CREATE TABLE smtp_accounts (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  label           VARCHAR(80) NOT NULL,
  from_name       VARCHAR(120) NOT NULL,
  from_email      VARCHAR(190) NOT NULL,
  reply_to        VARCHAR(190) NULL,
  host            VARCHAR(190) NOT NULL,
  port            SMALLINT UNSIGNED NOT NULL DEFAULT 587,
  encryption      ENUM('none','tls','ssl') NOT NULL DEFAULT 'tls',
  verify_cert     TINYINT(1) NOT NULL DEFAULT 1,
  username        VARCHAR(190) NOT NULL,
  password_enc    TEXT NOT NULL,
  daily_limit     INT UNSIGNED NOT NULL DEFAULT 500,
  hourly_limit    INT UNSIGNED NOT NULL DEFAULT 100,
  sent_today      INT UNSIGNED NOT NULL DEFAULT 0,
  warmup_started_at DATETIME NULL DEFAULT NULL,
  is_default      TINYINT(1) NOT NULL DEFAULT 0,
  is_verified     TINYINT(1) NOT NULL DEFAULT 0,
  last_test_at    DATETIME NULL,
  last_test_result TEXT NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Mailboxes to RECEIVE mail (IMAP/POP3). Also used to read bounces.
CREATE TABLE mailboxes (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  label           VARCHAR(80) NOT NULL,
  email           VARCHAR(190) NOT NULL,
  protocol        ENUM('imap','pop3') NOT NULL DEFAULT 'imap',
  host            VARCHAR(190) NOT NULL,
  port            SMALLINT UNSIGNED NOT NULL DEFAULT 993,
  encryption      ENUM('none','tls','ssl') NOT NULL DEFAULT 'ssl',
  verify_cert     TINYINT(1) NOT NULL DEFAULT 1,
  username        VARCHAR(190) NOT NULL,
  password_enc    TEXT NOT NULL,
  purpose         ENUM('inbox','bounces','both') NOT NULL DEFAULT 'inbox',
  smtp_account_id INT UNSIGNED NULL COMMENT 'used when replying from inbox',
  last_uid        BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'last fetched IMAP UID',
  uid_validity    BIGINT UNSIGNED NULL COMMENT 'IMAP UIDVALIDITY the last_uid belongs to',
  last_sync_at    DATETIME NULL,
  last_error      TEXT NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (smtp_account_id) REFERENCES smtp_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. CONTACTS & GROUPS
-- ---------------------------------------------------------------------

CREATE TABLE contact_groups (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  description  VARCHAR(255) NULL,
  color        CHAR(7) NOT NULL DEFAULT '#0d6efd',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_group (user_id, name),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE contacts (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  email         VARCHAR(190) NOT NULL,
  first_name    VARCHAR(100) NULL,
  last_name     VARCHAR(100) NULL,
  phone         VARCHAR(40)  NULL,
  company       VARCHAR(150) NULL,
  custom_fields JSON NULL COMMENT 'extra merge fields e.g. {"city":"Lagos"}',
  status        ENUM('subscribed','pending','unsubscribed','bounced','complained','blocked') NOT NULL DEFAULT 'subscribed',
  source        ENUM('manual','import','form','api') NOT NULL DEFAULT 'manual',
  bounce_count  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_emailed_at DATETIME NULL,
  confirm_sent_at DATETIME NULL COMMENT 'last double opt-in email, for cooldown',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_email (user_id, email),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- A contact can belong to many groups
CREATE TABLE contact_group_members (
  group_id   INT UNSIGNED NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  added_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (group_id, contact_id),
  FOREIGN KEY (group_id)   REFERENCES contact_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- CSV import history
CREATE TABLE contact_imports (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  group_id      INT UNSIGNED NULL,
  filename      VARCHAR(190) NOT NULL,
  total_rows    INT UNSIGNED NOT NULL DEFAULT 0,
  imported      INT UNSIGNED NOT NULL DEFAULT 0,
  duplicates    INT UNSIGNED NOT NULL DEFAULT 0,
  invalid       INT UNSIGNED NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Global do-not-email list per user (unsubscribes, hard bounces, manual blocks)
CREATE TABLE suppression_list (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  email      VARCHAR(190) NOT NULL,
  reason     ENUM('unsubscribed','hard_bounce','complaint','manual') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_email (user_id, email),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. TEMPLATES
-- ---------------------------------------------------------------------

CREATE TABLE templates (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  name        VARCHAR(150) NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  html_body   MEDIUMTEXT NOT NULL,
  text_body   MEDIUMTEXT NULL COMMENT 'plain-text fallback',
  category    VARCHAR(60) NULL,
  is_system   TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'starter templates you ship',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE attachments (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  template_id   INT UNSIGNED NULL,
  campaign_id   INT UNSIGNED NULL,
  original_name VARCHAR(190) NOT NULL,
  stored_name   VARCHAR(190) NOT NULL,
  mime_type     VARCHAR(100) NOT NULL,
  size_bytes    INT UNSIGNED NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. CAMPAIGNS, SCHEDULING & QUEUE
-- ---------------------------------------------------------------------

CREATE TABLE segments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  name        VARCHAR(100) NOT NULL,
  match_type  ENUM('all','any') NOT NULL DEFAULT 'all',
  conditions  JSON NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_segment_name (user_id, name),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE campaigns (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  name            VARCHAR(150) NOT NULL,
  kind            ENUM('bulk','direct') NOT NULL DEFAULT 'bulk' COMMENT 'direct = a one-to-one message from Compose',
  subject         VARCHAR(255) NOT NULL,
  subject_b       VARCHAR(255) NULL COMMENT 'second subject line; NULL = no A/B test',
  html_body       MEDIUMTEXT NOT NULL COMMENT 'snapshot of template at send time',
  text_body       MEDIUMTEXT NULL,
  template_id     INT UNSIGNED NULL,
  smtp_account_id INT UNSIGNED NOT NULL,
  status          ENUM('draft','scheduled','queued','sending','paused','completed','cancelled','failed') NOT NULL DEFAULT 'draft',
  scheduled_at    DATETIME NULL COMMENT 'stored in UTC',
  timezone        VARCHAR(64) NOT NULL DEFAULT 'Africa/Lagos',
  repeat_rule     ENUM('none','daily','weekly','monthly') NOT NULL DEFAULT 'none',
  repeat_until    DATETIME NULL,
  batch_size      SMALLINT UNSIGNED NOT NULL DEFAULT 50  COMMENT 'emails per cron run',
  delay_seconds   SMALLINT UNSIGNED NOT NULL DEFAULT 1   COMMENT 'throttle between emails',
  track_opens     TINYINT(1) NOT NULL DEFAULT 1,
  track_clicks    TINYINT(1) NOT NULL DEFAULT 1,
  total_recipients INT UNSIGNED NOT NULL DEFAULT 0,
  started_at      DATETIME NULL,
  completed_at    DATETIME NULL,
  last_error      VARCHAR(500) NULL COMMENT 'why it paused/stalled, shown on the report page',
  automation_step_id INT UNSIGNED NULL COMMENT 'set = hidden campaign that carries one autoresponder step; never completes',
  segment_id      INT UNSIGNED NULL COMMENT 'optional: narrows the chosen groups to contacts matching this segment',
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_due (status, scheduled_at),
  INDEX idx_automation (automation_step_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE SET NULL,
  FOREIGN KEY (segment_id) REFERENCES segments(id) ON DELETE SET NULL,
  FOREIGN KEY (smtp_account_id) REFERENCES smtp_accounts(id)
) ENGINE=InnoDB;

-- Files attached to a campaign go away with it (the files on disk are removed by the app first).
ALTER TABLE attachments ADD INDEX idx_att_campaign (campaign_id), ADD CONSTRAINT fk_att_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE;

-- Which groups a campaign targets
CREATE TABLE campaign_groups (
  campaign_id INT UNSIGNED NOT NULL,
  group_id    INT UNSIGNED NOT NULL,
  PRIMARY KEY (campaign_id, group_id),
  FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
  FOREIGN KEY (group_id)    REFERENCES contact_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One row per recipient per campaign = the send queue AND the delivery record
CREATE TABLE campaign_recipients (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id   INT UNSIGNED NOT NULL,
  contact_id    INT UNSIGNED NULL,
  email         VARCHAR(190) NOT NULL,
  variant       CHAR(1) NOT NULL DEFAULT 'a',
  tracking_id   CHAR(32) NOT NULL UNIQUE COMMENT 'random id used in pixel/click/unsub URLs',
  message_id    VARCHAR(255) NULL COMMENT 'Message-ID header, used to match bounces',
  status        ENUM('pending','processing','sent','delivered','bounced_soft','bounced_hard','failed','skipped','complained') NOT NULL DEFAULT 'pending',
  attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  error_message VARCHAR(500) NULL,
  smtp_response VARCHAR(500) NULL,
  next_attempt_at DATETIME NULL,
  sent_at       DATETIME NULL,
  delivered_at  DATETIME NULL,
  first_opened_at DATETIME NULL,
  open_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  click_count   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  unsubscribed_at DATETIME NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_queue (campaign_id, status, next_attempt_at),
  INDEX idx_msgid (message_id(120)),
  FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
  FOREIGN KEY (contact_id)  REFERENCES contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. TRACKING EVENTS
-- ---------------------------------------------------------------------

-- Links found in the campaign body, rewritten to /t/c/{tracking_id}/{link_id}
CREATE TABLE tracked_links (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  url         VARCHAR(2000) NOT NULL,
  click_total INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE email_events (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient_id  BIGINT UNSIGNED NOT NULL,
  campaign_id   INT UNSIGNED NOT NULL,
  event_type    ENUM('sent','delivered','open','click','bounce_soft','bounce_hard','complaint','unsubscribe') NOT NULL,
  link_id       INT UNSIGNED NULL,
  ip_address    VARCHAR(45) NULL,
  user_agent    VARCHAR(255) NULL,
  detail        VARCHAR(500) NULL COMMENT 'bounce diagnostic code etc.',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_campaign_type (campaign_id, event_type),
  FOREIGN KEY (recipient_id) REFERENCES campaign_recipients(id) ON DELETE CASCADE,
  FOREIGN KEY (campaign_id)  REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. INBOX (receiving mail)
-- ---------------------------------------------------------------------

CREATE TABLE inbox_messages (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  mailbox_id    INT UNSIGNED NOT NULL,
  imap_uid      BIGINT UNSIGNED NULL COMMENT 'NULL for messages sent from the app',
  message_id    VARCHAR(255) NULL,
  in_reply_to   VARCHAR(255) NULL,
  thread_key    CHAR(40) NULL COMMENT 'groups conversation',
  from_name     VARCHAR(190) NULL,
  from_email    VARCHAR(190) NOT NULL,
  to_emails     TEXT NULL,
  cc_emails     TEXT NULL,
  subject       VARCHAR(500) NULL,
  body_html     MEDIUMTEXT NULL,
  body_text     MEDIUMTEXT NULL,
  folder        ENUM('inbox','sent','archive','spam','trash') NOT NULL DEFAULT 'inbox',
  is_read       TINYINT(1) NOT NULL DEFAULT 0,
  is_starred    TINYINT(1) NOT NULL DEFAULT 0,
  has_attachments TINYINT(1) NOT NULL DEFAULT 0,
  related_campaign_id INT UNSIGNED NULL COMMENT 'set when this is a reply to a campaign',
  received_at   DATETIME NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mailbox_uid (mailbox_id, imap_uid),
  INDEX idx_user_folder (user_id, folder, received_at),
  FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (mailbox_id) REFERENCES mailboxes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE inbox_attachments (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id    BIGINT UNSIGNED NOT NULL,
  original_name VARCHAR(190) NOT NULL,
  stored_name   VARCHAR(190) NOT NULL,
  mime_type     VARCHAR(100) NOT NULL,
  size_bytes    INT UNSIGNED NOT NULL,
  FOREIGN KEY (message_id) REFERENCES inbox_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. EXTRA FEATURES
-- ---------------------------------------------------------------------

-- Public subscribe forms you can embed on any website
CREATE TABLE signup_forms (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  name          VARCHAR(120) NOT NULL,
  public_key    CHAR(32) NOT NULL UNIQUE,
  group_id      INT UNSIGNED NOT NULL,
  double_opt_in TINYINT(1) NOT NULL DEFAULT 1,
  success_message VARCHAR(255) NULL,
  extra_fields  TEXT NULL COMMENT 'JSON list of extra questions: key, label, type, required, options',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (group_id) REFERENCES contact_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Automated sequences (welcome series, follow-ups): email 1, +2 days email 2...
CREATE TABLE autoresponders (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  name          VARCHAR(150) NOT NULL,
  trigger_group_id INT UNSIGNED NOT NULL COMMENT 'fires when contact joins this group',
  smtp_account_id INT UNSIGNED NOT NULL,
  include_existing TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = also enrol people already in the group when created',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (trigger_group_id) REFERENCES contact_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE autoresponder_steps (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  autoresponder_id INT UNSIGNED NOT NULL,
  step_order       TINYINT UNSIGNED NOT NULL,
  template_id      INT UNSIGNED NOT NULL,
  delay_hours      INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'wait after the previous step (step 1: after joining)',
  UNIQUE KEY uq_step (autoresponder_id, step_order),
  FOREIGN KEY (autoresponder_id) REFERENCES autoresponders(id) ON DELETE CASCADE,
  FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE autoresponder_progress (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  autoresponder_id INT UNSIGNED NOT NULL,
  contact_id       INT UNSIGNED NOT NULL,
  next_step        TINYINT UNSIGNED NOT NULL DEFAULT 1,
  next_run_at      DATETIME NOT NULL,
  status           ENUM('active','completed','stopped') NOT NULL DEFAULT 'active',
  UNIQUE KEY uq_enrol (autoresponder_id, contact_id),
  INDEX idx_due (status, next_run_at),
  FOREIGN KEY (autoresponder_id) REFERENCES autoresponders(id) ON DELETE CASCADE,
  FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. SYSTEM / OPERATIONS
-- ---------------------------------------------------------------------

CREATE TABLE activity_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(80) NOT NULL,
  entity_type VARCHAR(60) NULL,
  entity_id   INT UNSIGNED NULL,
  ip_address  VARCHAR(45) NULL,
  detail      VARCHAR(500) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE cron_runs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job         VARCHAR(60) NOT NULL COMMENT 'send_queue | fetch_inbox | process_bounces | autoresponders',
  started_at  DATETIME NOT NULL,
  finished_at DATETIME NULL,
  processed   INT UNSIGNED NOT NULL DEFAULT 0,
  errors      INT UNSIGNED NOT NULL DEFAULT 0,
  note        VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE password_resets (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE COMMENT 'sha256 of the link token; the token itself is never stored',
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user (user_id, created_at),
  INDEX idx_ip (ip_address, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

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

CREATE TABLE plan_terms (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id   INT UNSIGNED NOT NULL,
  days      INT UNSIGNED NOT NULL,
  price     DECIMAL(10,2) NOT NULL,
  UNIQUE KEY uq_plan_days (plan_id, days),
  FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE releases (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  version     VARCHAR(30) NOT NULL,
  notes       VARCHAR(500) NULL,
  file_name   VARCHAR(80) NOT NULL COMMENT 'random name inside storage/releases',
  size_bytes  BIGINT UNSIGNED NOT NULL,
  sha256      CHAR(64) NOT NULL,
  is_current  TINYINT(1) NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_release_version (version)
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email       VARCHAR(190) NULL,
  ip_address  VARCHAR(45) NOT NULL,
  success     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip (ip_address, created_at)
) ENGINE=InnoDB;

-- Public sign-up form submissions, for per-IP rate limiting
CREATE TABLE signup_hits (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_address  VARCHAR(45) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip (ip_address, created_at)
) ENGINE=InnoDB;

-- Monthly usage counter used to enforce plan limits
CREATE TABLE usage_counters (
  user_id     INT UNSIGNED NOT NULL,
  period      CHAR(7) NOT NULL COMMENT 'YYYY-MM',
  emails_sent INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, period),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- SEED DATA
-- ---------------------------------------------------------------------
INSERT INTO plans (name, max_contacts, max_emails_month, max_smtp_accounts, max_team_members, price, duration_days) VALUES
 ('Starter',   1000,   5000,  1, 1,  5.00, 30),
 ('Business', 10000,  50000,  3, 5, 25.00, 30),
 ('Lifetime', 50000, 200000, 10, 20, 199.00, NULL);

INSERT INTO system_settings (setting_key, setting_value) VALUES
 ('app_name', 'TEmailBox'),
 ('base_url', ''),
 ('license_mode', 'token'),
 ('registration_open', '0'),
 ('default_timezone', 'Africa/Lagos');
