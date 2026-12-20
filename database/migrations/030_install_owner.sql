-- Part 34: who owns each self-hosted installation, as reported by the copy itself when it checks in.
ALTER TABLE license_activations ADD COLUMN owner_name VARCHAR(120) NULL;
ALTER TABLE license_activations ADD COLUMN owner_email VARCHAR(190) NULL;
ALTER TABLE license_activations ADD COLUMN owner_company VARCHAR(120) NULL;
ALTER TABLE license_activations ADD COLUMN owner_reported_at DATETIME NULL;
