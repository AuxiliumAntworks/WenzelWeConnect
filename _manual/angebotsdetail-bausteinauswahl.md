# Angebotsdetail: Bausteinauswahl und Prüfkandidaten

Stand 07.10.2026: Einzelbausteinauswahl in `TenantOfferShowOverview` vorbereitet, Vorschlagsleser für die spätere Checkliste in `TenantOfferBlockCatalog` ergänzt. Isoliert geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. **Keine Routenanbindung oder Aktivierung. Die vollständige Checkliste ist weiterhin offen.**

## Erhaltener Datenvertrag

`availableBlocks` enthält die bisherigen vollständigen Auswahldaten: Namen, Code, Beschreibung, Kategorie, Gruppe, Titel, Nummer und Spartenbeschriftung. Aktivitätsfilter, ausgeschlossene Systemkontaktbausteine und mehrstufige Auswahl bleiben erhalten. `OfferBlockSectorService::forBlocks()` liefert weiterhin Einzel-/Mehrfachsparten und deren historische Rückfälle. Es wurde kein Formular, JavaScript-Picker oder Layout ersetzt.

Bibliothekseinträge werden über die gemeinsame `TenantOfferResources` auf Eigentum/ausdrückliche Freigabe beschränkt. Die Sortierung erhält ausdrücklich freigegebene rohe Strukturreihenfolgen sowie den bereits geprüften Strukturkontext für die Klassifikation. Damit bleiben auch inaktive Konfigurationszeilen in der bisherigen Reihenfolgeberechnung berücksichtigt, ohne globale Regelpflege auszulösen. Fehlende erforderliche Strukturfreigaben erzeugen einen `catalogErrors`-Abschnittsfehler; keine stillschweigende globale Ersatzregel. Die spätere Seitenkoordination muss diesen Fehlerweg in die vorhandenen Abschnittshinweise übernehmen.

`OfferBlockOrderingService::sortTemplates()`/`compareTemplates()` akzeptieren dafür einen optionalen Strukturkontext. Bestehende Aufrufer ohne diesen Parameter behalten ihren bisherigen Weg.

`OfferValidationService::groupCandidateBlocks()` besitzt zusätzlich einen optionalen Filter für erlaubte Ergebniszeilen. Ohne Filter bleibt das vorhandene SQL-Limit und Verhalten erhalten. Im neuen Leser erfolgt die gemeinsame Mandantenfilterung **vor** der Begrenzung auf 50 Treffer und **vor** der Entscheidung, ob ein bevorzugter Kontakt-Platzhalter andere Kandidaten verdrängt. Ein nicht freigegebener bevorzugter Baustein lässt deshalb den bisherigen Rückfall auf zulässige Alternativen zu. Freigabeentzug wirkt beim nächsten Abruf.

Beide neuen Katalogzugriffe verlangen eine bestehende Transaktion, aktiven Mandanten-Angebotsbetrieb und aktuellen Angebots-/Mandanten-/Akteurzugriff über `TenantOfferAccess`. Der Auswahlleseweg erteilt kein Bearbeitungs-/Laderecht. Der spätere Schreibweg muss seine eigenen Aktions-/Zustandsprüfungen behalten. Sysadmin ohne Mitgliedschaft bleibt zugelassen; Kontosperre, Rollenentzug, gültiger Kontext und technischer Betriebsstatus bleiben wirksam.

## Nachweise

