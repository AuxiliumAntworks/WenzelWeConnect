# Angebotsdetail: offene Leistungsgruppenformulare

Stand 13.10.2026. Lokal isoliert geprüft und als abgegrenztes Paket im Projektordner für den Nutzerupload bereitgestellt. Kein Upload, keine Routenumschaltung, keine Aktivierung oder produktive Abnahme durch dieses Paket.

## Bestätigte Übergangsregel

Nutzerentscheidung: „Automatisch nach erneuter Prüfung übernehmen“. Der vorbereitete Mandantencontroller akzeptiert ein altes Formular ohne beide Signaturfelder sowie eine authentisch signierte, lediglich abgelaufene Eingabe nach erneuter Prüfung von Anmeldung/CSRF, aktuellem Arbeitsmandanten, Angebotszuordnung, Bearbeitungsrecht, vorhandenen Sperren und eingereichter Version. Der Schreibdienst prüft Zugriff und Version in seiner Transaktion erneut. Die alte Version wird niemals durch den aktuellen Stand ersetzt, um einen automatischen Schreibversuch erfolgreich zu machen.

Nur der spezielle Gruppeneinstieg `verifyForSubmission()` erlaubt diesen Übergang. Der gemeinsame Signaturprüfer und `verify()` behalten ihre Ablaufprüfung. Unvollständige, manipulierte, fremde oder nicht zur Sitzung gehörende Signaturen werden abgewiesen. Ein fehlender/gewechselter Arbeitsbereich bleibt ein Fehler; es erfolgt keine automatische Mandantenwahl oder Rechtevergabe. Abgelaufene signierte Formulare behalten Benutzer, Mandant, Arbeitsbereich, Angebot und Revision als Bindung. Ein unsigniertes Formular erhält seinen Mandanten ausschließlich aus dem erneut geprüften aktuellen Arbeitsbereich; das Angebot muss tatsächlich dazu gehören.

## Eingaben bei Konflikten

Eigene Bezeichnung, Leistungsart, Übernahmegruppe, Zuordnungs- und Reihenfolgeziel bleiben in den vorhandenen Dialogfeldern erhalten. Die bestehende Rücksprungaktion führt über den gemeinsamen Kopf zurück zur Angebotsübersicht und trägt einen Verweis auf die fehlgeschlagene Eingabe. Dort werden Vorlagen-, Baustein- und Zielgruppenauswahl in den vorhandenen Feldern wiederhergestellt; die passenden Dialoglinks können die gespeicherten Dialogeingaben wieder aufnehmen. Entfernte oder nicht mehr zulässige Ziele bleiben ausdrücklich als nicht verfügbar erkennbar und erhalten keine neue Berechtigung. Reine Einmalaktionen werden nicht automatisch erneut ausgelöst.

Die Wiederherstellungsdaten liegen ausschließlich in der bestehenden Sitzung, getrennt nach tatsächlichem Benutzer, Mandant, Angebot und Arbeitsbereich. Nur fachliche Formularfelder werden gespeichert, keine CSRF-Werte, Signaturschlüssel oder Signaturen. Wiederholte identische Fehler verwenden denselben Eintrag; unterschiedliche offene Eingaben bleiben getrennt. Erfolgreiches erneutes Speichern entfernt den zugehörigen Eintrag. Es gibt keine dauerhafte Entwurfsablage: Abmeldung, Ablauf oder Verlust der Sitzung beenden diese Wiederherstellung. Nach Rechteentzug wird kein neues bearbeitbares Formular ausgegeben; die Eingabe wird erst bei wieder zulässigem Zugriff im selben Arbeitsbereich angezeigt. Bereits vor der Kontextprüfung abgewiesene, manipulierte oder fremde Formulare werden nicht als Wiederherstellung angelegt. Der frühere unsignierte Legacy-Controller bleibt unverändert; die Übergangsregel gilt beim späteren Wechsel zum vorbereiteten Mandantencontroller.

## Uploadumfang und Reihenfolge

Nur die sechs Laufzeitdateien in `angebotsdetail-leistungsgruppen-uebergang-upload.json` zusammenhängend hochladen, in dieser Reihenfolge:

1. `app/Tenancy/TenantOfferServiceGroupDraft.php`
2. `app/Tenancy/TenantOfferServiceGroupFormContext.php`
3. `app/Views/OfferServiceGroupForms.php`
4. `app/Http/Controller/TenantOfferServiceGroupController.php`
5. `app/Views/offers/service-groups/action.php`
6. `app/Views/offers/show.php`

Die drei Hilfsklassen müssen vor den aufrufenden Dateien verfügbar sein. Die Vorgängerpakete für Gruppen-Schreibdienst, Dialoge und Übersicht bleiben Voraussetzung. Ihre fünf hier geänderten Bestandsdateien wurden unmittelbar vor der Bereitstellung erneut lesend vom Server abgerufen und stimmten mit dem Projekt-Ausgangsstand überein; die zuvor fehlenden vorbereiteten Klassen waren nun vorhanden. Dies belegt Dateiverfügbarkeit, keine Aktivierung oder funktionale Produktivabnahme.

