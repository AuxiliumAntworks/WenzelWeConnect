CREATE TABLE IF NOT EXISTS contact_data_completion_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_month CHAR(7) NOT NULL,
  trigger_source VARCHAR(20) NOT NULL DEFAULT 'cron',
  status VARCHAR(24) NOT NULL DEFAULT 'running',
  total_contacts INT UNSIGNED NOT NULL DEFAULT 0,
  incomplete_contacts INT UNSIGNED NOT NULL DEFAULT 0,
  missing_email_count INT UNSIGNED NOT NULL DEFAULT 0,
  missing_phone_count INT UNSIGNED NOT NULL DEFAULT 0,
  missing_salutation_count INT UNSIGNED NOT NULL DEFAULT 0,
  missing_first_name_count INT UNSIGNED NOT NULL DEFAULT 0,
  missing_last_name_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_user_count INT UNSIGNED NOT NULL DEFAULT 0,
  user_mail_status VARCHAR(24) DEFAULT NULL,
  user_mail_sent_count INT UNSIGNED NOT NULL DEFAULT 0,
  user_mail_failed_count INT UNSIGNED NOT NULL DEFAULT 0,
  superadmin_mail_status VARCHAR(24) DEFAULT NULL,
  superadmin_mail_recipients TEXT DEFAULT NULL,
  superadmin_mail_sent_at DATETIME DEFAULT NULL,
  error_message TEXT DEFAULT NULL,
  started_at DATETIME DEFAULT NULL,
  finished_at DATETIME DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contact_completion_month (run_month),
  KEY idx_contact_completion_status (status),
  KEY idx_contact_completion_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_data_completion_rows (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_id BIGINT UNSIGNED NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  customer_name VARCHAR(255) DEFAULT NULL,
  contact_name VARCHAR(255) DEFAULT NULL,
  email VARCHAR(190) DEFAULT NULL,
  phone VARCHAR(80) DEFAULT NULL,
  mobile VARCHAR(80) DEFAULT NULL,
  missing_email TINYINT(1) NOT NULL DEFAULT 0,
  missing_phone TINYINT(1) NOT NULL DEFAULT 0,
  missing_salutation TINYINT(1) NOT NULL DEFAULT 0,
  missing_first_name TINYINT(1) NOT NULL DEFAULT 0,
  missing_last_name TINYINT(1) NOT NULL DEFAULT 0,
  completion_status VARCHAR(24) NOT NULL DEFAULT 'incomplete',
  message TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contact_completion_rows_run (run_id),
  KEY idx_contact_completion_rows_contact (contact_id),
  KEY idx_contact_completion_rows_user (created_by),
  KEY idx_contact_completion_rows_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_data_completion_mail_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_id BIGINT UNSIGNED DEFAULT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  to_email VARCHAR(190) NOT NULL,
  recipient_type VARCHAR(24) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  body MEDIUMTEXT DEFAULT NULL,
  status VARCHAR(24) NOT NULL,
  error_message TEXT DEFAULT NULL,
  sent_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contact_completion_mail_run (run_id),
  KEY idx_contact_completion_mail_user (user_id),
  KEY idx_contact_completion_mail_type (recipient_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE contact_data_completion_runs
  ADD COLUMN IF NOT EXISTS missing_salutation_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER missing_phone_count,
  ADD COLUMN IF NOT EXISTS missing_first_name_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER missing_salutation_count,
  ADD COLUMN IF NOT EXISTS missing_last_name_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER missing_first_name_count;

ALTER TABLE contact_data_completion_rows
  ADD COLUMN IF NOT EXISTS missing_salutation TINYINT(1) NOT NULL DEFAULT 0 AFTER missing_phone,
  ADD COLUMN IF NOT EXISTS missing_first_name TINYINT(1) NOT NULL DEFAULT 0 AFTER missing_salutation,
  ADD COLUMN IF NOT EXISTS missing_last_name TINYINT(1) NOT NULL DEFAULT 0 AFTER missing_first_name;

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('contact_data_completion_enabled','1','bool','Kontaktdaten-Prüfung aktiv','Prüft monatlich Ansprechpartner auf Pflichtfelder Anrede, Vorname, Nachname und E-Mail.',1,NOW(),NOW()),
('contact_data_completion_day','1','number','Kontaktdaten-Prüfung: Tag','Kalendertag 1 bis 28, ab dem der Cronlauf im Monat ausgeführt werden darf.',1,NOW(),NOW()),
('contact_data_completion_cron_key','','text','Kontaktdaten-Prüfung: Cron-Schlüssel','Schlüssel für /cron/contact-data-completion.',1,NOW(),NOW()),
('contact_data_completion_user_subject','Kontaktdaten vervollständigen {month}: {contact.count} Kontakt(e)','text','Kontaktdaten-Prüfung: User-Betreff','Platzhalter: {month}, {user.name}, {contact.count}, {missing.salutation}, {missing.first_name}, {missing.last_name}, {missing.email}.',1,NOW(),NOW()),
('contact_data_completion_user_body','Hallo {user.name},\n\nbitte vervollständige die von dir angelegten Ansprechpartner so vollständig wie möglich.\n\nAnrede, Vorname, Nachname und E-Mail sind Pflicht.\n\nOffene Kontakte:\n{contact.list}\n\nDirekt zur Übersicht:\n{app.url}/admin/customer-contacts','text','Kontaktdaten-Prüfung: User-Text','Monatliches Protokoll an den Ersteller der betroffenen Kontakte.',1,NOW(),NOW()),
('contact_data_completion_superadmin_subject','Gesamtbericht Kontaktdaten {month}: {incomplete.contacts} offene Kontakt(e)','text','Kontaktdaten-Prüfung: Superadmin-Betreff','Platzhalter: {month}, {total.contacts}, {incomplete.contacts}, {missing.salutation}, {missing.first_name}, {missing.last_name}, {missing.email}, {user.count}.',1,NOW(),NOW()),
('contact_data_completion_superadmin_body','Hallo,\n\nanbei die Zusammenfassung der monatlichen Pflichtfeld-Prüfung für Ansprechpartner.\n\nGeprüfte Kontakte: {total.contacts}\nOffene Kontakte: {incomplete.contacts}\nFehlende Anrede: {missing.salutation}\nFehlender Vorname: {missing.first_name}\nFehlender Nachname: {missing.last_name}\nFehlende oder ungültige E-Mail: {missing.email}\nBetroffene Ersteller: {user.count}\n\nZusammenfassung nach Ersteller:\n{summary.list}\n\nAnsprechpartner:\n{contact.list}\n\nDirekt zur Übersicht:\n{app.url}/admin/customer-contacts','text','Kontaktdaten-Prüfung: Superadmin-Text','Gesamtbericht mit Zusammenfassung an Superadmin.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label), description=VALUES(description), updated_at=NOW();
