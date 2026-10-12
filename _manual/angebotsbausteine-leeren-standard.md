# Angebotsbausteine leeren und allgemeine Standards neu laden

Stand: 08.10.2026. Auf ausdrückliche Nutzerbestätigung umgesetzt, lokal geprüft und für den Nutzerupload bereitgestellt. Nicht hochgeladen; produktive Abnahme offen.

## Verhalten

Die bestehende Aktion **Verwaltung → Bausteine leeren** deaktiviert die bislang aktiven Angebotsbausteine und legt anschließend frische Angebotskopien der aktiven allgemeinen Standards an: Deckblatt (`cover.customer`), Einleitung (`intro.signature`), Kontaktgruppe, Unternehmen, Ansprechpartner und Auftragskontakt. Leistungsbausteine werden dabei nicht geladen. Die Regel gilt unabhängig vom Schalter für Leistungsgruppen und auch dann, wenn das Angebot bereits leer ist.

Bisherige Inhalte, individuelle Preise, Bearbeitungsstände und Gruppenbezüge bleiben in den deaktivierten Instanzen gespeichert. Es gibt keine automatische Wiederherstellung alter Inhalte und keine Bestandsdatenmigration. Die Bibliothek wird nicht verändert. Die neue Kontaktgruppe verweist ausschließlich auf ihre neuen Kontaktinstanzen.

Leeren, Neuanlage und das Ereignis `offer.blocks.cleared` werden gemeinsam in einer Transaktion gespeichert. Ein Fehler bei Neuanlage oder Protokollierung rollt alles zurück. Sind überhaupt keine aktiven allgemeinen Standards vorhanden, wird nicht geleert. Login, Bearbeitungsrecht, technische Angebotsfreigabe, CSRF und Angebotsbearbeitungssperre bleiben wirksam. Der aktive globale Sysadmin benötigt keine Einzelrechte; Kontoaktivität und aktuelle Rollen werden innerhalb der Transaktion geprüft und vor Abschluss erneut kontrolliert. Ein aktivierter Mandanten-Lesepfad erlaubt keinen Rückfall auf diesen bisherigen Schreibweg.

Die bisherige Initialisierung bei der ersten Ladeaktion bleibt unverändert. Die ausdrücklich bestätigte Leerungsaktion ist eine zusätzliche, bewusste Neuinitialisierung. Bereits geleerte Angebote, insbesondere Angebot 532, werden durch den Datei-Upload allein nicht verändert. Nach dem Upload kann dort **Bausteine leeren** nochmals ausgeführt werden, um die Standards zu laden.

## Upload und Rückweg

Genau diese drei Laufzeitdateien in dieser Reihenfolge bereitstellen:

1. `app/Services/OfferBlockResetService.php` (neu; zuerst hochladen)
2. `app/Services/OfferBlockActionService.php`
3. `app/Views/offers/show.php`

Hashliste: `angebotsbausteine-leeren-standard-upload.json`. Keine Migration, kein zusätzlicher Aktivierungsschalter, keine CSS-/JavaScript-Datei und keine neue Asset-Version notwendig. Vor Upload Sicherung der beiden vorhandenen Serverdateien behalten. Bei einem Rückweg zuerst den alten Action-Service und anschließend die alte View zurückspielen; die zusätzliche Serviceklasse kann ungenutzt liegen bleiben. Keine Datenbank zurückspielen: zwischenzeitliche Bearbeitungen und neu erzeugte Instanzen bleiben bestehen.

## Nachweise und offene Abnahme

- Vorheriger produktiver Ablauf und Angebot 532 lesend aufgenommen. Sechs relevante Server-PHP-Dateien unmittelbar vor Bereitstellung erneut gelesen; die vorhandenen Laufzeitdateien stimmen mit der isolierten Ausgangsbasis überein.
- PHP-Syntax der drei Laufzeitdateien sowie `tests/offer_block_actions_new_structure_test.php` bestanden.
- `tests/offer_block_reset_mariadb_test.php` auf gesonderter lokaler MariaDB mit synthetischer, anschließend gelöschter Datenbank bestanden: sechs Standards, Wiederholung, bereits leeres Angebot, Flag an/aus, alte Inhalte/Fremdangebote/Bibliothek erhalten, frische Kontaktbezüge, Auditakteur, aktiver Sysadmin ohne Einzelgrant, normaler Bearbeiter, fehlende Rechte, gesperrtes Konto, Rollenentzug vor/während der Transaktion, Bearbeitungssperre, Betriebsfreigabe sowie vollständiger Rollback bei Insert-/Auditfehlern.
- Bestehende gemeinsame Header-/Alertkomponenten erhalten. `page_back_action('/system/offers/', 'Zurück zur Übersicht')` unverändert. Keine neue Navigation oder Layout-/Assetänderung. Die View enthält ausschließlich zwei Textanpassungen: Bestätigung und Erfolgsmeldung.
- Desktop-Vorher/Nachher der betroffenen Viewausschnitte bei 1440 × 1000 visuell geprüft: genau ein Rücksprung im Kopf, unveränderte Menüposition, lesbare Erfolgsmeldung. Neuer Bestätigungstext im lokalen Browserdialog nachgewiesen. Die Vorschau verwendet echte Viewausschnitte und gemeinsame Styles mit synthetischen Daten, nicht die vollständige produktive Angebotsseite.
- **Offen: mobile Sichtprüfung.** Die Browsersteuerung hat beim Schließen des lokalen Bestätigungsdialogs wiederholt mit Zeitüberschreitung abgebrochen. Daher keine erfolgreiche Mobilprüfung behauptet.
- **Offen: Upload und Zielsystemabnahme.** Nach Nutzerupload normale Neuladung und Prüfung der gesamten betroffenen Angebotsfläche auf Desktop/Mobil sowie ein ausdrücklich freigegebener synthetischer Reset im Zielsystem. Abschlusskriterium: Standards nach der Aktion genau einmal aktiv, Kontakte korrekt zugeordnet, Meldung/Bestätigung/Rücksprung sichtbar und bisherige Inhalte deaktiviert erhalten. Kein produktiver Schreib-, Freigabe-, PDF-Versand- oder Kundentest durchgeführt; unveränderte Versand-/Archivwege sind nicht neu vollständig abgenommen.

Isolierter Prüfstand und Server-Ausgangssicherung: `/private/tmp/weconnect-block-reset-20261008`. Die lokale Datenbankprüfung benötigt die durch `tools/local-test/service-groups-mariadb.sh` gekennzeichnete lokale Instanz; sie akzeptiert keine Produktivdatenbank.
