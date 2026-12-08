-- Part 24: A/B test of two subject lines (50/50 split decided per recipient).
ALTER TABLE campaigns ADD COLUMN subject_b VARCHAR(255) NULL COMMENT 'second subject line; NULL = no A/B test' AFTER subject;
ALTER TABLE campaign_recipients ADD COLUMN variant CHAR(1) NOT NULL DEFAULT 'a' AFTER email;
