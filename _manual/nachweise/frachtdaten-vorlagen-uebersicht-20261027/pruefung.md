# Vorlagenübersicht: Kopfaktion und alphabetische Sortierung — 27.10.2026

Auftrag: „Anzeigen / bearbeiten“ als Icon rechts in der Kartenkopfzeile; alle Vorlagen alphabetisch. Nur die Übersicht geändert. Gemeinsames Muster: `wc-button wc-button--secondary wc-button--icon`, UIkit-Stift/Auge, Tooltip, vollständiger zugänglicher Name und gemeinsamer Tastaturfokus. Unternehmensstatus erhalten. Rücksprung weiterhin ausschließlich über `page_back_action()` im gemeinsamen Seitenkopf.

Die Ansicht sortiert eine Kopie der vollständigen Liste (Bestands- und Dokumentvorlagen) mit dem vorhandenen deutschen Namensvergleich `PersonNameService::compareLabels`, bei gleicher Bezeichnung nach ID. Keine Änderung an gespeicherten Definitionen, Datenbankabfragen, Berechtigungen oder Erkennungspriorität. Kein Browser-Speicherzugriff und keine neue Abhängigkeit. CSS-URL weiterhin mit automatisch berechnetem Inhalts-Hash. Sortieraufwand O(n log n) für die vorhandene begrenzte Vorlagenmenge; keine zusätzlichen DB-/Netzaufrufe und keine behauptete Performanceverbesserung.

## Prüfungen

- Ausgangsstand der betroffenen Dateien und des vorhandenen Vergleichshelfers per SFTP ausschließlich gelesen und lokal hashgleich bestätigt. Zweiter Abgleich der beiden Upload-Dateien unmittelbar vor lokaler Bereitstellung ebenfalls gleich.
- Isolierte Arbeitskopie außerhalb des Uploadordners, synthetische lokale Datenbank. PHP-Syntax und gezielter strikter Design-System-Audit erfolgreich.
- Browserprüfung bei 1440 und 390 px: zunächst 23 Bestandsvorlagen, anschließend 25 einschließlich zweier über den geprüften Uploadablauf angelegter Dokumentvorlagen. Alphabetische Reihenfolge gegen deutschen Intl-Vergleich geprüft; Erkennungsreihenfolge der Bestandsvorlagen gegenüber vorher unverändert.
- Wenzel-Administrator, normales Wenzel-Mitglied (lesend), globaler Sysadmin: jeweils eine Iconaktion pro Kartenkopf, kein alter Button im Kartenkörper, zutreffende Beschriftung und passende Detailziele für Bestands- und Dokumentvorlagen. Bestehende Editierrechte in den geöffneten Details kontrolliert.
- Alle Karten ohne horizontales Überlaufen, Icon rechts neben Titel und Unternehmensstatus, Klickfläche mindestens 44 × 44 px, Tastaturfokus und Tooltip geprüft. Vorher-/Nachherbilder sowie vollständige Desktop-/Mobilansicht und lange Dokumentvorlage visuell angesehen. Keine JavaScript-Laufzeitfehler.
- Vorhandener Dokumentvorlagen-Browsertest erfolgreich: Upload/Vorschlag/Speichern/Neuladen, XLSX/PDF-Wiederverwendung, GP/Kundenbezug, Rechte, Versionskonflikt, CSRF und fehlende Browserpersistenz. Ausschließlich synthetische Daten.

## Übergabe und Grenzen

Zwei Laufzeitdateien laut `upload-manifest.json` im normalen Projektordner bereitgestellt. Beide gemeinsam hochladen. Keine neue Migration oder Aktivierung nötig; die zuvor bereitgestellten Konverter-Migrationen bleiben Voraussetzung. Rückweg: die beiden zuvor gesicherten Dateien gemeinsam wiederherstellen, keine Datenbankänderung erforderlich.

Kein Online-Schreibzugriff, kein Upload und keine produktive Darstellungsabnahme durchgeführt. Nach Nutzerupload Zielansicht und neue CSS-Hash-URL bei normalem Neuladen prüfen. Das Mandantenlogo fehlt in der isolierten Testumgebung bereits vor der Änderung; keine Aussage über dessen Produktivdarstellung. Sicherheits-/NIS2-relevante Zugriffs-, Protokollierungs- und Betriebsabläufe sind von dieser Darstellungsänderung unberührt; keine rechtliche Konformitätsaussage.
