# Angebotsdetail: Preislistenbezug und Kooperationsverknüpfung

Stand 07.10.2026: lokal geprüft und zwei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. **Nicht durch diesen Arbeitsschritt hochgeladen, nicht aktiviert und nicht produktiv abgenommen.** Keine Migration oder Änderung bestehender Fachabläufe.

## Daten und Berechtigungen

`TenantOfferShowRelations` arbeitet innerhalb der konsistenten Lesetransaktion von `TenantOfferShowOverview`. Vor dem Lesen prüft es Betriebsfreigabe, aktiven Akteur, Angebotsleserecht und passenden Mandanten über `TenantOfferAccess`.

Preislisten werden ausschließlich über `customer_price_lists.source_offer_id` dem autorisierten Angebot zugeordnet. Die gemeinsame Unternehmens-ID erlaubt keinen Zugriff auf Preislisten anderer Angebote oder Mandanten. Zusätzlich muss jede gelesene Preisliste zum Unternehmen ihres Quellangebots gehören. Bei widersprüchlicher Zuordnung oder Lesefehler liefert der Bereich keine Teilmetadaten und meldet den Fehler unter `relationErrors`; unabhängige Kooperationsdaten bleiben verfügbar. Der bestehende Rückfall bei noch nicht installiertem optionalem Preislistenmodul bleibt leer.

Die bestehende Projektion liefert weiterhin ID, Unternehmen, Version, Name, Status und Zeitstempel in absteigender Versions-/ID-Reihenfolge. Es werden keine Preislistenpositionen nachgeladen, Preise rekonstruiert, Versionen erzeugt oder aktive Preislisten verändert. Der vorhandene Hinweis in der Angebotsansicht kann denselben Datenvertrag weiterverwenden; die Ansicht selbst wurde nicht verändert.

Kooperationsvereinbarungen bleiben über `cooperation_agreements.offer_id` an das autorisierte Angebot gebunden. Nummer, ID und Zeitstempel entsprechen der bisherigen Auswahl der jüngsten Vereinbarung nach Datum und ID. Für diese Metadaten ist zusätzlich `cooperation.open` erforderlich. Ohne dieses Recht: `canViewOfferCooperation=false`, keine Zeile, ID 0 und leere Nummer. Die spätere Seitenanbindung muss diese Berechtigungsangabe verwenden; eine leere Zeile bei fehlendem Leserecht darf nicht als Erlaubnis für eine Neuanlage interpretiert werden. Erstellen, Öffnen, Löschen, Annahmebedingung und technische Betriebsfreigaben bleiben getrennt zu prüfen.

Statt `latestForOffer()` mit Schema-/Vorlagennachpflege verwendet der Adapter dessen bestehende reine Lesemethode `forOffer()` und übernimmt die erste Zeile. Kein Schema-Ensure, keine Nummernreservierung, kein Anlegen/Löschen und keine Vorlageninitialisierung beim Lesen. Das bisherige leere Ergebnis bei fehlender Kooperationstabelle bleibt erhalten. Aktive globale Sysadmins benötigen keine Mitgliedschaft/Einzelfreigabe; gültiger Angebots-/Mandantenbezug und technische Freigaben bleiben erforderlich.

## Prüfungen

- Acht relevante Serverdateien vor/nach Umsetzung ausschließlich lesend per SFTP abgeglichen, unverändert; neue Klasse auf dem Server nicht vorhanden. Wissensgraph nicht erreichbar, deshalb begrenzte Quelltextanalyse.
- Vier exakte native Referenzfälle: leer, nur Preislisten, nur Kooperation und beide Beziehungen. Gespeicherte Versionen/Status/Zeitstempel, absteigende Reihenfolge sowie historischer Datums-/ID-Gleichstand geprüft.
- Gleiches gemeinsames Unternehmen mit Preislisten/Kooperationen eines anderen Mandanten oder Quellangebots: keine Übernahme. Fehlerhafte Unternehmenszuordnung: keine fremden Namen oder Teilmetadaten; unabhängiger Bereich erhalten.
- Eigenes Kooperationsleserecht und dessen Entzug, fremde/verborgene Angebote, falscher Mandant, Betriebsflag, Sysadmin ohne Mitgliedschaft trotz individueller Verweigerung, Kontosperre und Rollenentzug geprüft.
- Parallel geänderte Preislisten, Kooperationsnummern und Rechte bleiben innerhalb der bestehenden Detailansicht konsistent; der nächste Aufruf sieht den neuen Stand. Fehlende Transaktion wird abgewiesen.
- Expliziter Testwächter gegen Schreib-/DDL-Versuche und globale PDO-Rückfälle; Dateninventur einschließlich gespeicherter Preise unverändert. Vorhandene native Workflow-/Detail-/Prüflisten-/Statuskette ebenfalls bestanden. Sieben neue/geänderte PHP-Dateien syntaktisch geprüft.
- Keine Views, CSS, JavaScript oder PDFs verändert. Keine operative Datenänderung, kein Echtversand. Browser-/Produktivabnahme der vollständigen Angebotsansicht bleibt offen.

Evidenz: `/private/tmp/weconnect-offer-relations-m8yxn65_/evidence/`. Bericht: `_docs/mandantenfaehigkeit/angebotsdetail-preislisten-kooperation-2026-10-07.json`.

## Nutzerupload und Rückweg

Zusammengehörige Dateien in dieser Reihenfolge:

1. `app/Tenancy/TenantOfferShowRelations.php`
2. `app/Tenancy/TenantOfferShowOverview.php`

Keine Migration oder Flagänderung. Die bestehende Übersichtdatei zuvor sichern; bei Rücknahme zuerst deren gesicherten Stand wiederherstellen. Zwischenzeitliche Änderungen abgleichen, keine Datenbank zurückspielen. Die dann unbenutzte neue Klasse darf verbleiben. Fünf Test-/Referenzdateien und Dokumentation liegen ebenfalls im Projekt, sind für den Laufzeitupload nicht erforderlich.

Das kumulative Manifest bleibt wegen der separat dokumentierten Herkunftsprüfung zweier älterer Dateiabweichungen für einen pauschalen Komplettupload gesperrt. Dieses Delta benötigt keinen Komplettupload.

## Offen

Vollständige Bestandsansicht und Aktionsanbindung, Kommentare-/Notizen-Rechteentscheidung, historische Disponentenanzeige, Reparatur der zuvor dokumentierten älteren Formular-Testumgebung sowie produktive Desktop-/Mobilabnahme. Die Anzeigevorbereitung aktiviert weder Kooperations- noch Preislisten-Schreibwege.
