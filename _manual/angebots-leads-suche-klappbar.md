# Klappbare Angebots- und Lead-Suche – 10.10.2026

## Auftrag und Umfang

Folgeauftrag zur Kundensuche: In `/system/offers` und `/system/leads` bleiben Livesuche, vorhandenes „Filtern“, „Zurücksetzen“ und „Angebot anlegen“ bzw. „Neuer Lead“ stets sichtbar. Weitere Filter und Ansichts-/Verwaltungsaktionen liegen im gemeinsamen nativen `wc-accordion` („Suche & Filter“). Der bestehende Erstellen-Rechtevorbehalt bei mandantenbezogenen Angeboten bleibt bestehen. Beschriftungen, Ziele, Aktionen, Berechtigungen und fachliche Filtersemantik unverändert.

Ohne Zusatzfilter ist der Bereich geschlossen; eine reine Livesuche öffnet ihn nicht. Aktive Zusatzfilter öffnen ihn beim Seitenaufruf. Bei Leads gilt der bisherige Abschlusswert „Nicht abgeschlossen“ als Standard. Einklappen löscht und deaktiviert keine Felder. Livesuche und Filterbutton sind über das native HTML-Attribut `form` mit dem bisherigen GET-Formular verbunden. Die Angebots-Massenaktion bleibt in einem getrennten POST-Formular mit bestehender CSRF-Prüfung und Bestätigungsdialog; keine verschachtelten Formulare.

Gemeinsame Muster: `wc-accordion`, bestehende dunkle Aktions-/Filterflächen, bestehende Picker; zwei Filterspalten am Desktop, eine mobil. Vorhandene mobile Angebotsansichten weiterhin zweispaltig. Keine Änderung von Tabellen, Seitenkopf, Angeboten, PDFs, Versand oder Freigaben. Rücksprungcheck vor/nach: beide Übersichten ohne Seitenrücksprung; Paginierungs-„Zurück“ und Filterreset behalten ihre eigene Funktion.

## Nutzerupload

Drei Laufzeitdateien im normalen Projektordner:

1. `public/assets/admin/list-search.css` zuerst hochladen.
2. `app/Views/offers/index.php` und `app/Views/leads/index.php` danach hochladen.

Die CSS-URL wird aus dem Inhalts-Hash gebildet. Keine Migration oder Aktivierungsoption. Keine Änderung an der bereits bereitgestellten Kundensuche. Test-/Dokumentationsdateien nicht als Laufzeitdateien hochladen. Vor Upload beide Views sichern; Rückweg durch Wiederherstellen dieser Views, ohne Datenbank-Restore. Entwicklung und Vorschau außerhalb des Uploadkontexts; beide Server-Views vor Änderung und vor Bereitstellung lesend mit den Ausgangsständen identisch verglichen. Parallele Änderungen einschließlich der bereits geänderten Lead-View erhalten.

## Prüfung

- PHP-Syntax beider Views und isolierter gerenderter Formularvertrag (`tests/list_search_accordion_test.php`) bestanden: Startzustände, eindeutige Felder, externe Formularzuordnung, Mandant/Scope, Erstellen-/Verwaltungs-/Mail-Bedingungen, getrennte POST-Verarbeitung und CSRF-Feld.
- Bestehende PHP-Regressionen `offer_list_person_filter_test.php`, `lead_list_period_grouping_test.php`, `lead_list_period_separation_test.php` bestanden.
- Browser mit synthetischen Daten: Desktop und 390-px-Mobilansicht leer/befüllt, gesamte Filterfläche, lange Verantwortlichennamen, Auswahl, native Tastaturbedienung, Einklappen mit gesetzten Filtern, Suche über den äußeren Button, automatische Lead-Livesuche, Personenfilter mit automatischer Angebotsnavigation, Mandanten-/Scope-Erhalt, Reset und leeres Lead-Ergebnis. Angebotsleiste zusätzlich 320 px ohne Seitenüberlauf. Benachbarte Filterkanten und 44-px-Eingabehöhen geprüft. Browser-Konsole ohne Fehler.
- Verwaltungsbereich nur lesend geöffnet; keine Massenänderung, Anlage, Nachricht, Freigabe oder sonstige produktive Schreibaktion ausgelöst. Rechtefälle im gerenderten Fixture prüfen die erhaltenen View-Bedingungen, sind keine erneute Backend-Berechtigungsabnahme.
- CSS nach normalem Neuladen mit passendem Inhalts-Hash geladen. Vorher/Nachher produktive Ausgangsansichten gegen isolierte Vorschauen verglichen; der spätere produktive Zielstand ist noch nicht abgenommen.
- Bestehende Browser-Testdateien und Lead-Testfixture an das neue Layout angepasst; JavaScript-Syntax geprüft. Playwright-CLI-Suites in diesem Auftrag nicht gestartet; die genannten Browserabläufe wurden mit der Browsersteuerung durchgeführt.
- Design-Audit: ein bestehender Inline-Style am unveränderten Formular der Kundenbetreuer-Massenaktion. Grafikcheck: Bestandswarnungen in unbeteiligten Dateien, keine Treffer in den drei Laufzeitdateien.
- Bekannte, bereits beim Kundenauftrag nachgewiesene Grenze: kombinierter statischer `mobile_offer_customer_lists_test.php` erwartet in der unveränderten Angebotsliste `date('d.m.y'` statt des Bestands `d.m.Y`. Nur die Accordion-Erwartung wurde an diesen Auftrag angepasst; der unbeteiligte Datumsstand wurde nicht geändert.

## Offener Abschluss

Dateien bereitgestellt; Upload und produktive Abnahme offen. Nach Nutzerupload auf beiden Übersichten nach normalem Neuladen CSS-Hash, kompakte/geöffnete Ansicht, vorhandene Zusatzaktionen, Filterübertragung, Mandantenkontext und Reset auf Desktop/Mobil prüfen. Keine operativen Datensätze für Tests verändern. Die separate ältere Übergangsview `app/Views/tenancy/leads.php` gehört nicht zum hier bearbeiteten ausgelieferten Lead-Listenweg und wurde nicht geändert.

## Sicherheit / NIS2

Reine Darstellung ohne neue Routen, Abhängigkeiten, externe Dienste, Rechte oder Datenbankänderungen. Vorhandene Authentifizierung, Mandantentrennung, Sysadmin-Prüfungen, Escaping sowie CSRF und Bestätigung der Massenaktion bleiben erhalten. Synthetische lokale Tests und Dateirückweg ohne Datenverlust. Keine Secrets in Nachweisen. Bestehende Betriebszuständigkeiten, Vorfall-/Meldeprozesse und Backupregeln aus `07-sicherheit-und-notfall.md` bleiben maßgeblich.

Offizielle Grundlagen wurden in diesem zusammengehörigen Arbeitspaket am 10.10.2026 geprüft: [NIS2, Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS, Anwendungsbereich §§ 24–28 und Übergänge § 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Betreiberbezogene rechtliche Betroffenheit bleibt offen und wird durch diese UI-Änderung nicht entschieden; keine Konformitätsbehauptung.
