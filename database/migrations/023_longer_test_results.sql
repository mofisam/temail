-- Part 31: connection test results now include step-by-step advice, which is longer than 255 characters.
ALTER TABLE smtp_accounts MODIFY last_test_result TEXT NULL;
ALTER TABLE mailboxes MODIFY last_error TEXT NULL;
