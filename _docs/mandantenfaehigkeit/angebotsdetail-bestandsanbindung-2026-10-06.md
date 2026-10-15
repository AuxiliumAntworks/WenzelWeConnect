# Angebotsdetail: belegte Abhängigkeiten vor Bestandsanbindung

Stand 06.10.2026, OP-008. Lesende Aufnahme des aktuellen Servercodes; keine produktive Angebotsansicht geöffnet, die automatische Schreibwirkungen auslösen könnte. `OfferController`, `OfferShowDataService`, `OfferShowMaintenanceService`, `offers/show.php` und `TenantOfferController` stimmen im gelesenen Stand mit dem Projekt überein. Die folgenden Befunde sind eine Codeaufnahme, keine vollständige Browser-/Fachabnahme.

Die aktuelle lokale Pilotroute rendert weiterhin `tenancy/offer-detail`. Der vorhandene volle Ablauf liegt in `OfferController::offerShow()` und `offers/show.php`. Nur die View auszutauschen würde Daten fehlen lassen und bestehende Nebeneffekte unkontrolliert übernehmen.

| Bereich | Bestehender Pfad / Wirkung | Abschlusskriterium für die Anbindung |
| --- | --- | --- |
| Datensatz, Adresse, Kontakte, Inhaber | `OfferShowDataService::offer`, `CustomerAddressService::applyOfferRecipient`; weitgehende Bestandsprojektion | Gleiches vollständiges Datenmodell, aktueller Angebots-/Mandantenzugriff, gemeinsame Unternehmensdaten und gültige Ansprechpartnerbezüge |
| Entsperrung und automatische Pflege | `OfferEditAccess::handleUnlock`, erneutes Laden, `OfferShowMaintenanceService::run`; Kontakt-/Buchungsbausteine, automatische Struktur und Einleitung | Bestehende Auslöser und Fachbedingungen erhalten; jeden schreibenden Teil am selben Mandanten/Datensatz unter aktueller Berechtigung absichern; nicht beim bloßen View-Wechsel unkontrolliert ausführen |
| Positionen, Bausteine, Fracht, Prüfung | `OfferShowDataService::sections`, `OfferValidationService`, Bibliothek/Kategorien/Gruppen/Branchen, Tarife | Aktuelle Angebotsinstanzen vollständig erhalten; fremde Bibliotheken nur bei ausdrücklicher Freigabe; historische Frachtstände nicht aus aktuellen Tarifen ersetzen |
| Vorversionen, Archive, Dokumente, Zugriffe | `OfferPreviousVersionsService`, `OfferPdfArchiveService`, `OfferPublicDownloadService`, `OfferDetailSupplementService` | Verknüpfte Daten/Aktionsrechte getrennt prüfen; bestehende Zähler, Fehlerhinweise und Downloads erhalten |
| Kommentare, Notizen, Leads | `OfferShowDataService::comments`, `OfferCommentRenderer`, heutiger Pilot `TenantOfferCommentReader` | Vollständige historische Inhalte, Bearbeitungs-/Leserechte und bestehende Kommentardarstellung erhalten; Pilotprojektion ist kein Ersatznachweis |
| Kundenlink, Freigabe und Empfänger | `OfferPortalTokenService::url`, `OfferApprovalDataService`, Kontaktzuordnung/Disposition/Kundenkontakte | Bestehende Linkfunktion einschließlich möglicher Tokenanlage separat absichern; ausdrückliches Offenlegungsrecht erhalten; keine Tokenanlage im ungeprüften Leser |
| Aktionen und Formulare in der vollen View | Status, Papierkorb/Wiederherstellung, Bearbeiten, Freigabe, Versand, Kopieren/Version, Logistikübernahme, Baustein-/Vorlagenaktionen, Kooperation und ergänzende Dialoge | Vorhandene Elemente und Formulare an ihre geprüften Mandantenpfade anbinden; dieselben Objekt-/Aktionsrechte in Anzeige und Schreibweg; keine still entfernten oder zusätzlichen Schritte |
| Ergänzende Fachwerte | Potential, externe Aufträge, Preislisten/Kooperation; teilweise Services direkt aus der View | Einzelne Fachrechte und mandantenbezogene Werte erhalten; gemeinsame Kontakte nicht künstlich isolieren |

Nächste Umsetzung: passende vollständige PageData-Aufbereitung und klar abgegrenzte Bestands-Pflegewege, dann die vorhandene View anbinden. Synthetische Vorher-/Nachher-Fälle für freies/gesperrtes Angebot, fehlende Daten, Historie, unterschiedliche Aktionen und Mandanten; anschließend gesamte Desktop-/Mobilfläche und Browser-POST vergleichen. Design/Workflow bleiben bindend; Unsicherheit vor dem betroffenen Teil gezielt klären.

Die Versandklärungswarnungen sind ein separat abgeschlossenes lokales Teilpaket: `_manual/angebotsversand-klaerungsrueckmeldung.md`. Sie ersetzen diese noch offene vollständige Bestandsanbindung nicht.

## Fortschreibung 07.10.2026

Die automatische Einleitung ist als eigener, noch nicht angebundener Backenddienst lokal nativ geprüft; sieben Bestandsvergleiche und Mandanten-/Rechte-/Rollbackfälle. Die bestehende Tagespreiserkennung über Bibliothekseintrag 45 bleibt erhalten. Keine Darstellung geändert. Details: `_manual/angebotsdetail-automatische-einleitung.md`.

Der Nutzer hat am 07.10.2026 ausdrücklich festgelegt: automatische Strukturpflege nur mit Bearbeitungsrecht. Diese Bedingung ist im bestehenden Detailaufruf lokal umgesetzt und mit 37 Kontrollflussfällen geprüft; nach Nutzerupload produktiv zu prüfen. Für die spätere Mandanten-Orchestrierung gilt dieselbe Entscheidung. Kontakt-/Buchungskatalogpflege, vollständige Datenprojektion, Aktionen und Zielabnahme stehen weiterhin aus.

## Fortschreibung 07.10.2026 – Strukturpflege

`TenantOfferAutomaticStructure` setzt die bestätigte Bearbeitungsbedingung auch am Mandanten-Schreibdienst um. Neun native Vergleiche von Reihenfolge, Nummern und Parentbezügen sowie Berechtigungs-/Rollbackfälle bestanden. Noch keine Routenanbindung; Katalogpflege und volle View-Daten/Aktionen bleiben offen. Serverabgleich zeigt die vorherige Bearbeitungsprüfung im alten Detaildienst noch nicht produktiv. Übergabe und Nachweisgrenzen: `_manual/angebotsdetail-automatische-struktur.md`.

