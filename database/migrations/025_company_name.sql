-- Part 32: an account owner can give their company name; team members show under their owner's company in the admin.
ALTER TABLE users ADD COLUMN company VARCHAR(120) NULL;
