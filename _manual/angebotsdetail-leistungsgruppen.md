# Angebotsdetail: Leistungsgruppen im Mandantenkontext

**Fortschreibung 13.10.2026:** Der mandantenbezogene Schreibdienst ist jetzt separat lokal geprüft und bereitgestellt. Der bestehende Controller bleibt bis zur vollständigen HTTP-/Formularanbindung im Legacy-Weg. Siehe [Leistungsgruppen speichern](angebotsdetail-leistungsgruppen-schreiben.md). Die folgenden Aussagen dokumentieren den vorherigen Lesepaketstand.

Stand 13.10.2026. Dieses abgegrenzte Backendpaket ergänzt die vorbereitete Detaildatenaufbereitung. Keine Route, Ansicht, Mutation oder Betriebsfreigabe wird umgeschaltet. Nutzerupload und produktive Abnahme bleiben getrennt.

## Verhalten und Bestandsbezug

Die aktuelle vollständige Angebotsansicht erwartet `serviceGroupUi`: globale Bausteinvorgaben, aktive Leistungsgruppen, wiederherstellbare entfernte Gruppen, eine Versionskennung aller Angebotsinstanzen und den Bearbeitungszustand. Diese Daten fehlten bisher in `TenantOfferShowOverview`.

`TenantOfferShowServiceGroups` prüft den aktuellen Akteur, Mandanten-/Angebotsbezug und das Objektleserecht innerhalb der laufenden Lesetransaktion. Anschließend verwendet es die unveränderte Bestandsprojektion `OfferServiceGroupViewData`. Der gemeinsame Detailkoordinator liefert die Daten in derselben schreibgeschützten Momentaufnahme wie Kopf, Bausteine, Kommentare und Sperrstatus.

Aktive Gruppen behalten Reihenfolge, IDs, gespeicherte Inhalte und Titel. Entfernte Gruppen erscheinen nur nach dem bisherigen Wiederherstellungskriterium; deaktivierte Kinder bleiben Bestandteil der Versionskennung. Es werden keine Gruppen neu abgeleitet, historische Instanzen umgeordnet oder Inhalte aus aktuellen Vorlagen rekonstruiert. Bausteindefinitionen sind gemäß Nutzerentscheidung vom 07.10.2026 globale Katalogdaten. Instanzen und Wiederherstellungsdaten bleiben dagegen auf das autorisierte Angebot beschränkt.

`canEdit` berücksichtigt das bestehende Angebotsbearbeitungsrecht und die unveränderte Angebotssperre. Ein aktiver globaler Sysadmin benötigt keine Mandantenmitgliedschaft oder Einzelrechte; Kontosperre und Rollenentzug bleiben wirksam. Diese serverinterne Anzeigeprojektion autorisiert keinen späteren Schreibaufruf. Die vorhandenen Leistungsgruppenmutationen sind weiterhin durch `LegacyOfferAccess` auf den alten Angebotsweg beschränkt. Ihre mandantenbezogene Anbindung ist ein ausdrückliches Abschlusskriterium vor Aktivierung der vollständigen Ansicht; keine bestehenden Formulare auf einen ungeprüften Schreibweg zeigen lassen.

Die vorhandene technische Freigabe `OFFER_SERVICE_GROUPS` und die Schema-Bereitschaft werden unverändert beachtet. Ohne sie bleibt die Gruppenprojektion leer. Der Leser installiert kein Schema, verändert keine Kataloge, führt keine Wiederherstellung aus und erzeugt keine Protokoll- oder Versandereignisse. Ungültige Katalogdaten führen zum Fehler, nicht zu einer scheinbar gültigen Teilprojektion oder erfundenen Versionskennung.

## Prüfung und Grenzen

Die aktuellen Serverfassungen von Controller, voller Ansicht, Detailkoordinator und vier Leistungsgruppendiensten wurden vor Umsetzung ausschließlich lesend abgeglichen. Die eingefrorene Referenz der Gruppenprojektion entspricht dem gelesenen Servercode bis auf den Klassennamen.

