# Disponenten bei neuen Angebotsversionen

Stand: 08.10.2026. Korrektur lokal geprüft und zum Nutzerupload bereitgestellt; noch nicht hochgeladen oder produktiv abgenommen.

## Ursache und Umfang

Im ausgelieferten bisherigen Versionsweg kopierte `OfferCloneService` Kundenkontakte und Bausteine, aber keine Zeilen mit `assignment_role='dispatcher'` aus `offer_contact_assignments`. Damit fehlten die zuvor ausdrücklich ausgewählten Disponenten in neuen Versionen.

Gemeldeter Fall: Angebot 667 → neue Version 670. Der Nutzer hat bestätigt, dass eine Kollegin die neue Version bereits manuell korrigiert hat. Beide Ansichten wurden ausschließlich lesend geprüft; kein produktiver Kontakt-, Versions-, Status- oder Versandtest wurde ausgelöst. Die Korrektur dieser bestehenden Version bleibt erhalten. Es findet keine nachträgliche Datenreparatur oder Bestandsmigration statt.

`OfferDispatcherCloneService` übernimmt beim bisherigen Modus `version` die Disponenten des unmittelbar gewählten Ursprungsangebots. Kontakt-ID, Rolle, gespeicherte Abteilung (einschließlich 0/NULL), Reihenfolge und Anzeige-/PDF-Schalter bleiben erhalten. Neue Zuordnungen bekommen neue IDs und einen neuen Erstellungszeitpunkt. Ein leerer Quellstand bleibt leer; es werden keine Kontakte aus Stammdaten oder dem Versionswurzelangebot ergänzt. Zwischenzeitliche manuelle Korrekturen in einer Version werden bei einer weiteren Version aus genau diesem Stand übernommen.

Die bestehende Kundenbetreuerübernahme aus dem Kundenstamm und andere Kontaktrollen bleiben unverändert. Der separate Auftrag „Duplizieren“ ist nicht Gegenstand dieses Fixes. Der vorbereitete Mandantenweg kopiert Kontaktzuordnungen bereits über `TenantOfferCloneChildren`; er bleibt unverändert und erhält keine zweite Disponentenkopie. Die gemeinsame Legacy-Schranke verhindert einen direkten Aufruf des neuen bisherigen Kopierdienstes im Mandantenbetrieb.

## Transaktion, Rechte und Darstellung

Der neue Dienst wird ausschließlich innerhalb der vorhandenen Versions-Transaktion nach Anlage des neuen Angebots aufgerufen. Es gibt keine neue Route oder allgemeine Kontakt-Schreibschnittstelle. Bestehende Anmeldung, Rechte, Mandanten- und Versionsgrenzen bleiben in ihren vorhandenen Aufrufwegen. Ein Kopierfehler wird nicht verschluckt; die Version wird über den vorhandenen Transaktionsweg zurückgerollt. Bei einer von außen geführten Transaktion bleibt deren Eigentümer für den Rollback zuständig.

Keine Design-, Layout-, Formular-, PDF-Layout- oder Assetänderung. Die vorhandenen Kontaktanzeigen und PDF-Wege lesen künftig die erhaltenen Disponentenzuordnungen. Keine neue Betriebsfreigabe oder Migration erforderlich.

## Upload und Rückweg

Zwei Laufzeitdateien, in dieser Reihenfolge hochladen:

1. `app/Services/OfferDispatcherCloneService.php` (neu)
2. `app/Services/OfferCloneService.php` (geändert)

Prüfsummen und Abgleich: `angebotsversion-disponenten-upload.json`. Vor Upload den aktuellen Clone-Service sichern. Bei Rücknahme nur die gesicherte Fassung des Clone-Service wiederherstellen; die unreferenzierte neue Dienstdatei darf verbleiben. Keine Datenbank zurückspielen: bereits übernommene Kontakte verwenden das unveränderte Bestandsformat.

## Prüfungen

- Ausgelieferte Clone-/Kontakt-/Kundenbetreuer-/Mandantenkopierdateien vor Umsetzung und vor Bereitstellung schreibgeschützt abgeglichen.
- Fehler mit synthetischem Original und mehreren Disponenten reproduziert; der ursprüngliche Versionsweg lieferte eine leere Disponentenauswahl.
- Regression im vollständigen bisherigen Clone-Service: mehrere Disponenten, gespeicherte Abteilung, Reihenfolge, unterschiedliche Sichtbarkeit, unverändertes Original/fremdes Angebot, Version aus einer Version, Erhalt einer manuellen Korrektur, bewusst leere Auswahl, unveränderte Kundenbetreuerregel und unverändertes Duplizieren. Fehler-Rollback mit eigener und äußerer Transaktion.
- Native MariaDB mit abgeschaltetem Netzwerk und Event-Scheduler: `INSERT … SELECT` mit nativen Platzhaltern, Abteilung NULL, Zielkonflikt ohne Überschreiben, Rollback ohne Teilstand, Legacy-Schranke sowie fehlende Tabelle/ältere optionale Spalten. Testdatenbank nach Prüfung entfernt.
- Bestehende Tests für Angebotskopie, Frachtkopie, Kontaktzuordnungen und Abteilungen/PDF bestanden. Die beiden bestehenden Kopierfixtures melden weiterhin ihre bekannten Benachrichtigungs-Fixturehinweise zu fehlenden Spalten (`wc.email` bzw. `c.default_sales_contact_id`); die Regressionen bestehen. Der neue Regressionstest kapselt Benachrichtigungen ausdrücklich, ohne externe Nachrichten.

- Bestehende native Mandanten-Workflowregression einschließlich Kontakt-/Ressourcengrenzen, Rollenentzug, Kontosperren, globalem Sysadmin, historischen Zuständen und Kopierressourcen ebenfalls bestanden. Erwartete Fehlerfälle im Testprotokoll stammen aus bewusst injizierten Fehlern.

Lokal wiederholbare Tests:

```sh
php tests/offer_dispatcher_clone_test.php
php tests/offer_dispatcher_clone_mariadb_test.php
```

Der MariaDB-Test akzeptiert ausschließlich den bestehenden lokalen Socket-Testpfad mit Eigentümer-/Instanzmarker-/Serverprüfung. Für eine getrennte Testinstanz kann `WECONNECT_TRANSITION_TEST_RUNTIME` mit dem geprüften Namensmuster gesetzt werden. Keine `.env` oder Produktivverbindung wird geladen.

## Offene Abnahme

Status: Nutzerupload und produktive Abnahme offen. Abschlusskriterium: ausgelieferte Dateien prüfen und an einem ausdrücklich autorisierten Testangebot eine neue Version mit vollständig erhaltener Disponentenauswahl, Abteilung und PDF-Sichtbarkeit nachweisen. Angebot 670 bleibt unverändert; keine ungefragte weitere operative Version zum Test anlegen.
