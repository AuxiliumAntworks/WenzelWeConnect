# Angebotsdetail: interne Ansprechpartner

> Nachtrag 12.10.2026: Die unten historisch dokumentierte Disponentenfrage ist am 12.10.2026 beantwortet und der Rückfall lokal implementiert/geprüft. Anzeige ohne aktuelle Mitgliedschaft bleibt erhalten, keine Zugriffsrechte daraus. Die vollständige Seitenanbindung bleibt offen. Details und aktuelle Prüfgrenzen: [Kommentare und Disposition](angebotsdetail-kommentare-disponenten.md).

Stand 07.10.2026: Direkte Zuordnungen für Innendienst, Kundenbetreuer und Disponenten in `TenantOfferShowOverview` isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Noch keine Routenanbindung oder Aktivierung.** Der bestehende Angebotsablauf bleibt unverändert; die vollständige Detailanbindung (OP-008) bleibt offen.

## Verhalten und Umfang

Die vorhandenen Variablen `processorContact`, `salesContact` und `dispatcherContacts` werden innerhalb derselben schreibgeschützten Momentaufnahme wie Angebotskopf und Kundenkontakte gelesen. Bestehende Sortierung, Aktivitätsfilter und Sichtbarkeitswerte werden erhalten. Die Zuordnung in `tenant_internal_contacts` wird vor der Auswahl des ersten Kontakts geprüft; ein fremder Eintrag kann daher weder angezeigt werden noch einen zulässigen Kontakt verdrängen. Keine neuen Kontaktfreigaben oder Nachtragungen.

`OfferContactDepartmentService::contextualRows()` übernimmt die bestehende angebotsbezogene Abteilung einschließlich der bisherigen Rückfälle bei fehlender/gelöschter Abteilung. Die unveränderte Kontaktkartenkomponente erhält denselben Datenvertrag. Aktiver globaler Sysadmin ohne Mitgliedschaft bleibt zugelassen; Kontosperre und Rollenentzug bleiben wirksam. Berechtigungen ersetzen keine gültigen Angebots-/Kontaktbezüge.

## Nachweise

- Sieben native Vergleiche mit dem rein lesend aufgenommenen Serverdienst: leere direkte Zuordnung, reguläre Kontakte, PDF-Ausblendung, historische Sichtbarkeitsspalte, gespeicherte Abteilung, gelöschte Abteilung und inaktiver erster Kontakt. Referenzklasse bis auf Klassennamen identisch zur Serverdatei.
- Daten und HTML der unveränderten Einzel-/Mehrfachkarten stimmen exakt überein. Mandantenfreigabe/-entzug sowie fremder Kontakt vor dem ersten zulässigen Treffer geprüft.
- Gleichzeitige Abteilungsänderung über eine zweite Datenbankverbindung erscheint erst im nächsten Abruf. Der neue Abruf schreibt weder Zuordnungen noch Stammdaten.
- Bestehende elf Kopf-/Kundenkontakt-/Versionsvergleiche und die native Angebots-Workflowkette bestehen ebenfalls. Isolierte MariaDB mit ausschließlich synthetischen Daten; keine echten Nachrichten.
- Fünf PHP-Dateien syntaktisch geprüft. Sieben Serverdateien vor/nachher lesend verglichen. Eine zwischenzeitlich leer gelesene Serverdatei wurde erneut geprüft; abschließender Stand entspricht dem Ausgangsstand. Kein Server-Schreibzugriff durch den Agenten.
- Wissensgraph-Aufruf war wegen „Transport closed“ nicht verfügbar; abgegrenzter Quelltextvergleich verwendet.

Keine View-/CSS-/JS-Änderung. HTML-Gleichheit ist keine vollständige Browser-/Desktop-/Mobil- oder Produktivabnahme. Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-interne-kontakte-2026-10-07.json`; lokale Evidenz: `/private/tmp/weconnect-offer-staff-06rvfmxo/evidence/`.

## Offene Entscheidung und Abschlusskriterium

Der Bestandsablauf kann bei fehlenden direkten Disponenten aus einem gespeicherten Benutzerbezug des Tagespreisangebots zurückfallen. Ob ein aktiver/eingeladener Benutzer ohne heutige aktive Mandantenmitgliedschaft in dieser historischen Anzeige erhalten bleibt, ist beim Nutzer angefragt und noch unbeantwortet. **Dieser Rückfall ist noch nicht implementiert.** Die neue `dispatcherContacts`-Ausgabe ist bis dahin nur für direkte Kontaktzuordnungen vollständig; keine Anbindung als Ersatz für den vollständigen Bestandsablauf.

Abschluss: Nutzerentscheidung umsetzen und die unveränderte Priorität Angebot → Bausteindaten → beantwortete Tagespreisanfrage inklusive Konto-/Mandantengrenzen nativ vergleichen. Danach weitere vollständige Detailbereiche und Aktionen integrieren und Gesamtansicht abnehmen. Die offene Entscheidung blockiert unabhängige Arbeit nicht.

## Nutzerupload

Delta: **nur `app/Tenancy/TenantOfferShowOverview.php`** als Laufzeitdatei ersetzen. Vier Testdateien und Dokumentation gehören zum Nachweis. Kumulative Abhängigkeiten und Hashes: `_manual/angebotsversand-backend-upload.json`. In diesem Delta keine Migration, keine Einstellungen und keine Aktivierung. Die Klasse ist bereits auf dem Server vorhanden, wird aber weiterhin nicht an die vollständige Detailroute angeschlossen. Der Nutzer startet den Upload; Bereitstellung ist keine Upload- oder Produktivabnahmebestätigung.

Rückweg vor Anbindung: vorbereitete Klasse ungenutzt lassen oder nur diese Datei durch den gesicherten bisherigen Stand ersetzen. Keine Datenbank-Rücksicherung.