## Fortschreibung 07.10.2026 – Kopf, Kundenkontakte und Vorversionen

`TenantOfferShowOverview` liefert den vollständigen bisherigen Kopfdatensatz und Kundenkontaktvertrag sowie jede sichtbare Vorversion unter aktueller Objektberechtigung. Elf Bestandsvergleiche, Datenbank-Schreibschutz und gleichzeitige Stammdatenänderungen nativ geprüft. Historischer Hauptkontakt-Nachtrag durch reine Anzeigeprojektion ersetzt. Noch nicht an eine Route angeschlossen. Interne Kontakte/Dispositionsfallback, Katalogpflege, volle Bereiche/Prüfhinweise und Aktionen bleiben offen; keine Gesamt- oder Produktivabnahme. Details: `_manual/angebotsdetail-stammdaten.md`.

## Fortschreibung 07.10.2026 – interne Ansprechpartner

Direkte Innendienst-, Außendienst- und Disponentenzuordnungen einschließlich angebotsbezogener Abteilung in derselben Lesemomentaufnahme vorbereitet. Sieben native Daten-/HTML-Bestandsvergleiche und bestehende Übersicht-/Workflowtests bestanden. Historischer Tagespreis-Disponentenrückfall ohne aktuelle Mitgliedschaft ist ausdrücklich noch offen und beim Nutzer angefragt; vor Anbindung Entscheidung und Bestandsvergleich erforderlich. Keine Routen- oder Oberflächenänderung. Details: `_manual/angebotsdetail-interne-kontakte.md`.

## Fortschreibung 07.10.2026 – Zähler und Vorlagen

Die bestehenden Dokument-, Archiv- und Download-Protokollzähler sowie Bausteinvorlagen sind in der gemeinsamen Lesemomentaufnahme vorbereitet. Bisherige Zählweise einschließlich historischer nicht unveränderlicher Archiv-PDFs erhalten, getrennte Leserechte und explizite Vorlagenfreigabe angewendet. Fünf native Datenvergleiche sowie parallele Dokument-/Freigabeänderung bestanden; bisherige Übersicht-/Kontakt-/Workflowtests bestehen. Keine Routen-/Oberflächenänderung und keine Gesamt- oder Produktivabnahme. Details: `_manual/angebotsdetail-zaehler-vorlagen.md`.

## Fortschreibung 07.10.2026 – gespeicherte Positionen/Fracht

`items` und `freightLines` innerhalb derselben Lesemomentaufnahme vorbereitet. Acht native Datenvergleiche erhalten gespeicherte Werte, Reihenfolge, inaktive/gelöschte Quellen und Fracht ohne Matrix. Vorhandene Quellen benötigen Ressourcenfreigabe und passende Angebots-/Tarifbezüge; unzulässige Frachtsektion liefert einen getrennten Abschnittsfehler, keine fremden Metadaten. Keine Matrixrekonstruktion oder Sendefähigkeitsentscheidung. Bausteinaufbereitung und Vollständigkeitsprüfung lesen im Bestand zusätzliche globale Struktur-/Bibliotheks-/Einstellungswerte und bleiben vor Routenanbindung gesondert abzusichern. Details: `_manual/angebotsdetail-positionen-fracht.md`.

## Fortschreibung 07.10.2026 – geladene Bausteine und Nummerierung

Vollständige Instanzprojektion einschließlich beider Editorschemata, Nummerierung und Reihenfolge mit neun nativen Bestandsvergleichen vorbereitet. Gemeinsame Sortierdienste verwenden optional einen ausdrücklich übergebenen Strukturkontext; ohne Parameter bisheriger Weg. Autorisierte Regelprojektion aus der automatischen Strukturpflege gemeinsam wiederverwendet; diese besteht unverändert ihre neun Bestandsvergleiche. Keine Katalog-/Nummernschreibwirkung beim Lesen. Einzelbausteinauswahl, Kandidaten der Prüfhilfe und vollständige Checkliste bleiben offen. Fünf zusammengehörige Laufzeitdateien bereitgestellt, keine Routenanbindung oder produktive Abnahme. Details: `_manual/angebotsdetail-bausteinanzeige.md`.

## Fortschreibung 07.10.2026 – Einzelbausteinauswahl und Prüfkandidaten

`availableBlocks` mit sechs nativen Datenvergleichen für Sparten/Reihenfolge vorbereitet. Gemeinsame Sortierung erhält optionalen ausdrücklich autorisierten Strukturkontext. Neuer Kandidatenleser filtert Ressourcen vor Trefferlimit und bevorzugtem Kontakt-Platzhalter; bestehender unbeschränkter Aufruf unverändert verglichen. Vollständige Checkliste mit weiteren Bibliotheks-/Einstellungsbezügen bleibt offen; Kandidatenadapter noch nicht in eine neue vollständige Checkliste integriert. Vier Laufzeitdateien bereitgestellt, keine Routenanbindung oder Gesamt-/Produktivabnahme. Details: `_manual/angebotsdetail-bausteinauswahl.md`.

## Fortschreibung 07.10.2026 – Vollständige Prüfliste mit explizitem Datenstand

23 vollständige Ergebnisvergleiche gegen eingefrorenen Serverdienst bestanden, einschließlich bestehendem Aufruf ohne Kontext. Globale Regeln/Länder werden im expliziten Snapshot frisch gelesen; Struktur, sichtbare Kontakte und Treibstoffergebnis ausdrücklich übergeben. Noch kein autorisierter Mandantenadapter, kein `check` in der neuen Gesamtaufbereitung, keine Route/Aktivierung. Nutzerentscheidung 07.10.: Globale Kataloge unmittelbar für alle Mandanten verwendbar, ohne zusätzlichen Einzelgrant. Die überholten Katalogbeschränkungen in vorbereiteten Lese-/Schreib-/PDF-Pfaden sind vor Aktivierung konsistent anzupassen; Tarifmatrizen und Angebotsdaten bleiben mandantenbezogen. Details und Abschlusskriterien: `_manual/angebotspruefung-datenstand.md`.

## Fortschreibung 07.10.2026 – Globale Katalognutzung umgesetzt

Die gemeinsame Ressourcenprüfung erlaubt die vier ausdrücklich globalen Arten ohne Eigentum/Einzelfreigabe, prüft aber Quellzeile und gültigen Mandanten. Fünf übrige Arten bleiben mandantenbezogen; globale Bausteine umgehen keine verknüpften Tarifgrenzen. Das Übernahmetool spart globale Kataloge aus und erhält alte Registrierungen. Zwei Laufzeitdateien und aktualisierte Regressionen bereitgestellt, keine Routenanbindung/Migration. Der vollständige Prüfadapter und die Endabnahme bleiben offen. Details: `_manual/angebotskataloge-global.md`.

