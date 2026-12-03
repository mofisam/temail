-- Run once on installs made before part 4.
ALTER TABLE mailboxes ADD COLUMN uid_validity BIGINT UNSIGNED NULL COMMENT 'IMAP UIDVALIDITY the last_uid belongs to' AFTER last_uid;
ALTER TABLE inbox_messages MODIFY imap_uid BIGINT UNSIGNED NULL COMMENT 'NULL for messages sent from the app';
