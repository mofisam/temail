-- Run once on installs made before part 6.
ALTER TABLE campaigns ADD COLUMN automation_step_id INT UNSIGNED NULL COMMENT 'set = hidden campaign that carries one autoresponder step; never completes' AFTER last_error;
ALTER TABLE campaigns ADD INDEX idx_automation (automation_step_id);
ALTER TABLE autoresponders ADD COLUMN include_existing TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = also enrol people already in the group when created' AFTER smtp_account_id;
ALTER TABLE autoresponder_steps ADD UNIQUE KEY uq_step (autoresponder_id, step_order);
ALTER TABLE autoresponder_progress ADD UNIQUE KEY uq_enrol (autoresponder_id, contact_id);
ALTER TABLE autoresponder_progress ADD INDEX idx_due (status, next_run_at);