## Fortschreibung 07.10.2026 – Vollständige Prüflistendaten angebunden

Der vorbereitete Detailkoordinator enthält jetzt `check`, `issueGroupCandidates` und `validationErrors`. Der neue Adapter prüft Angebots-/Akteur-/Ausstellerbezug und sichtbare aktive interne Kontakte des Mandanten im selben konsistenten Datenstand. Globale Kataloge unmittelbar verwendbar, gespeicherte Frachtpositionen ohne zusätzliche Matrixpflicht. 23 bestehende Prüflistenreferenzen, 21 vollständige Adaptervergleiche, zwei bestehende Objektsperren und zusätzliche Rechte-/Parallelitäts-/Fehlerprüfungen bestanden. Zwei Dateien im Projekt für Nutzerupload; keine neue Route oder Aktivierung. Vollständige Bestandsansicht, Kommentare/Notizen, weitere Aktionen, historische Disponentenentscheidung und Browser-/Produktivabnahme bleiben offen. Details: `_manual/angebotspruefung-mandantenzugriff.md`.

## Fortschreibung 07.10.2026 – Status und Freigabeanzeige

`TenantOfferShowState` bindet die vorhandenen Status-/Ablehnungskataloge ohne Initialisierung und die historischen Freigabezeilen mit separatem Leserecht in den Detailkoordinator ein. Sechs exakte native Serverreferenzen und zusätzliche Rechte-/Parallelitäts-/Schreibversuchsprüfungen bestanden. Keine öffentliche Seitenaktivierung. Vier Laufzeitdateien im Projektordner bereitgestellt. Kommentar-/Notizrechteentscheidung, Gesamtansicht und Zielabnahme offen. Ein unverändert fehlschlagender älterer Formular-Testaufbau ist als eigener Nachweispunkt dokumentiert. Details: `_manual/angebotsdetail-status-freigaben.md`.

## Fortschreibung 07.10.2026 – Preislisten- und Kooperationsbezüge

`TenantOfferShowRelations` ergänzt die bisherigen Preislistenmetadaten und die jüngste Kooperationsreferenz aus dem autorisierten Quellangebot. Gemeinsame Kunden erweitern keinen Angebots-/Mandantenzugriff. Fehlerhafte Unternehmenszuordnung liefert keine Teilmetadaten; Kooperation benötigt ein eigenes Leserecht. Vier native Serverreferenzen und Grenz-/Parallelitäts-/Schreibschutzprüfungen sowie bestehende Angebotskette bestanden. Zwei Dateien im Projekt für Nutzerupload; keine vollständige Seiten- oder Schreibwegaktivierung. Offene Kommentare-/Notizenrechte, historische Disponentenentscheidung, Aktionsanbindung, ältere Formular-Testumgebung und Zielabnahme bleiben geführt. Details: `_manual/angebotsdetail-preislisten-kooperation.md`.

## Fortschreibung 12.10.2026 – Kommentare/Notizen und historische Disposition

12.10.2026: Nutzerentscheidungen bestätigt und lokal umgesetzt: Kommentare/Notizen gemeinsam über comments.view; historische Tagespreis-Disposition ohne heutige Mitgliedschaft als reine Anzeige erhalten. Beide Datenbereiche im vorbereiteten Detailkoordinator integriert; native Workflow-/Kopf-/Kontakt-/Historienprüfungen und identische Renderer-Ausgabe bestanden. Alter Entsperr-/Formular-Testaufbau repariert. Zwei Laufzeitdateien zum Nutzerupload; keine Route/Aktivierung. Vollständige Seite/Aktionen/Zielabnahme bleiben offen. Zusätzliche Prüflistenregression scheitert auch mit unverändertem Serverkoordinator an fehlendem Lagerlogistik-Testkatalog. Details: `_manual/angebotsdetail-kommentare-disponenten.md`.


## Fortschreibung 12.10.2026 – Sperranzeige und geschlossene Testlücke

Sperrstatus und Sperrgrund im vorbereiteten Detaildatenmodell aus derselben autorisierten Momentaufnahme ergänzt. 33 exakte Bestandsvergleiche für Status, Versand/Download/Antwort und Entsperrzeit bestanden. Lagerlogistik-Testvoraussetzung repariert; die gemeinsame Detailkette einschließlich Prüfliste, Preislisten/Kooperation, Kommentaren und historischer Disposition besteht vollständig. Eine Backenddatei zum Nutzerupload, keine Route/Migration/Aktivierung. Entscheidung zur globalen Kontakt-/Auftragskontakt-Katalogpflege angefragt; vollständige Seite/Aktionen und Zielabnahme bleiben offen. Details: `_manual/angebotsdetail-sperranzeige.md`.


## Fortschreibung 12.10.2026 – bestätigte Katalogpflege

Nutzerentscheidung umgesetzt: globale Kontakt-/Auftragskontakt-Katalogpflege als einmalige, transaktionale CLI-Vorbereitung mit Vorschau-Prüfwert und dauerhaftem Vorher-/Nachhernachweis. Detailaufruf entfernt; weitere Initialisierungen erhalten nach erfolgreicher Vorbereitung spätere Katalogänderungen. Automatische Struktur/Einleitung mit Bearbeitungsrecht unverändert. Sechs native Bestandsvergleiche, CLI-/Rollback-/Parallelitätsfälle sowie 35 Kontrollflussfälle und fünf Bestandsregressionen bestanden. Vier Dateien in zwei Stufen zum Nutzerupload; einmaliger Werkzeuglauf zwischen den Stufen erforderlich. Keine Angebots-Mandantenaktivierung oder produktive Abnahme. Details: `_manual/angebotsdetail-katalogvorbereitung.md`.


## Fortschreibung 12.10.2026 – automatische Pflege

Automatische Struktur und Einleitung im internen Mandanten-Pflegekoordinator zusammengeführt; Rechte, Sperren, Reihenfolge und unabhängige Fehlerbehandlung erhalten. Aktuelle Serverregeln für Leistungsgruppen übernommen. Sieben kombinierte und sechs Leistungsgruppenvergleiche, bestehende Einleitungs-/Strukturreferenzen, Zwei-Verbindungs-Rechte-/Sperrtests und Kontrollflussprüfungen bestanden. Drei Laufzeitdateien bereitgestellt; keine Route/Aktivierung. Vollständige Seiten-/Aktionsanbindung und Zielabnahme bleiben offen. Details: `_manual/angebotsdetail-automatische-pflege.md`.


## Fortschreibung 13.10.2026 – Leistungsgruppen

