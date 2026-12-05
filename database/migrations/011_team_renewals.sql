-- Part 14: team members with roles and per-member sender access, invitations, and license renewals through Paystack.
ALTER TABLE users ADD COLUMN team_role ENUM('editor','viewer') NULL COMMENT 'members only: editor works in the account, viewer is read-only' AFTER owner_id;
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
ALTER TABLE payments ADD COLUMN renews_token_id INT UNSIGNED NULL COMMENT 'set when this payment extends an existing license instead of creating one' AFTER token_id;
