# Datenumfang der Angebote und Außendienst-Einstellung

Stand: 17.09.2026. Nutzerentscheidung: Disponent und Lesend dürfen alle Wenzel-Angebote sehen. Für Außendienst ist der Umfang je Mandant einstellbar; „eigen“ bedeutet **selbst erstellt ODER ausdrücklich als zuständiger Außendienst zugeordnet**. Die bestätigten [Aktionsrechte](rollenmatrix-angebote-wenzel.md) gelten zusätzlich.

| Einstellung | Eigene lesen | Andere lesen | Eigene bearbeiten | Andere bearbeiten |
| --- | --- | --- | --- | --- |
| Nur eigene Angebote | Ja | Nein | Ja | Nein |
| Alle lesen, nur eigene bearbeiten | Ja | Ja | Ja | Nein |
| Alle lesen und bearbeiten | Ja | Ja | Ja | Ja |

Jedes Ja setzt aktive Mitgliedschaft, Mandant und Angebotsbereich, ausreichende Datenstufe sowie das konkrete Aktionsrecht voraus. „Bearbeiten“ erteilt weder automatisch Versand noch Freigaben oder weitere Aktionen. Bei nur lesbarem fremdem Angebot bleiben insbesondere Versand, Kommentare und Statusänderungen gesperrt. Alle bedeutet ausschließlich innerhalb des gewählten Mandanten. Weitere zugewiesene Rollen können den Objektumfang erweitern; persönliche Sperren bleiben wirksam. Fehlende Umfangsregeln geben keine Angebote frei.

Lokaler Ausgangswert für Außendienst ist „Alle lesen, nur eigene bearbeiten“. Administrator, Innendienst und Disponent haben den Umfang aller Angebote mit Schreiben, Lesend den Umfang aller Angebote mit Lesen; die Aktionsmatrix begrenzt weiterhin die tatsächlich erlaubten Funktionen.

## Ersteller und Zuständigkeit

`tenant_offer_creators` enthält den belegten Ersteller getrennt von der veränderbaren bisherigen Eigentümerangabe `offers.created_by`. Letztere kann im bisherigen Bearbeitungsablauf geändert werden und ist deshalb kein verlässlicher historischer Erstellernachweis. Keine pauschale Rückfüllung aus diesem Feld. Die lokale Fixture hinterlegt ausschließlich den bekannten synthetischen Ersteller von Testangebot 1.

`tenant_offer_assignments` enthält ausdrückliche Angebotszuordnungen zum Außendienst. Beide Beziehungen binden Angebot und Benutzer an denselben Mandanten. Vor Übernahme bestehender Daten sind Quellen und Zuordnungen zu prüfen. Die vorhandene WeCombi-Firmenauswahl begründet keine Mandantenzuordnung.

## Umsetzungsstand und Grenzen

Lokal erreichbar: `/admin/tenant-offer-settings?tenant=1`. Drei Modi, Verwaltungsdelegation, eigene Rolle nicht änderbar, CSRF, signierter Formularkontext, Versionskonflikt und atomarer Audit. Über „Angebote prüfen“ ist `/admin/tenant-offers?tenant=1` erreichbar: ausschließlich eine neue lesende Liste/Suche/Detailansicht mit Nummer, Titel, Kunde und Status. Mandant, Aktionsrechte und Objektumfang werden gemeinsam in der Datenabfrage geprüft. Fehlende Mandantenzuordnung bleibt unsichtbar.

`OfferObjectPermission` prüft einzelne Objektaktionen mit demselben Umfang. Schreibende operative Pfade sind noch nicht angeschlossen. Status, Sperren, Prüferzuständigkeit und Berechtigung unmittelbar in der Schreibtransaktion bleiben beim Anschluss zusätzlich abzusichern. Der Objektprüfer schließt Papierkorbeinträge nicht pauschal aus, damit Wiederherstellung gesondert autorisiert werden kann; die jeweilige Aktion muss ihren zulässigen Objektzustand prüfen.