Der native Test `tests/tenant_offer_show_service_groups_mariadb_test.php` verwendet ausschließlich synthetische Daten in einer lokalen MariaDB mit Socket, ohne Netzwerkzugriff oder Ereignisjobs. Die bestehende gemeinsame Detailkette wird mitgeprüft. Zusätzliche Fälle vergleichen aktive/entfernte Gruppen, historische Kinder, Sortierung, Versionskennung und globale Katalogvorgaben mit dem Bestand. Weitere Grenzen: fremder Mandant/fremdes oder verborgenes Angebot, fehlende Transaktion, deaktivierter Mandantenbetrieb, reine Leserechte, Sperre, Sysadmin, Kontosperre und Rollenentzug. Zwei echte Verbindungen prüfen, dass konkurrierende Gruppen-/Tokenänderung und Rechteentzug keine gemischte Momentaufnahme erzeugen. Schreibversuche/globaler PDO-Zugriff werden gesondert abgefangen; gespeicherte Tabellenstände bleiben unverändert.

Konkrete Ergebnisse und Dateihashes: `angebotsdetail-leistungsgruppen-upload.json` sowie `_docs/mandantenfaehigkeit/angebotsdetail-leistungsgruppen-2026-10-13.json`. Lokale Protokolle: `/private/tmp/weconnect-offer-groups-detail-20261013/evidence/`.

Keine View, kein Asset und kein PDF geändert; vorhandener gemeinsamer Kopf und `page_back_action()` bleiben unberührt. Keine neue visuelle Desktop-/Mobil- oder produktive Abnahme behauptet. Vollständige Seiten-/Aktionsanbindung, Leistungsgruppen-Schreibwege, tatsächliche Produktionslast und offene Formulare bleiben offen. Die serverinterne Projektion ist keine öffentliche API.

## Übergabe und Rückweg

Nach den lokalen Prüfungen liegen die zwei Laufzeitdateien an ihren relativen Projektpfaden bereit. Der Nutzer lädt sie nach Sicherung der vorhandenen Datei in dieser Reihenfolge hoch:

1. `app/Tenancy/TenantOfferShowServiceGroups.php`
2. `app/Tenancy/TenantOfferShowOverview.php`

Keine Migration oder Einstellungsänderung für dieses Delta. Die bestehende Migration 398 wird ausschließlich in der synthetischen Testdatenbank verwendet; sie wird hier weder ausgeliefert noch produktiv ausgeführt. Vorhandene Leistungsgruppenfreigabe nicht verändern. Kein vollständiger Projekt-/Gesamtpaketupload; offene Herkunftsnachweise des kumulativen Pakets bleiben bestehen.

Rückweg vor späterer Aktivierung: gesicherten Detailkoordinator wiederherstellen, danach kann der neue, nicht mehr referenzierte Leser entfernt werden. Kein Datenbank-Restore erforderlich oder vorgesehen. Parallel entstandene Angebotsdaten bleiben erhalten. Das separate Paket zur einmaligen Kontaktkatalogpflege behält seine eigene zweistufige Bereitstellung und den erforderlichen CLI-Abschluss; dieses Delta ersetzt diese Schritte nicht.

## NIS2 im betroffenen Umfang

Berücksichtigt sind Mandantentrennung, aktuelle Zugriffsprüfung, konsistente Datenansicht, sichere Wartung und Erhalt historischer Daten. Der Leser hat keine Schreib-/Versandwirkung; keine neue Abhängigkeit, Runtime-URL, Secret-, MFA- oder Protokollkonfiguration. Wirksamkeit über echte Datenbankrechte, synthetische Grenzfälle und parallele Verbindungen geprüft. Verantwortlichkeiten, Vorfallbewertung und Wiederherstellung bleiben in `07-sicherheit-und-notfall.md` geregelt.

Offizielle österreichische Grundlage am 13.10.2026 lesend geprüft: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), dort ausgegebene Fassung 12.10.2026; insbesondere Einordnung nach §§ 24–28 und gestaffelte Inkrafttretens-/Übergangsregeln nach § 51. Der Abruf einer ausdrücklich auf 13.10.2026 datierten Fassung war nicht verfügbar. Der erneute [NIS2-Abruf bei EUR-Lex](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) war technisch blockiert; der zuvor dokumentierte Quellenstand bleibt Referenz. Keine neue rechtliche Einordnungsentscheidung, Betreiberbetroffenheits- oder Konformitätsbehauptung. Diese Nachweisgrenze ändert die beauftragte technische Zugriffstrennung nicht.
