# Angebotsdetail: Leistungsgruppen mandantenbezogen speichern

Stand 13.10.2026: lokal geprüftes Backendpaket, zum Nutzerupload bereitgestellt. Kein Upload, keine neue HTTP-Anbindung oder Aktivierung durch den Assistenten.

## Verhalten

`OfferServiceGroupService::mutateForTenant()` nimmt handelnden Benutzer, Mandant, Angebot, bisherige Versionskennung, Aktion und Eingaben ausdrücklich entgegen. Es führt dieselben Fachmethoden wie der bisherige Aufruf `mutate()` aus: Gruppe anlegen oder bestehende Logistikgruppe übernehmen, zuordnen, sortieren, löschen, wiederherstellen, alte Gruppenüberschrift entfernen, Vorlage laden und Einzelbaustein laden. Allgemeine Anfangsbausteine, additive Vorlagen, Zuordnungsvorschriften, Versionsprüfung und Wiederherstellungsschlüssel bleiben erhalten.

Der neue `TenantOfferServiceGroupAccess` prüft technische Mandantenfreigabe, Akteur, Angebotsmandant, Objektbereich und `action.offers.edit` innerhalb der Schreibtransaktion und unmittelbar vor dem Commit erneut. Die bisherige `OfferEditLockService`-Regel bleibt maßgeblich; eine zusätzliche Freigabestatus-Sperre wird nicht eingeführt. Aktive globale Sysadmins benötigen keine Mitgliedschaft oder Einzelrechte. Kontosperre, Rollenentzug, gültiger Mandantenbezug und technische/fachliche Sperren bleiben wirksam.

Im neuen Pfad läuft die Transaktion mit SERIALIZABLE. Angebotsinstanzen und Versionskennung werden im gesperrten Datenstand verarbeitet; konkurrierende Rechteänderungen können nicht mitten in dieser Transaktion committen. Nachfolgende Aufrufe berücksichtigen den neuen Berechtigungsstand. Sperrkonflikte oder Deadlocks dürfen als fehlgeschlagene Anfrage zurückkommen; keine automatische Wiederholung einer fachlichen Aktion. Produktive Last/Sperrzeiten sind noch nicht abgenommen.

Änderung und vorhandener `offer_service_group_events`-Eintrag committen gemeinsam mit dem tatsächlichen Akteur. Scheitern Protokollierung, neue Referenzen oder abschließende Berechtigung, wird alles zurückgerollt. Eine veraltete Versionskennung verändert weder Instanzen noch Protokoll.

Globale Bausteine und Bausteinvorlagen bleiben gemäß Nutzerentscheidung ohne zusätzliche Einzelgrants nutzbar. Neu materialisierte Instanzen werden mit `TenantOfferCalculationAccess` auf ihre Kalkulationsbezüge geprüft; ein globaler Baustein gewährt keinen Zugriff auf einen eingebetteten fremden Tarif oder eine fremde Instanz. Die vorhandene Ausstellerressourcenprüfung gilt bei tatsächlich neu angelegten Instanzen. Alte Inhalte werden bei reinen Gruppenänderungen weder neu interpretiert noch neu bewertet. Die bestehenden IDs stehen als mögliche lokale Zuordnungsziele zur Verfügung. Kein Schema- oder Katalogschreiben, kein Versand, keine PDF-Neuerzeugung.

Der bisherige Aufruf `mutate()` behält seine Legacy-Zugriffsprüfung und fachlichen Methoden. Neue und alte Pfade teilen dieselbe Implementierung; keine auseinanderlaufende Kopie der acht Aktionen.

## Native Prüfungen

- Neun relevante Serverdateien vor Umsetzung und vor Übergabe ausschließlich lesend verglichen; unverändert. Die eingefrorene Mutationsreferenz entspricht dem Serverdienst bis auf den Klassennamen.
- 14 exakte Vorher-/Nachhervergleiche über alle acht Aktionen, explizite Altgruppenübernahme, alte/neue Vorlagen, leeres Angebot mit Anfangsbausteinen und Einzelbausteine. Gespeicherte Zeilen und Ereignisse einschließlich tatsächlichem Akteur verglichen; nur zufällige Löschschlüssel normalisiert, Zeit synthetisch fixiert.
- Fremde Angebots-/Gruppen-/Kind-IDs, falscher Mandant, fehlender Objektzugriff, verborgenes Angebot, veraltete Versionskennung, wiederholte Wiederherstellung, unpassende Leistungsart, Leserecht ohne Schreiben, Sysadmin ohne Mitgliedschaft mit Einzelverweigerung, Kontosperre und Rollenentzug geprüft.
- Bestehende Angebotssperren, erhaltener Umgang mit Freigabestatus, abgeschaltete Betriebsfreigaben und bereits offene Transaktion geprüft. Kein globaler PDO-Zugriff oder DDL im neuen Schreibpfad.
- Fremder eingebetteter Tarif abgewiesen; ausdrücklicher Grant erlaubt, Entzug wieder wirksam. Fremde eingebettete Instanz abgewiesen. Gespeicherte historische Inhalte bei bloßer Umgruppierung erhalten.
- Fehler beim Ereignisschreiben rollt eine mehrteilige Vorlagenanlage vollständig zurück. Ein testweise innerhalb derselben Transaktion entzogener Zugriff wird durch die Abschlussprüfung erkannt; Instanzen, Ereignis und testweise Rechteänderung rollen zurück.
- Zweite echte Datenbankverbindung: konkurrierender Rechteentzug wartet auf die laufende Schreibtransaktion; nach deren Abschluss committed er und verhindert die nächste Aktion.
- Bestehende native Legacy-Gruppenregression einschließlich allgemeiner Anfangsbausteine, Basis/Allgemein, Altgruppen-Ziehen, Kopierbezüge und Rollbacks bestanden. Eingebundene Angebotsworkflow-Regressionskette sowie Syntax der sechs PHP-Dateien bestanden.

