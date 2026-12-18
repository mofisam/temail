-- Part 32: vendor uploads the customer package here; buyers of a self-hosted license download it from their receipt.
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
ALTER TABLE payments ADD COLUMN downloads SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'times the package was downloaded with this receipt';