Leistungsgruppendaten in der gemeinsamen autorisierten Detailmomentaufnahme ergänzt: aktive und wiederherstellbare Gruppen, globale Katalogvorgaben, unveränderte Versionskennung und aktueller Bearbeitungs-/Sperrkontext. Acht native Bestandsvergleiche und die vollständige bisherige Detail-/Historienkette bestanden; Mandantengrenzen, Sysadmin, Rechteentzug und parallele Änderungen geprüft. Zwei Laufzeitdateien zum Nutzerupload bereitgestellt, keine Route/Aktivierung. Vollständige Seiten-/Aktionsanbindung einschließlich mandantenbezogener Leistungsgruppenmutationen und produktive Abnahme offen. Details: `_manual/angebotsdetail-leistungsgruppen.md`.

Die vorhandenen Formulare zeigen auf `/system/offers/service-groups`; `OfferServiceGroupService::authorize()` verlangt weiterhin `LegacyOfferAccess`. Vor voller Seitenanbindung sind diese Mutationen einschließlich Revision, Wiederherstellung, Protokollierung, Vorlagen und Einzelladen mandantenbezogen zu integrieren und separat zu prüfen. Der neue Leseadapter allein autorisiert sie nicht.


## Fortschreibung 13.10.2026 – Leistungsgruppen-Schreibdienst

Alle acht Leistungsgruppenaktionen erhalten einen ausdrücklichen Mandanteneinstieg mit gemeinsamer Bestandslogik, transaktionaler Zugriffsprüfung und Abschlussprüfung. Neue Kalkulationsbezüge werden vor Commit geprüft; Änderung und Akteursereignis rollen gemeinsam zurück. 14 exakte native Serververgleiche, bestehende Legacy-Gruppen-/Angebotsregressionen sowie Rechte-, Versions-, Rollback- und Zwei-Verbindungs-Prüfungen bestanden. Zwei Laufzeitdateien zum Nutzerupload; keine Route/Aktivierung. HTTP-/Formularanbindung, gesamte Bestandsansicht und produktive Abnahme bleiben offen. Details: `_manual/angebotsdetail-leistungsgruppen-schreiben.md`.

Damit ist der vorherige Blocker auf Backendebene geschlossen. Der bestehende Controller bleibt Legacy; nächster Abschluss ist die Bestandsanbindung mit signiertem Mandanten-/Arbeitsplatzkontext, CSRF, unveränderten Formularen/Fehlerwegen und nativer HTTP-/Browserprüfung. Keine Aktivierung allein aufgrund des neuen Dienstes.


## 13.10.2026 – OP-008: Leistungsgruppen-Dialoganbindung

Lokal geprüfter neuer Mandantencontroller und autorisierte Formularmomentaufnahme für die bestehenden Leistungsgruppen-Dialoge bereitgestellt. Signierter Benutzer/Mandant/Arbeitsbereich/Angebot/Revision, CSRF, aktuelle Rechte und vorhandene Sperren; neun aktuelle Aktionen einschließlich Pfeilsortierung. 42 Controllerfälle, sieben native Dialogreferenzen, echte Speicherung mit erneutem Laden und Replay-/Rechteentzug, zehn unveränderte Legacy-Ausgaben sowie 20 pixelgleiche Desktop-/Mobilzustände bestanden. Fünf Laufzeitdateien, keine Routenumschaltung/Migration/Aktivierung durch dieses Paket.

**Offener Abschluss:** sämtliche Formular-/Linkeinstiege der vollständigen Angebotsübersicht einschließlich Ziehen, Wiederherstellen, Vorlagen, Einzelbausteinen und Pfeilen signiert anbinden; offene alte Formulare/Sitzungen und Signaturablauf ohne Eingabeverlust prüfen; dann zusammenhängende deklarative Routenanbindung und Zielsystem-/Fachabnahme. Bestehender Legacy-Controller bleibt eingetragen. Übergabe: `_manual/angebotsdetail-leistungsgruppen-formulare.md`; Nachweise: `_docs/mandantenfaehigkeit/angebotsdetail-leistungsgruppen-formulare-2026-10-13.json`.


## 13.10.2026 – OP-008: Leistungsgruppen-Einstiege der Übersicht

Optionalen gemeinsamen Formularbezug in die vorhandene Angebotsübersicht eingebaut: Ziehen, Wiederherstellen, Sortierpfeile, Vorlagen- und Einzelbausteinladen sowie mandantengenaue Dialog-/Tastaturlinks. Vier Legacy-Zustände bytegleich; 35 gerenderte Formulare, tatsächliche Browserübermittlung, native Speicherung mit erneutem Laden und Rechte-/Replayprüfung bestanden. Acht Desktop-/Mobilzustände und drei mobile Aktionsflächen unverändert (elf pixelgleiche Bildpaare). Fünf Laufzeitdateien bereitgestellt, keine Routenumschaltung/Migration/Aktivierung.

**Nächster offener Abschluss:** vollständiger Mandantenaufrufer muss den Kontext aus autorisierter Detailmomentaufnahme und verifiziertem Arbeitsbereich übergeben. Alte unsignierte und abgelaufene Formulare/Sitzungen benötigen vor Umschaltung einen geprüften Übergang ohne Eingabeverlust. Der separate Bestandspfad `/system/offers/remove-block` für alte Logistikgruppenüberschriften bleibt ebenfalls offen; keine stillschweigende Umdeutung oder zusätzliche Bestätigung eingebaut. Zwei vorausgehende Mandantenklassen waren beim lesenden Serverabruf nicht verfügbar: Vorgängerpaket weiterhin ausdrückliche Uploadvoraussetzung. Produktive Zielsystem-/Fachabnahme offen. Details: `_manual/angebotsdetail-leistungsgruppen-uebersicht.md`.


## 13.10.2026 – OP-008: bestätigter Übergang offener Gruppenformulare

Nutzerentscheidung „Automatisch nach erneuter Prüfung übernehmen“ umgesetzt: unsigned Altformulare und authentisch abgelaufene Gruppensignaturen im vorbereiteten Controller nach aktuellen Kontext-/Zugriffsprüfungen an den transaktionalen Schreibdienst übergeben; ursprüngliche Revision bleibt bindend. Keine Lockerung des allgemeinen Signaturprüfers. Fehlerhafte Eingaben in bestehendem Dialog bzw. vorhandener Übersichts-Auswahl erhalten, sitzungsbezogen und ohne automatischen Wiederholungsversuch; nicht mehr verfügbare Ziele ausdrücklich angezeigt und nativ abgewiesen.