- Acht aktuelle Serverdateien ausschließlich per SFTP vor und nach der Umsetzung gelesen; unveränderter Referenzstand. Die neue eingefrorene Prüfdienst-Referenz stimmt bis auf den Klassennamen exakt mit dem Servercode überein.
- Sechs native Vergleiche der vollständigen Auswahldaten: ohne Spartenschema, historische Spartenspalte, Mehrfach-/unbekannte Sparten, inaktive Spartenbeschriftung, inaktive eigene Standardregel und angepasste Strukturreihenfolge. Bestehende Auslassungen von inaktiven/Systemkontaktbausteinen bleiben erhalten.
- Fremde Bibliothekseinträge, ausdrückliche Freigabe und Entzug geprüft. 106 Kandidaten, davon zuerst 51 fremde: die ersten 50 zulässigen Treffer werden vollständig geliefert. Der bisherige ungefilterte Aufrufer stimmt weiterhin exakt mit der Serverreferenz überein.
- Bevorzugter Kontakt-Platzhalter, fremder Platzhalter mit zulässigem Rückfall, ausdrückliche Freigabe/Entzug sowie leere/unbekannte Gruppen geprüft.
- Zwei Datenbankverbindungen ändern Bibliotheksnamen und Spartenbeschriftung gleichzeitig. Ein laufender Abruf bleibt geschlossen beim alten Stand, der nächste zeigt beide neuen Werte. Der Leser verändert keine Inhalte, Regeln oder Kataloge.
- Sysadmin ohne Mitgliedschaft, gesperrtes Konto, Rollenentzug, fehlende Aufrufertransaktion und abgeschalteter Mandantenbetrieb geprüft. Die bestehenden Kopf-/Kontakt-/Zähler-/Positions-/Bausteinvergleiche und Angebots-Workflowkette bestehen ebenfalls.
- Fünf zusätzliche Testprogramme für Bibliotheks-/PDF-Reihenfolge, Sparten und Prüfcallbacks sowie acht PHP-Syntaxprüfungen bestanden. Ausschließlich synthetische Daten auf eigener socketgebundener MariaDB 10.11 ohne Ereignisjobs. Die beim historischen Referenzaufruf protokollierten Schreibschutzfehler stammen von dessen Schema-Ensure; der neue Leser führt dieses Ensure nicht aus.
- Wissensgraph wegen `Transport closed` nicht erreichbar; abgegrenzte Quelltextanalyse verwendet.

Keine View/CSS/JavaScript-/PDF-Änderung. Datenvergleich ist keine vollständige Desktop-/Mobil-/Browser-/Produktivabnahme. Prüfbericht: `_docs/mandantenfaehigkeit/angebotsdetail-bausteinauswahl-2026-10-07.json`; lokale Evidenz: `/private/tmp/weconnect-offer-catalog-5w_te1ud/evidence/`.

## Nutzerupload

Vier zusammengehörige Laufzeitdateien liegen an den vorgesehenen Pfaden im normalen Projektordner. Reihenfolge:

1. `app/Services/OfferBlockOrderingService.php`
2. `app/Services/OfferValidationService.php`
3. `app/Tenancy/TenantOfferBlockCatalog.php`
4. `app/Tenancy/TenantOfferShowOverview.php`

Vier Testdateien und Dokumentation gehören zum Nachweis. Kumulative Abhängigkeiten/Hashes: `_manual/angebotsversand-backend-upload.json`. Die vorherigen Strukturkontext-/Regeldateien bleiben Voraussetzung. Keine Migration/Einstellung/Aktivierung in diesem Delta. Den Upload startet der Nutzer; Bereitstellung bedeutet weder tatsächlichen Upload noch produktive Abnahme.

Vor Routenanbindung kann der vorherige zusammengehörige Codebestand wiederhergestellt werden. Die neue Katalogklasse erst entfernen, wenn kein vorbereiteter Dienst mehr darauf verweist. Keine Datenbank-Rücksicherung.

## Offen bis zur Gesamtanbindung

Die vollständige `checklist()` liest weitere Bibliotheksdefaults, Länder-/Kontaktinformationen und Einstellungen. Deren Mandantenkontext und fachliche Ergebnisse sind vor Integration noch nachzuweisen. Der neue Kandidatenleser ist vorbereitet, aber noch nicht in eine neue vollständige Checkliste eingebunden; keine Sendefähigkeitsentscheidung aus diesem Paket ableiten. Kommentare/Notizen, Pflegeaktionen, historische Disponentenentscheidung, vollständige Seiten-/Aktionsanbindung und Zielabnahme bleiben offen.
