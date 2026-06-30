-- v1263: Benutzerbezogene Mailidentität
-- Reply-To je Benutzer und optionaler Microsoft-365-Absender fuer Send As / Send on behalf.
ALTER TABLE users ADD COLUMN IF NOT EXISTS reply_to_email VARCHAR(190) NULL AFTER email;
ALTER TABLE users ADD COLUMN IF NOT EXISTS send_as_email VARCHAR(190) NULL AFTER reply_to_email;
ALTER TABLE users ADD COLUMN IF NOT EXISTS send_as_name VARCHAR(190) NULL AFTER send_as_email;