65 Controllerfälle, native Alt-/Ablaufformular-Speicherung mit erneutem Laden und Rechte-/Versionsgrenzen, unveränderte Legacy-Ausgaben sowie 30 Desktop-/Mobil-Bildpaare geprüft. Sechs Laufzeitdateien im Projektordner zum Nutzerupload; kein Upload, keine Migration, Route oder Aktivierung. Die fünf bisherigen Paketdateien waren beim erneuten Serverabruf vorhanden und unverändert. Offener Abschluss: vollständiger autorisierter Detailaufrufer, separater remove-block-Bestandspfad samt Struktur-/Protokollierungsnebenwirkungen, zusammenhängende Routenanbindung und Zielsystem-/Fachabnahme. Details: `_manual/angebotsdetail-leistungsgruppen-uebergang.md`.


## 13.10.2026 – OP-008: alte Leistungsgruppen, vollständiger Backend-Entfernungszweig

Bestehenden Zweig für alte Logistiküberschriften mit zugeordneten Kindern intern mandantenbezogen vorbereitet: Kinder lösen, Überschrift deaktivieren, bedingten Kontaktmarker erhalten, automatische Struktur und beide Ereignisse gemeinsam atomar speichern. Sieben exakte native Bestandsvergleiche, Rechte-/Versions-/Sysadmin-Grenzen, vier Fehlerfälle und echte AuditedPDO-Protokollierung mit Rollback bestanden. Sechs lokale Desktop-/Mobilpaare der Bausteinsektion pixelgleich; Darstellung unverändert. Zwei Laufzeitdateien im Projektordner bereitgestellt, kein Upload/keine Route/Aktivierung.

**Offener Abschluss:** allgemeine Bausteinentfernung und Überschriften ohne zugeordnete Kinder, autorisierter HTTP-/Linkaufrufer mit Übergang offener Seiten, vollständige Detailansicht, deklarative Routenumschaltung und produktive Zielsystem-/Fachabnahme. Dieses Paket schließt ausschließlich den zugeordneten Altgruppen-Zweig auf Backendebene. Details: `_manual/angebotsdetail-altgruppen-entfernen.md`.


## 13.10.2026 – OP-008: allgemeine Bausteinentfernung, drei Backendzweige

Normalen Entfernen-Zweig einschließlich Kontaktmarker, automatischer Struktur und Entfernungsprotokoll intern mandantenbezogen ergänzt; Altgruppen mit Kindern an den geprüften Gruppendienst, verwaltete Gruppen unverändert an ihren Löschdialog. Gemeinsame Folgeschritte atomar, neue globale Katalog-/Schemaschreibzugriffe ausgeschlossen. 15 exakte native Bestandsvergleiche, fünf Fehlerfälle, drei Zweitverbindungsfälle, bestehende Altgruppen-/Angebotsregressionen und acht pixelgleiche Desktop-/Mobilpaare bestanden. Drei Laufzeitdateien im Projektordner bereitgestellt; kein Upload/keine Route/Aktivierung.

**Nächster offener Abschluss:** autorisierter HTTP-/Linkaufrufer und Übergang bereits geöffneter Seiten, vollständige Detailansicht, deklarative Routenumschaltung und produktive Zielsystem-/Fachabnahme. Bestehende Entfernen-Links enthalten keine Revision/Signatur; die bestätigte Altformularregel allein klärt diesen Linkübergang noch nicht. Die allgemeine Entfernung ist jetzt auf Backendebene geprüft. Details: `_manual/angebotsdetail-bausteine-entfernen.md`.


## 13.10.2026 – OP-008: signierte Entfernen-Links, Altlinkentscheidung offen

Neuen signierten Linkeinstieg unabhängig vorbereitet und lokal geprüft: aktueller Sitzungs-/Arbeitsmandantenbezug, genaue Instanz und ursprüngliche Revision, bestehende drei Backendzweige, gleicher Gruppen-/Erfolgsrücksprung. Bestehende Tabellen-/Intermodal-Links bei optionaler Bindung unverändert dargestellt; Legacy-Ausgabe bytegleich. 27 Controllerfälle, vier native signierte Schreibrundläufe, Detail-/Entfernen-Regressionen sowie zehn pixelgleiche Desktop-/Mobilpaare bestanden. Sechs Laufzeitdateien bereitgestellt, parallele Kundenbetreuer-Beschriftungen erhalten; keine Route/Aktivierung.

**Konkrete offene Entscheidung:** Alte unsignierte Links besitzen keine Revision. Angefragt: erster Klick aktualisiert die Ansicht, Hinweis und zweiter Klick zum Entfernen (empfohlen), oder direkt aktuellen Stand nach Prüfung entfernen, ohne Änderungen seit Öffnen erkennen zu können. Betroffenen Übergang nicht vorweggenommen; neuer Controller bleibt unregistriert. Danach vollständigen autorisierten Detailaufrufer anbinden, Route zusammenhängend umstellen und Zielsystem-/Fachabnahme. Vorheriges Backendpaket war beim Serverabgleich noch nicht vollständig vorhanden. Details: `_manual/angebotsdetail-entfernen-links.md`.


## 14.10.2026 – OP-008: bestätigter Übergang alter Entfernen-Links

Nutzerfreigabe umgesetzt: vollständig unsignierte Altlinks prüfen aktuellen Arbeitsmandanten, Bearbeitungsrecht, Sperre und Objektzuordnung ausschließlich lesend und aktualisieren die Ansicht mit Hinweis. Erst der erneute signierte Klick kann entfernen; Teil-/Fehlsignaturen erhalten keinen Übergang. 41 Controllerfälle, fünf native erste-/zweite-Klick-Zweige einschließlich Sysadmin-/Kontogrenzen, Konkurrenz und echter AuditedPDO-Schreibfreiheit bestanden. Zehn bisherige Desktop-/Mobilpaare pixelgleich, acht Hinweiszustände und unveränderter gemeinsamer Rücksprung geprüft. Drei Laufzeitdateien zum Nutzerupload; keine Migration/Routenänderung/Aktivierung. Der Vorgängerbackendstand ist auf dem Server vorhanden. Offen bleiben vollständiger autorisierter Detailaufrufer, gemeinsame Routenanbindung und Zielsystem-/Gesamtabnahme. Details: `_manual/angebotsdetail-entfernen-uebergang.md`.


## 14.10.2026 – OP-008: gemeinsamer Aktionskontext der vollständigen Angebotsansicht

