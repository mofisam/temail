-- Run once on installs made before part 8.
-- Files attached to a campaign are removed with it (the app deletes the files on disk first).
ALTER TABLE attachments ADD INDEX idx_att_campaign (campaign_id), ADD CONSTRAINT fk_att_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE;
