-- Nutzerauftrag 27.11.2026: Freigabeanforderung einer Ausschreibung (Mandantenweg)
-- benachrichtigt alle ausgewählten Prüfer per E-Mail (alle Mandanten, Systemadresse
-- des Mandanten, pflegbare Mailvorlage je Mandant).
-- Zweck: dauerhafter Versandplan je Freigaberunde und Prüfer. Der Plan entsteht in der
-- Freigabetransaktion, der Versand erfolgt danach; Status je Prüfer wird im
-- Freigabeschritt angezeigt.
-- Auswirkung auf Bestandsdaten: keine. Rein additive neue Tabelle; bestehende
-- Freigaberunden erhalten keine Einträge und werden nicht nachträglich benachrichtigt.
CREATE TABLE IF NOT EXISTS tenant_tender_approval_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  tender_id BIGINT UNSIGNED NOT NULL,
  approval_id BIGINT UNSIGNED NOT NULL,
  recipient_user_id INT UNSIGNED NOT NULL,
  actor_id INT UNSIGNED NOT NULL,
  recipient VARCHAR(255) NOT NULL DEFAULT '',
  subject VARCHAR(255) NOT NULL DEFAULT '',
  body MEDIUMTEXT NOT NULL,
  body_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  reason VARCHAR(1000) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  started_at DATETIME(6) NULL,
  completed_at DATETIME(6) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tender_approval_notification (approval_id, recipient_user_id),
  KEY idx_tender_approval_notification_tender (tenant_id, tender_id, approval_id),
  KEY idx_tender_approval_notification_status (status, id),
  CONSTRAINT fk_tender_approval_notification_decision FOREIGN KEY (approval_id, recipient_user_id) REFERENCES tenant_tender_approval_decisions (approval_id, user_id),
  CONSTRAINT fk_tender_approval_notification_actor FOREIGN KEY (actor_id) REFERENCES users (id),
  CONSTRAINT ck_tender_approval_notification_status CHECK (status IN ('pending','sending','sent','skipped','failed','uncertain','blocked'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