Vorbereitete Bindung von Leistungsgruppenformularen und Entfernen-Links aus derselben autorisierten Detailmomentaufnahme nach der bestehenden automatischen Pflege. Acht native Gruppenreferenzen, Rechte-/Sperr-/Sysadmin-/Konkurrenzgrenzen und die ursprüngliche Angebots-Workflowgrenze bestanden; beide Signaturtypen gegen dieselbe Revision geprüft. Zwei neue Laufzeitdateien zum Nutzerupload, keine Route/Aktivierung. Die derzeitige Mandantenroute öffnet weiterhin die verkürzte Ansicht; vor einer Gesamtumstellung sind die vollständige Originalansicht und deren noch alten Aktionswege zu binden. Der breite Testverbund trifft außerdem vor diesen Fällen auf die unabhängige Prüflisten-Referenzabweichung `daily-empty`; fokussierter nativer Lauf bestanden. Abschlusskriterien: fachlich gleiche Gesamtseite/Aktionen, korrigierte Referenz nach Bestandsbeleg, Desktop-/Mobil- und Zielsystemprüfung. Details: `_manual/angebotsdetail-gemeinsamer-aktionskontext.md`.

## 14.10.2026 – OP-008: Download-Protokoll als getrennter Lesepfad

Mandantengebundener, schreibfreier Protokolllesepfad mit `view`, `download_log.view` und getrennt `pdf.open` vorbereitet; fremde Kontaktanreicherung gesperrt. Alter Handler und Route bleiben aktiv. Der Nutzer hat die alleinige Verschiebung von „Zum Angebot“ in den gemeinsamen Seitenkopf genehmigt. Native synthetische Workflowkette und lokaler Desktop-/Mobilvergleich bestanden. Fünf Laufzeitdateien zum Nutzerupload; vollständige Seite/übrige Aktionen, Routenumschaltung und Zielsystem-/Fach-/Designabnahme offen. Details: `_manual/angebotsdetail-download-protokoll.md`.

## 14.10.2026 – OP-008: „Alle als fertig markieren“ vorbereitet

Unverändertes Altformular und Route; neuer mandantengebundener POST-Dienst mit aktuellem `view`-/`edit`-Recht, bisheriger Status-/Versandsperre und atomarem Audit. Synthetische Bestands-/Rechte-/Rollback- und Controllerprüfungen bestanden. Zwei Laufzeitdateien zum Nutzerupload. Offen: Button im vollständigen Detailaufrufer ans aktuelle Recht binden, Route mit der Gesamtansicht umstellen, offene Formulare/Konkurrenz und Zielsystem samt Fach-/Auditwirkung abnehmen. Details: `_manual/angebotsdetail-bausteine-fertig.md`.

## 14.10.2026 – OP-008: operative Auftragsnummern vorbereitet

Mehrfachliste und vor Migration 337 geöffnete Einzelfeldformulare in einen noch ungerouteten Mandanten-Schreibdienst übernommen. Aktueller Arbeitsmandant, `view`/`operational_data.edit`, Objekt, Konto und Sysadminregel werden innerhalb der Schreibtransaktion geprüft; angenommene und inhaltlich gesperrte Angebote behalten die bisherige operative Pflege. Kompaktes Änderungsereignis und Nummernänderung committen gemeinsam. Synthetische native Vergleiche zum ausgelieferten Einzelfeld-/Listendienst, Rechte-/Rollbackfälle und Controllerprüfung bestanden. Zwei Laufzeitdateien zum Nutzerupload; keine Route, Formular-/Designänderung, Migration oder Aktivierung. Offen: dieselbe Berechtigung im vollständigen Detailaufrufer, gemeinsame Routenumschaltung, offene/konkurrierende Browserformulare und Zielsystem-/Gesamtabnahme. Details: `_manual/angebotsdetail-operative-auftragsnummern.md`.

## 14.10.2026 – OP-008: Kooperationsvereinbarung löschen, Backend vorbereitet

Den vorhandenen Direkt-Löschzweig intern an das aktuell autorisierte Angebotsobjekt und Mandantenrecht `cooperation.delete` gebunden: positive ID vor Nummer, genau eine Vereinbarung, ursprüngliches Angebot unverändert und Audit gemeinsam atomar. Kein zusätzlicher Annahmestatus oder Formularschritt. Native synthetische Bestands-/Mandanten-/Rechte-/Sysadmin-/Rollbackprüfungen und der alte Kooperationstest bestanden. Eine neue Laufzeitdatei zum Nutzerupload; kein HTTP-Aufrufer, keine Route/Ansicht/PDF-Änderung oder Aktivierung. Offen: Schema-/Standardwert-Pflege bei Bereitstellung abgleichen, beide Formular-/Fehlerwege, Kooperationsübersicht/PDF und vollständige Angebotsansicht mandantengebunden anbinden und danach Zielsystem-/Gesamtabnahme. Details: `_manual/angebotsdetail-kooperation-loeschen.md`.

## 14.10.2026 – OP-008: Kooperationsübersicht, Lesedienst vorbereitet

Unveränderte Suche, Sortierung, 25er-Seiten und Datenfelder aus einem mandantengefilterten schreibgeschützten Snapshot vorbereitet; `view`/`cooperation.open`, Objektgrenzen und `cooperation.delete` je Zeile geprüft. Native synthetische Bestands-/Rechte-/Sysadmin- und Seitentests sowie alte Kooperation und Gesamtworkflow bestanden. Eine neue Laufzeitdatei zum Nutzerupload, keine Route, Oberfläche oder PDF-Änderung/Aktivierung. Offen: alter `ensure()`-Effekt als Bereitstellungsschritt, Controller/Links/Aktionen, vollständiger Kooperations-PDF-Pfad, Angebotsgesamtansicht und Zielabnahme. Details: `_manual/angebotsdetail-kooperationsuebersicht.md`.

## 14.10.2026 – OP-008: vollständige Bestandsansicht vorbereitet

Die bisherige `offers/show`-Ansicht rendert lokal mit einem vollständigen mandantengeprüften Datenvertrag und denselben Anzeigeabschnitten. Ein ungerouteter Controller ist vorbereitet; aktuelle Aktionsrechte steuern die sichtbaren Elemente. Die bestätigte Kundenlink-Regel öffnet aktive Legacy-Links lesend und führt sonst zur bestehenden Verwaltung. Papierkorbdetail benötigt zusätzlich `trash.view`; Kommentare und interne Notiz teilen `comments.view`. Native synthetische Rechte-/Bestands-/HTML-Prüfung und Desktop-/iPhone-SE-Sichtprüfung bestanden. 20 abgegrenzte Dateien wurden nach erneutem lesenden Serverabgleich in den Projektordner übernommen, kein Upload oder produktive Aktivierung. Details: `_manual/angebotsdetail-vollansicht.md`.

