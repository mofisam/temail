-- Part 30: Compose (one-to-one messages) reuse the campaign queue; 'direct' ones stay out of the campaign list and carry no unsubscribe footer.
ALTER TABLE campaigns ADD COLUMN kind ENUM('bulk','direct') NOT NULL DEFAULT 'bulk' AFTER name;