Keine Migration, keine neue Einstellung, keine geänderten Cronjobs oder externen Abhängigkeiten. Vorhandene CSS-/JavaScript-Asset-Hashes bleiben erhalten; die Wiederherstellung des Baustein-Pickers wird mit der dynamischen Ansicht ausgeliefert. Tests und Prüfnachweise sind Entwicklungsunterlagen und müssen nicht auf den Webserver. Das kumulierte Backendmanifest bleibt ausdrücklich keine Freigabe für einen vollständigen Projektupload. Die separate zweistufige Katalogvorbereitung behält ihre eigene Anleitung.

Vor Upload die sechs bisherigen Dateien sichern; für die neue Datei deren vorheriges Nichtvorhandensein festhalten. Rückweg vor Aktivierung: genau diese Dateiversionen wiederherstellen, keine Datenbank zurückspielen. Nach einer späteren Aktivierung ist ein gesondert geprüfter, mit offenen Formularen und inzwischen gespeicherten Daten verträglicher Rückweg erforderlich; kein Rückfall durch Umgehen der Mandantentrennung.

## Prüfungen und Darstellung

65 isolierte Controllerfälle einschließlich GET-Wiederherstellung und Bereinigung nach erfolgreichem Speichern; spezieller Signatur-/Übergangs- und Sitzungsgrenzentest; native MariaDB-Speicherung und erneutes Laden für unsignierte und abgelaufene Formulare. Veraltete Versionen, fremde Mandanten, Rechteentzug, gesperrtes Konto und Rollenentzug scheitern; aktiver globaler Sysadmin ohne Mitgliedschaft/Einzelgrant besteht. Die bestehende Angebots-/Gruppenkette einschließlich atomarer Ereignisse und Zwei-Verbindungs-Prüfungen besteht. Erhaltene, inzwischen entfernte Übernahme-/Zuordnungs-/Sortierziele werden im echten Schreibdienst abgewiesen.

Zehn Legacy-Dialogzustände unverändert, vier Legacy-Übersichtszustände bytegleich und 35 gerenderte Formularbezüge geprüft. Browser: 20 unveränderte sowie zehn Wiederherstellungszustände bei 1440 und 390 px; echte Feldwerte, abhängige Auswahl, entfernte/verschobene Ziele, Rücksprung im gemeinsamen Kopf und Überlauf geprüft. Bestehende `wc-section`-/UIkit-Anordnung und `page_back_action()` bleiben erhalten; kein Layoutumbau. 30 Bildpaare zeigen dieselbe Darstellung: 23 pixelgleich, die übrigen mit höchstens einem RGB-Stufenwert an maximal 67 Pixeln (Rasterungsabweichung). Ganze betroffene Flächen auf Desktop/Mobil aufgenommen, repräsentative Bilder zusätzlich visuell gelesen. 13 PHP-/JavaScript-Dateien bestehen Syntaxprüfung. Nachweise: `../_docs/pruefnachweise/angebotsgruppen-uebergang/` und zugehörige JSON-Auswertung.

## Sicherheits- und NIS2-Bezug

Technisch berücksichtigt: aktuelle Zugriffskontrolle/Mandantentrennung, HMAC-Integrität, CSRF, bestehende Anmelde-/Geräteregeln, atomare Schreib-/Ereignistransaktion, Schutz vor veralteten Wiederholungen, Sitzungsisolation und Ausschluss von Secrets aus Wiederherstellungsdaten. Keine neue externe Bibliothek oder Runtime-URL. Fehlerfälle und Datenrückweg sind oben dokumentiert; laufende Sitzungen werden weder gesperrt noch zwangsweise abgemeldet.

Offizielle Grundlage: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Artikel 20, 21, 23. Der erneute EUR-Lex-Abruf wurde durch die vorgeschaltete Browserprüfung begrenzt. [NISG 2026 im RIS, Fassung 13.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) einschließlich Anwendungsbereich §§ 24–28 und Inkrafttretens-/Übergangsbestimmungen § 51 lesend geprüft. Die konkrete rechtliche Betroffenheit des Betreibers und organisatorische Pflichten bleiben nach `07-sicherheit-und-notfall.md` betreiberbezogen zu klären; dieses technische Paket trifft hierzu keine neue Entscheidung und bestätigt keine NIS2-Konformität. Betriebsverantwortliche sichern vor Bereitstellung die Dateien, prüfen Sitzungsbetrieb/Fehlerprotokolle und behandeln tatsächliche Vorfälle nach dem vorhandenen Notfall-/Meldeprozess.

## Noch offen vor Aktivierung

Vollständigen autorisierten Mandantenaufrufer samt gesamter Angebotsansicht anbinden, deklarative Route zusammenhängend umstellen und den separaten Bestandsweg `/system/offers/remove-block` einschließlich automatischer Strukturpflege und Bestandsprotokollierung schließen. Die bisherige Entfernung alter Logistikgruppen darf nicht allein durch die vorhandene `remove_legacy`-Mutation ersetzt werden: der äußere Bestandsweg hat zusätzliche Nebenwirkungen. Danach echte Zielsystem-/Fachabnahme einschließlich offener Sitzungen/Formulare, normalem Neuladen, Gesamtansicht und Angebotsabläufen. Diese Aufgaben bleiben in OP-008 geführt; das vorliegende Paket erlaubt keine Aktivierung.