**Nächster offener Abschluss:** die noch alten Aktionsendpunkte einschließlich Umsatzplanung, Kooperation, Baustein- und Versandnebenwege an dieselbe Mandanten- und Objektprüfung binden; offene Browserformulare und konkurrierende Änderungen erhalten; anschließend die gemeinsame Route umschalten und vollständigen Vorher-/Nachher-Fach-, Desktop-/Mobil- und Zielsystemtest durchführen. Bis zu dieser nachgewiesenen Parität bleibt die vorbereitete Vollansicht ungeroutet und der bisherige Weg aktiv.

## 15.10.2026 – OP-008: Umsatzplanung, Schreibweg vorbereitet

Der bestehende Umsatzplanungsweg ist mit unveränderten Feldern, Validierung und Statusunabhängigkeit intern an Arbeitsmandant, Angebotsobjekt, aktuelle globale Zusatzrechte und Mandanten-`view`/`edit` gebunden. Bearbeitungswerte und Audit-/Änderungsereignis werden gemeinsam atomar gespeichert. Native synthetische Bestands-/Rechte-/Rollbackfälle, Controller- und Legacy-Regressionen bestanden; sieben Ausgangsdateien entsprachen vor Bearbeitung dem Serverstand. Drei Laufzeitdateien für Nutzerupload, keine Route/Migration/Aktivierung. Lokale Browser-Sichtprüfung war in diesem Lauf nicht verfügbar. Offen bleiben Kooperation und weitere Aktionsendpunkte, der Übergang offener Formulare, die gemeinsame Routenumschaltung sowie visuelle und fachliche Zielsystemabnahme. Details: `_manual/angebotsdetail-umsatzplanung.md`.
## 15.10.2026 – OP-008: Kooperationsübersicht und Löschaufruf, HTTP vorbereitet

Die bisherige Kooperationsübersicht und ihr Lösch-POST haben einen ungerouteten Mandantencontroller. Suche, Zeilen, Bestätigung und Erfolgswege bleiben erhalten; aktuelle Objekt-/Mandantenrechte begrenzen Anzeige und Löschen. Der Nutzer hat die alleinige Verschiebung des Rücksprungs „Angebote“ in den gemeinsamen Seitenkopf ausdrücklich genehmigt. Lokale Controller-/View-/Legacy- und native synthetische Datenbankprüfungen bestanden; fünf Ausgangsdateien entsprachen dem lesend abgerufenen Serverstand. Zwei Laufzeitdateien im Projektordner für Nutzerupload, keine Route/Migration/Aktivierung. Offen: Kooperationsanlage und PDF, weitere Aktionswege, offener Formularübergang, gemeinsame Routenumschaltung, 375-px- und Zielsystemabnahme. Details: `_manual/angebotsdetail-kooperation-http.md`.
## 15.10.2026 – OP-008: Kooperationsanlage, Backend vorbereitet

Die Nutzerentscheidung „Auch Wenzel mit neuem Mandanten-Nummernkreis“ ist für neue Vereinbarungen umgesetzt; konkret `WKV{yy}-{number:5}` ab `1`, historische Nummern bleiben unverändert. Ein noch ungerouteter Schreibdienst bindet angenommenes Angebot, aktuelles Mandanten-/Objektrecht, Kontaktwahl und ausdrückliche Formulareinleitung in eine serielle Transaktion mit eigener Nummernreservierung und Audit. Native synthetische Gesamtworkflow-, Zweitmandanten-, Sysadmin-, Duplikat- und Rollbackprüfungen bestanden; zehn Ausgangsdateien entsprachen dem lesend abgerufenen Serverstand. Eine neue Laufzeitdatei für Nutzerupload; keine Route, Migration, Formular- oder PDF-Änderung/Aktivierung. Für die spätere Formularanbindung sind eigene pflegbare KV-Einleitungen je Mandant mit Editor.js/Variablenauswahl und die gezielte Rücksprung-Verschiebung auf drei Ansichten bestätigt. Offen: tenantgebundene Einleitung samt GET-/POST-Adapter, Wenzel-Zählerkonfiguration ohne Änderung des aktiven Legacy-Zählers, Kooperations-PDF mit vollständigem Daten-/Rendervergleich, gemeinsame Routenumschaltung und Zielabnahme. Details: `_manual/angebotsdetail-kooperation-anlage.md`.

## 15.10.2026 – OP-008: Wenzel-KV-Nummernkreis, Vorbereitung lokal geprüft

Ein eigener, noch nicht produktiv ausgeführter Vorschau-/Schreibschritt setzt ausschließlich den ungenutzten Wenzel-Mandantenbereich auf `WKV{yy}-{number:5}` ab 1; der aktive globale `KV`-Zähler bleibt unangetastet. Aktiver Sysadmin, Versionshash, Arbeitsbereichsfreigabe, Reservierungen, vorhandene `WKV`-Nummern, fremde Präfixe und Audit werden geprüft. Native synthetische Fehler-/Rollback- und KV-Gesamtworkflowprüfungen bestanden. Zwei Laufzeitdateien liegen für den Nutzerupload im Projektordner; kein Serverlauf und keine Route/Aktivierung. Offen: Servervorschau/Sicherung/gezielte Datenübernahme, pflegbare mandanteneigene Einleitung mit GET-/POST-Anbindung, KV-PDF-Parität und Gesamt-/Zielabnahme. Details: `_manual/angebotsdetail-kooperation-nummernkreis.md`.

## 15.10.2026 – OP-008: mandanteneigene KV-Einleitung vorbereitet

Eigene gespeicherte und auditierte Einleitung je Mandant mit `offers.blocks` plus Verwaltungsrecht für den gewählten Mandanten, Sysadmin-Vollzugriff, neutralem Standard für neue Mandanten und einmaliger versionsgebundener Wenzel-Übernahme vorbereitet. Der bestätigte Mandantenreiter steht am bisherigen Bausteinfeld; Editor.js und Variablenauswahl bleiben. Getrenntes Formular vermeidet Mitspeichern anderer Bausteinwerte. Additive Migration 449, Dienst, Vorschau-/Seed-Werkzeug und lokal gated Controller/View liegen im Projektordner; keine produktive Migration, kein Seed und keine Aktivierung. Isolierte Datenbank-/View- und Desktop-/390-px-Vergleiche bestanden, volle echte Seite im Zielsystem ungeprüft. Offen: Umgang mit vor Umschaltung geöffneten Legacy-Bausteinformularen, KV-Anlage-GET/POST mit gespeichertem Mandantentext, PDF-Parität, Routenumschaltung und Zielabnahme. Details: `_manual/angebotsdetail-kooperation-einleitung.md`.

## 15.10.2026 – OP-008: KV-Anlageformular mit Mandanteneinleitung vorbereitet

