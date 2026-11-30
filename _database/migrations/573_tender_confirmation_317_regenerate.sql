-- 573_tender_confirmation_317_regenerate.sql
-- Nutzerentscheidung 30.11.2026: Die Versandbestätigung zu Ausschreibung #317 (Versand #12) wurde vor der Umstellung auf das
--   Kundendokument-Briefpapier mit dem Angebotsbriefpapier („ANGEBOT“) erzeugt und soll neu erzeugt werden.
-- Auswirkung auf Bestandsdaten: entfernt genau diesen einen Archiveintrag (id 1, Mandant 1, Prüfsumme unten). Die PDF-Datei
--   storage/tender_submission_confirmations/1/317/7ddc4a2a53ad6cae047fe991d51482655e21a21cbce4dc65.pdf bleibt auf dem Server
--   liegen. Datensatz vorher gesichert (../WeConnect-Sicherungen/20261130-versandbestaetigung-317-neu/). Danach in Schritt 7
--   „Versandbestätigung erzeugen“ klicken. Wiederholbar; ohne passenden Eintrag passiert nichts.

DELETE FROM tenant_tender_submission_confirmations
WHERE id = 1
  AND tenant_id = 1
  AND tender_id = 317
  AND source_type = 'delivery'
  AND source_id = 12
  AND sha256 = '00c34939f9624d8daf156bd1f9084426ab11164fd916a4eb44d9426a6a4f7a46';
