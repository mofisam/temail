-- Part 34: only some plans may be self-hosted. Plans that already have self-hosted licenses keep that right.
ALTER TABLE plans ADD COLUMN allow_selfhost TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = may be bought and activated on a customer''s own domain';
UPDATE plans SET allow_selfhost = 1 WHERE id IN (SELECT DISTINCT plan_id FROM license_tokens WHERE edition = 'selfhosted');
