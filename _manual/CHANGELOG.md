# Änderungsprotokoll Betriebshandbuch

## 21.08.2026

- Angebotsbezogene Wenzel-Ansprechpartner in die Grunddaten verschoben: Innendienst, Außendienst und Disponent werden dort gewählt; die Bereichsleitung wird automatisch aus der Verantwortungsmatrix ermittelt.
- Ansprechpartner-Baustein auf die reine rollenweise PDF-Ausgabesteuerung reduziert.
- Ansprechpartner-Einstellungen um die zentrale Auftragsmail je Abteilung ergänzt. Die Auftragsmail wird live aus der Abteilung des Disponenten abgeleitet.
- Migration `275_offer_contacts_in_base_data_and_department_order_mail.sql` für Abteilungseinstellungen, alte PDF-Schalter und ableitbare Bereichsleitungen ergänzt.
- Bereichsleiter-Backfill der Migration auf einen expliziten `NOT EXISTS`-Abgleich umgestellt, damit bereits migrierte Altangebote keine Duplicate-Key-Warnungen erzeugen.
- `{wenzel_signatur_aussendienst}` fällt bei nicht zugeordnetem Außendienst auf die Innendienst-Signatur zurück.

## 20.08.2026

- Firmen-/Leistungsprüfung korrigiert: Leere technische Intermodal-Daten in regulären Bausteinen lösen keine Sperre mehr aus; Wenzel kann Stückgut, LTL, FTL und Tagespreise verwenden. Die Instanzstruktur wird über die korrekte Spalte `structure_area` gelesen. Technische Datenbankfehler werden nicht mehr als Intermodal-Verstoß ausgegeben. Veraltete Sammelmeldungen in der URL werden nicht erneut angezeigt; neue Meldungen nennen den konkreten Konfigurationskonflikt und vorhandene Intermodal-Instanzen samt Entfernungsmöglichkeit.
- Erstfassung des technischen Übergabe- und Betriebshandbuchs erstellt.
- Webserveranforderungen, PHP-Erweiterungen, Verzeichnisrechte und Installation dokumentiert.
- Microsoft-365-Login, persönliche Mail-/Kalenderverbindungen, Shared Mailboxes, Systemmail und OneDrive-Backup getrennt beschrieben.
- Cronjobs, Migrationen, Deployment, Tests, Wiederherstellung, Integrationen und Notfallabläufe aufgenommen.
- Separaten täglichen Zeitplan für das OneDrive-Backup dokumentiert.
- Automatische Mindestprüfung `tests/manual_documentation_test.php` ergänzt.
- Aktuelle Mehrfirmenlogik für Angebote und Systembriefe ergänzt.
- Pflegepflicht über `_manual/README.md` und `AGENTS.md` im Repository verankert.