Neuer, ungerouteter KV-Anlagecontroller und Lesedienst binden dieselben Fachfelder und Zustände an aktuelles Angebot, Arbeitsmandant und gespeicherten Mandantentext. Die Nutzerentscheidung zur Beschriftung ist umgesetzt: Wenzel bleibt „Wenzel / Unterschrift“, andere Mandanten zeigen ihren Namen. Neue Formulare signieren Mandant/Angebot/Arbeitsbereich und Ausgangsversion; alte unsignierte Formulare werden nach aktuellem CSRF-/Rechte-/Status-/Versionsabgleich übernommen. Drei vollständige neue Views verwenden für die bereits genehmigten Rücksprünge `page_back_action()`; die Live-Views bleiben unverändert. Synthetische MariaDB-/Controller-/View-Tests und Desktop-/390-/320-px-Gerätevergleich bestanden. Sechs Laufzeitdateien liegen für den Nutzerupload im Projektordner, keine Route/PDF-Änderung oder Aktivierung. Offen: Entwurfswiederaufnahme nach Arbeitsmandantenwechsel, KV-PDF-Mandantengrenze und Daten-/Layoutparität, gesonderte PDF-Fehlerseite, gemeinsamer Routenwechsel und Zielsystemabnahme. Details: `_manual/angebotsdetail-kooperation-formular.md`.

Nach dem KV-Abschnitt scheitert der Gesamtworkflow im gemeinsamen Projektstand an einem parallel geänderten PDF-Einstellungstest (`Wenzel settings disclosed to other tenant`); derselbe Fehler wurde im Grundworkflow ohne KV-Test reproduziert. Der isolierte Gesamtworkflow und die finalen KV-Controller-/View-Tests bestanden. Dieser externe Regressionsfehler ist vor einer Gesamtfreigabe gesondert zu beheben, ohne das KV-Paket dafür auszuweiten.

## 15.10.2026 – OP-008: KV-PDF und Fehlerseite vorbereitet

Ein ungerouteter Controller und ein lesender PDF-Datenstand prüfen aktuelle Angebots-/Kooperationsrechte, Mandanten- und Kundenbezug, eingebettete Lagepläne sowie Änderungen vor Ausgabe erneut. Wenzel behält den alten Renderer; bei anderen Mandanten stammt der Name auf der KV-Unterschriftsseite aus deren rechtlichem Firmeneintrag. Die ausdrücklich genehmigte Fehleransicht nutzt nur eine kontextabhängige Rücksprungaktion im gemeinsamen Seitenkopf. Synthetische dreiseitige PDFs beider Wege und alle Seitenbilder, Ausgabevertrag, Fehleransicht auf Desktop/Mobil sowie der vollständige synthetische Gesamtworkflow im zusammengeführten Projektstand wurden geprüft. Der zuvor genannte PDF-Einstellungsfehler war eine veraltete exakte Test-Erwartung; der Test schützt jetzt die tatsächliche Mandantengrenze einschließlich Wenzel-Fußzeile. Die Laufzeitdateien sind für den Nutzerupload abgegrenzt; keine neue Route, Migration oder produktive Aktivierung. Details: `_manual/angebotsdetail-kooperation-pdf.md`.

Offen vor Umschaltung: vollständiger KV-PDF-Capture mit echtem Angebots-/Mandantenschema und HTTP, Abgleich der produktiven PDF-Ausgabe/Fehleransicht und Assets nach normalem Neuladen, Mandantendaten/Einleitung/Nummernkreis sowie offene Formular- und konkurrierende Bearbeitungsfälle. Der Wechsel erfolgt erst zusammen mit den übrigen Angebotsendpunkten und einem dokumentierten Rückweg.

## 15.10.2026 – OP-008: Kooperations- und weitere Detail-Aktionsrouten lokal gebunden

Fünf Kooperations- und sechs weitere Detail-Aktionsdeklarationen zeigen im Projektordner nun auf die vorbereiteten Mandantencontroller. Der ausgeschaltete Mandantenmodus erhält die jeweiligen Bestandsaufrufe. Für Download-Protokoll und Umsatzplanung wurden Desktop-/Mobil-Browsertests nachgeholt; der mobile Tabellenumbruch im Protokoll besteht auch im Bestandsbild. Native synthetische MariaDB-, Controller- und Routenprüfungen bestanden. 80 Angebotsrouten bleiben ohne `tenantReady` (darunter 16 Preisanfragerouten). Die vollständige Ansicht, weitere Aktionen, offene Formulare, echter HTTP-/Sitzungs-/Headerweg und Zielsystemabnahme stehen weiter aus. Kein Upload oder Produktivwechsel. Details: `_manual/angebotsdetail-kooperation-routen.md`, `_manual/angebotsdetail-aktionsrouten.md`, `_manual/angebotsumschaltung-2026-10-16.md`.

## 15.10.2026 – OP-008: Dokumentenrücksprung lokal vorbereitet

Der Nutzer hat nur die Verschiebung von „Zum Angebot“ in den gemeinsamen Seitenkopf genehmigt. Die ursprüngliche Dokumentenview ist nach lesendem Serververgleich isoliert geändert, auf Desktop/Mobil gegen den Bestand verglichen und im Projektordner für einen späteren Nutzerupload bereitgestellt. Die Dokumentenroute und ihre Mail-/Upload-/Download-/Lösch-/Adresskarten-Unterwege bleiben unverändert und im Mandantenmodus gesperrt. Vor der Anbindung müssen alle sichtbaren Aktionen samt globalen Kunden-/Lead-Dokumentpfaden denselben Angebots-/Mandanten-/Rechteumfang erhalten; keine Funktionsreduktion. 80 Angebotsrouten ohne `tenantReady` bleiben. Keine produktive Abnahme. Details: `_manual/angebotsdetail-dokumente-ruecksprung.md`.

## 15.10.2026 – OP-008: Originalmail-Download mandantengebunden

Der direkte Originalmail-Download prüft in einer schreibgeschützten Momentaufnahme Angebot, Arbeitsmandant, `view` und `documents.download`, Dateipfad, Symlink und vorhandene Prüfsumme. Bei ausgeschaltetem Modus bleibt der ausgelieferte Handler aktiv. Synthetische native Datenbank-/Controller-/Routenprüfungen bestanden; eine zusätzliche `GET`-Deklaration ist im Projektordner `tenantReady`. Damit bleiben 79 nicht mandantenfreigegebene Angebotsrouten. Die Dokumentenübersicht und ihre übrigen Aktionen sind weiter gesperrt; kein Upload oder Zielsystemtest. `_manual/angebotsdetail-originalmail-download.md`.
