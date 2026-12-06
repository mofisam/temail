-- Part 16: refunds. A refunded payment takes its license (or its renewal days) back.
ALTER TABLE payments MODIFY status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending';
ALTER TABLE payments ADD COLUMN refunded_at DATETIME NULL AFTER emailed_at;
