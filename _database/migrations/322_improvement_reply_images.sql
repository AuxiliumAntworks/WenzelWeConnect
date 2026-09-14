-- Private Bildanhänge für Antworten auf Verbesserungsvorschläge.
ALTER TABLE improvement_suggestion_replies ADD COLUMN attachments_json TEXT NULL;