**PDF-/Dateiwege, öffentliche Links, Exporte, Hintergrundjobs und schreibende Angebotsaktionen verwenden weiterhin den bisherigen Schutz. Die neue Einstellung sichert diese Wege noch nicht ab. Keine produktive Mandantentrennung aktiviert.** Auch das lokale `customers.tenant_id` dient nur der abgesicherten Testprojektion; es ersetzt nicht die geplante gemeinsame Kundenbasis mit separaten Mandantenbeziehungen.

MariaDB-Regression prüft alle drei Modi, beide Eigen-Kriterien, Rollenvereinigung, persönliche Sperren, Entzug, Mandantengrenzen, Pagination, Verwaltungsgrenzen, Versionskonflikte und Audit-Rollback. HTTP-Regression prüft Lesen, Suche, direkte URLs, CSRF, Signatur, Speichern, Konflikte und deaktivierte lokale Oberfläche. Aufbau und Wiederholung: [Betriebshandbuch 29](../../_manual/29-lokaler-testserver.md).

## Anschluss der bestehenden Lesewege (17.09.2026)

Mit lokalem `TENANT_OFFER_READS=1` verwenden `/admin/offers?tenant=1` und `/admin/offers/show?tenant=1&id=…` die neuen Rechte. `OfferReadController` koordiniert die Aufrufe; die vorhandene Listenlogik ist in `OfferListPageService` ausgelagert. Ohne lokalen Schalter bleibt der bisherige Ablauf einschließlich seiner bisherigen Zugriffsregeln bestehen.

Die Übersicht behält ihre vorhandene Gestaltung, Suche, Status-/Personen-/Unternehmensfilter und Seitennavigation. Datenabfrage, Trefferzahl, Personen- und Unternehmensauswahl verwenden `OfferReadFilter` mit aktiven Rechten und Objektumfang. Statuswerte stammen aus dem festen gemeinsamen Vokabular, ohne schreibendes Status-Seeding. „Meine Angebote“ verwendet Ersteller ODER ausdrückliche Außendienstzuordnung. Anbietendes Unternehmen bleibt ein zusätzlicher Filter und erteilt keinen Mandantenzugriff.

Der Mandant muss ausdrücklich im Aufruf stehen und wird in Formular, Detail-, Ansichts-, Rücksetz- und Seitenlinks beibehalten. Die alte mandantenlose Filter-Erinnerung wird für diese lokale Liste nicht verwendet. Fehlender/fremder Mandant: 403; fehlendes/unerlaubtes Detailobjekt: 404. Globale alte Menülinks ohne Mandant führen im eingeschalteten Modus deshalb zu 403; Einstieg vorerst über den unten verlinkten Aufruf oder „Angebote prüfen“ in den lokalen Einstellungen. Eine allgemeine Mandantenauswahl im Menü steht noch aus.

Der Detailaufruf zeigt vorerst ausschließlich Grunddaten. Die alte Detailansicht mit automatischer Wartung, Tokenbereitstellung und GET-Entsperrung wird dabei nicht ausgeführt. Freigabefilter und Aktionslinks zu Bearbeiten, PDF, Versand, Anlage, Auswertung und Papierkorb werden in der lokalen Liste noch nicht angeboten. Ihre direkten Routen sind damit nicht abgesichert: Die vollständige Umstellung bleibt offen. Auch Dashboard und andere Module bleiben außerhalb dieses Umsetzungsschritts.

Tests: tatsächliche Listenabfragen mit eigenen/fremden Angeboten, identische Trefferzahlen und begrenzte Auswahlwerte; eigener/allgemeiner Umfang; persönliche Sperren; direkte HTTP-Aufrufe, ungültige Filter, überlieferte Filter-Erinnerung und Rückkehr zum alten Modus. Desktop- und Mobilansicht geprüft. [Lokale Übersicht](http://127.0.0.1:8088/admin/offers?tenant=1).