Tests ausschließlich mit synthetischen Daten in zwei lokalen Socket-MariaDB-Instanzen ohne Netzwerk-/Ereignisjobs. Im ersten Mandantentest war der als fremd gedachte Tarif durch die vorgelagerte Fixture noch dem eigenen Mandanten zugeordnet; der Aufbau wurde ausdrücklich korrigiert und der vollständige Lauf wiederholt. Keine Änderung der Prüfungserwartung oder Produktivdaten.

Nachweise: `_docs/mandantenfaehigkeit/angebotsdetail-leistungsgruppen-schreiben-2026-10-13.json`; vollständige lokale Logs unter `/private/tmp/weconnect-offer-group-writes-20261013/evidence/`.

## Upload und Rückweg

Die zwei geprüften Laufzeitdateien liegen im normalen Projektordner. Vorhandenen Dienst sichern und ausschließlich dieses Delta nach `angebotsdetail-leistungsgruppen-schreiben-upload.json` in dieser Reihenfolge hochladen:

1. `app/Tenancy/TenantOfferServiceGroupAccess.php`
2. `app/Services/OfferServiceGroupService.php`

Keine neue Migration, Einstellung oder Asset-Version. Bestehende Leistungsgruppen-/Angebotsfreigaben nicht ändern. Das Schema und die bisherigen Hilfsdienste bleiben Voraussetzungen; keine automatische Einrichtung. Das separate Kontaktkatalogpaket behält seine zweistufige Bereitstellung samt CLI-Abschluss. Kein kumulativer Komplettupload: dessen offene Herkunftsnachweise bleiben unabhängig bestehen.

Vor späterer HTTP-Aktivierung kann der gesicherte Dienst wiederhergestellt und danach der neue Zugriffsadapter entfernt werden. Kein Datenbank-Restore; gespeicherte Gruppen, Inhalte, Ereignisse und zwischenzeitliche Änderungen erhalten. Nach Anbindung eines neuen Aufrufers muss dessen Rückweg zusammen mit diesem Dienst geplant werden; nicht einen benötigten Einstieg entfernen.

## Noch offen

Der bestehende Controller ruft weiterhin ausschließlich den Legacy-Einstieg auf. Für die volle Mandantenansicht fehlen noch die passende HTTP-/Kontext-/Formularanbindung und der Vorher-/Nachhervergleich der gesamten Bedienung. CSRF, signierte Mandantenformulare, bestehende Rücksprünge, Fehlermeldungen und offene Formulare sind dort unverändert abzusichern. Der neue Backendaufruf ersetzt diese Prüfungen nicht. Keine View, kein Asset und kein Layout bearbeitet; keine neue visuelle Desktop-/Mobil- oder produktive Abnahme. Der vorhandene gemeinsame Kopf mit `page_back_action()` bleibt unberührt.

## NIS2 und Betrieb

Im Umfang berücksichtigt: Mandantentrennung, aktuelle Zugriffsprüfung, integrer Akteursnachweis, atomare Protokollierung, Schutz vor veralteten Formularständen, Erhalt historischer Daten und rückbaubare Bereitstellung. Neue Abhängigkeiten, Secrets, MFA-Regeln, Runtime-URLs, externe Jobs oder Meldestrukturen entstehen nicht. Vorfälle und Wiederherstellung bleiben gemäß `07-sicherheit-und-notfall.md` zu behandeln; das Ereignisprotokoll ersetzt keine organisatorischen Meldeprozesse. Die heute bereits geprüfte österreichische Rechtsquelle und die Grenzen des erneuten EUR-Lex-/Stichtagsabrufs stehen in `angebotsdetail-leistungsgruppen.md`. Keine neue rechtliche Einordnungsentscheidung oder NIS2-Konformitätsbehauptung. Operative Last, Zielsystemabnahme und betreiberbezogene organisatorische Pflichten bleiben offen.
