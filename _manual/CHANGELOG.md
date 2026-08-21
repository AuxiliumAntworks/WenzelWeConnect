# Änderungsprotokoll Betriebshandbuch

## 21.08.2026

- Newsletter-Adminbereich mit Empfängerlisten aus gefilterten Kundendaten oder `.xlsx`-Importen, blockbasiertem Kampagneneditor, Vorschau und Testmail ergänzt.
- Berechtigung `newsletters.manage` ergänzt und initial ausschließlich Superadmin/Sysadmin zugewiesen; spätere Vergabe ist über Rollen & Berechtigungen möglich.
- Persistente Newsletter-Versandqueue mit Einzelzustellungen, Fehlerprotokoll, globaler Abmeldeliste und öffentlichem Abmeldelink ergänzt.
- Newsletter-Versandeinstellungen für rollierendes Stundenlimit und Batchgröße unter `/admin/settings/newsletters` ergänzt.
- Geschützte Cron-Route `/cron/newsletters/process` für die minütliche Queue-Verarbeitung dokumentiert; sie verwendet den bestehenden System-Cron-Schlüssel.
- Migration `276_newsletter_system.sql` für Listen, Empfänger, Kampagnen, Zustellungen, Sperrliste, Berechtigung und Standardlimits ergänzt.
- Kampagnendesigns „Newsletter klassisch“, „Newsletter kompakt“ und „Info-Mail“ ergänzt; Info-Mails wirken wie reguläre Mails und enthalten keine Abmeldung.
- Empfängerquelle je Kampagne um Direkteingabe zusätzlich zu definierten Kunden- und Excel-Listen erweitert.
- Administrierbare Mail-Grundgestaltung für Newsletter- und Info-Mail-Header/-Footer samt Variablen ergänzt.
- Kampagnenanhänge und einen vorbereiteten Info-Mail-Einstieg für den Versand der Firmenvorstellung ergänzt.
- Newsletter-Navigation aus dem Hauptbereich in den fachlich passenden Bereich „Tools“ verschoben; die Versandeinstellungen bleiben unter „Kontakte & Kommunikation“.
- Newsletter: Beim Excel-Import und beim Anlegen von Kampagnen wird nun trotz zentraler SQL-Auditierung verlässlich die ID des fachlichen Datensatzes verwendet. Dadurch entstehen keine ungültigen Fremdschlüssel auf Empfängerlisten mehr.

- Angebotsbezogene Wenzel-Ansprechpartner in die Grunddaten verschoben: Innendienst, Außendienst und Disponent werden dort gewählt; die Bereichsleitung wird automatisch aus der Verantwortungsmatrix ermittelt.
- Ansprechpartner-Baustein auf die reine rollenweise PDF-Ausgabesteuerung reduziert.
- Ansprechpartner-Einstellungen um die zentrale Auftragsmail je Abteilung ergänzt. Die Auftragsmail wird live aus der Abteilung des Disponenten abgeleitet.
- Migration `275_offer_contacts_in_base_data_and_department_order_mail.sql` für Abteilungseinstellungen, alte PDF-Schalter und ableitbare Bereichsleitungen ergänzt.
- Bereichsleiter-Backfill der Migration auf einen expliziten `NOT EXISTS`-Abgleich umgestellt, damit bereits migrierte Altangebote keine Duplicate-Key-Warnungen erzeugen.
- `{wenzel_signatur_aussendienst}` fällt bei nicht zugeordnetem Außendienst auf die Innendienst-Signatur zurück.
- Bausteinbearbeitung neu priorisiert: Position, Einleittext, bausteinbezogene Detailinformationen und Ausleittext stehen im Vordergrund; Kontext, Textvariablen und seltene Einstellungen benötigen deutlich weniger Platz.
- Den ausführlichen Laufzeiten-Hinweis in der Bausteinmaske vollständig in das Info-Icon bei „Enthaltene Leistung“ verschoben.
- In „Position im Angebot“ die automatische Nummerierungsanzeige durch die Seitenumbruchsteuerung ersetzt.
- Darstellung der priorisierten Bausteinfelder beruhigt: „Position im Angebot“ entspricht wieder dem Inhaltsbereich; Einleittext und Detailinformationen verwenden die normale Feldformatierung.
- Redundante Überschriften „Inhalt“ und „Detailinformationen“ aus der Bausteinbearbeitung entfernt.
- Laufzeiten-Vorschau mit der Leistungsauswahl gekoppelt: Ein Wechsel im Auswahlfeld aktualisiert die darunterliegende Vorschau sofort.
- Bearbeitungsstatus in die Speicherleiste verschoben; Erklärungstext, separaten Statusbereich und Prüfhinweis aus der Bausteinmaske entfernt. Bestehende Prüfhinweise bleiben technisch erhalten.
- Zusatzleistungen-Hinweis in das Info-Icon der Leistungsspalte verschoben und die Aktionen „Leistungen übernehmen und bearbeiten“ sowie „Zentrale Leistungen pflegen“ auf die reguläre Aktionsleistenformatierung umgestellt.
- Tagespreis-Hinweise „Frachtkosten SPOT“ und „Saubere Tagespreis-Logik“ aus den Hinweisboxen in kompakte Info-Icons bei Direkteingabe und Preisanfrage-Übernahme verschoben.
- Aktionsbuttons im Zusatzleistungsbaustein in den regulären Kartenfuß mit der globalen Aktionsgruppe verschoben; dadurch bleiben Abstände, Containerhöhe und mobiler Vollbreitenumbruch stabil.
- „Direkte Eingabe der Tagespreis-Werte“ auf die globale Section-Komponente mit dezenter grüner Kennzeichnung im Kopfbereich umgestellt.
- Angebotsübersichtsseite zeigt das gewählte anbietende Unternehmen im Seitenkopf anstelle von „Admin-Bereich“; die redundante Hinweisbox wurde entfernt.
- Redundante Spalte „Anbietende Firma“ aus der Angebotsliste entfernt; das Firmenpräfix bleibt Bestandteil der Angebotsnummer und der Firmenfilter bleibt verfügbar.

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
