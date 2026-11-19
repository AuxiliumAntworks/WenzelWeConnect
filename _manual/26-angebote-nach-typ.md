# Angebote nach Typ und Erfolgsbilanz

## Zonenmodell-Import in der Einstellungsnavigation

Der separate Eintrag **Zonenmodell-Import** entfällt in der Einstellungsübersicht sowie im Desktop- und Mobilmenü. Fehlende Zonen werden weiterhin beim Erstellen des Angebots angelegt. Der gemeinsame `SettingsNavigationCatalog` steuert die Entfernung auch bei mandantenspezifischen Menüeinstellungen; die bestehende Importseite und ihre Berechtigungen bleiben erhalten.

Bereitstellung: `app/Admin/SettingsNavigationCatalog.php` aktualisieren und geöffnete Seiten neu laden. Keine Migration oder Konfigurationsänderung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Kunden-Livesuche beim Erstellen einer Preisanfrage

Unter `/system/offers/price-requests/create` bleibt der eingegebene Suchtext erhalten, auch wenn eine bestehende Kundenauswahl überschrieben wird. Eine Änderung der Suche löst die bisherige Kunden- und Ansprechpartner-Auswahl; Ansprechpartner sind nach der erneuten Kundenauswahl wieder verfügbar. Die Entfernen-Schaltfläche leert das Suchfeld weiterhin vollständig.

Bereitstellung der Korrektur: `app/Views/offers/price-request-create.php` aktualisieren und offene Erstellformulare neu laden. Keine Migration oder Konfigurationsänderung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Preisanfragen im SPOT-Baustein anfragen und laden

**Preisanfrage anfragen** speichert die aktuellen Bausteineingaben und öffnet das vorhandene Anfrageformular mit Kunde, Ansprechpartner, Transportrelationen, Positionen, Terminen, Laufzeit und Hinweistext. Vorhandene Angebotspreise werden nicht als Preisantwort übernommen. Bei gemischten Teilladung-/Komplettladung-Bausteinen die gewünschte Transportart im Anfrageformular wählen; pro Anfrage wird wie bisher eine Transportart versendet. Disponenten und gewünschte Preisart auswählen und erst anschließend senden. Die Anfrage bleibt mit Angebot und Baustein verknüpft; nach dem Senden wird der Baustein wieder geöffnet. **Zurück zum Baustein** bricht die Vorbereitung ohne Versand ab.

Berechtigung weiterhin `offers.edit`; der bestehende Mandantenmodus bleibt für diesen Ablauf gesperrt. Keine Migration oder Konfigurationsänderung erforderlich.

**Preisanfrage laden** in der oberen Aktionsfläche zeigt zunächst nur Anfragen zum Unternehmen des Zielangebots. Die Zuordnung verwendet die Kunden-ID: direkt an der Anfrage, ersatzweise über deren Angebot. Mit **In allen Preisanfragen suchen** werden auch andere Unternehmen und freie Anfragen durchsuchbar; **Nur dieses Unternehmen** schränkt wieder ein. Der Suchtext bleibt erhalten. Stornierte Anfragen bleiben ausgeschlossen. Ohne zugeordnetes Unternehmen startet die Gesamtsuche; ohne passende Unternehmenstreffer wird zur Erweiterung aufgefordert. Die Livesuche berücksichtigt den gesamten gewählten Bestand statt nur der ersten 100 Anfragen.

Bereitstellung: `app/Services/OfferPriceRequestService.php`, `app/Services/SpotPriceRequestSearchService.php`, `app/Views/offers/price-request-search.php` und `public/assets/admin/spot-price-request-search.{css,js}` gemeinsam ausliefern. Keine Migration oder Konfiguration erforderlich. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Längenzuschläge im PDF

Unter dem Tabellenkopf „von / bis / Tarif“ der Längenzuschläge erscheint eine dünne durchgehende Trennlinie. Sie gilt für Tabellen- und Staffelbausteine in beiden PDF-Ausgabewegen. Bestehende PDFs neu erzeugen. `OfferBlockEditorRegistry`, `OfferBlockRenderer`, `TenantOfferPdfTable` und `TenantOfferPdfScale` gemeinsam bereitstellen; keine Migration oder Einstellungsänderung erforderlich.

## Mehrkosten im PDF

Unter dem Tabellenkopf der Mehrkosten (z. B. „Art / Ladezeit / Tarif“) erscheint eine dünne durchgehende Trennlinie. Die Darstellung gilt für Tabellen- und Staffelbausteine in beiden PDF-Ausgabewegen. Bestehende PDFs für die neue Darstellung neu erzeugen. `OfferBlockEditorRegistry`, `OfferBlockRenderer`, `TenantOfferPdfTable` und `TenantOfferPdfScale` gemeinsam bereitstellen; keine Migration oder Einstellungsänderung erforderlich.

## Detailansicht bei schmalem Fenster

Wird eine geöffnete rechte Detailspalte durch Verkleinern des Fensters einspaltig angezeigt oder nach Neuladen in einem schmalen Fenster wiederhergestellt, verdeckt sie die Übersicht vollständig. Nur die Detailansicht scrollt. Beim Schließen erscheint die Übersicht wieder mit ihren Filtern; beim Verbreitern werden beide Spalten wieder sichtbar. Der Größenwechsel lädt die Detailseite nicht neu und erhält ungespeicherte Eingaben.

Bereitstellung der Darstellungskorrektur: `public/assets/admin/offer-pane.css` aktualisieren und die Seite neu laden. Keine Migration. Der gemeinsame Detailbereich verwendet diese Darstellung auch für andere bestehende Detailseiten.

## Vorige Angebotsversionen

In der Angebotsansicht unter **Bearbeitung & Freigabe → Die vorigen Angebote zeigen** stehen frühere und spätere Versionen derselben Angebotsfamilie, absteigend nach Versionsnummer. Ein Klick auf die Angebotsnummer öffnet die jeweilige Version. Angebote im Papierkorb und eigenständige Duplikate werden nicht aufgenommen. Ohne weitere sichtbare Versionen wird der Button ausgeblendet.

Bereitstellung: `app/Http/Controller/OfferController.php`, `app/Services/OfferPreviousVersionsService.php`, `app/Views/offers/show.php` und `app/Views/offers/previous-versions.php` gemeinsam ausliefern. Keine Migration; bestehende Versionszuordnung wird verwendet. Gilt für die bisherige Angebotsansicht; der lokale Mandantenpilot bleibt unverändert.

## Seitenumbrüche vor und nach Relationen

Im SPOT-Baustein besitzt jede Stückgut-/Teilladung- und Komplettladung-Relation im Relationskopf zwischen „Zuklappen“/„Aufklappen“ und „Duplizieren“ die kompakte Auswahl für den PDF-Seitenumbruch in gleicher Höhe wie die Aktionsbuttons ohne sichtbares Label (Tooltip „Seitenumbruch im PDF“): kein Umbruch (Standard), vor der Relation, nach der Relation oder vor und nach. Der Relationskopf ist im offenen und zugeklappten Zustand hellgrau hinterlegt und schließt links, rechts und oben bündig mit dem Kartenrand ab. Der Innenabstand bleibt bei 16 px; das Chevron besitzt eine mindestens 48 × 48 px große Klickfläche mit vertikaler Trennlinie und 16 px Abstand zum Text. Die einzelnen Absender-/Empfänger-Adressflächen sind ebenfalls hellgrau hinterlegt, dezent umrandet und besitzen rundum 16 px Innenabstand. Die Auswahl bleibt auch bei zugeklappter Relation bedienbar. Die Auswahl mit „Baustein speichern“ sichern und das PDF neu erzeugen. Alle Positionen einer Relation teilen diese Einstellung; automatische Seitenwechsel bei langen Tabellen bleiben möglich. Bei einem erzwungenen Wechsel erscheint der Relationskopf erneut, auch bei gleicher Strecke. „Nach“ und „Vor“ an direkt benachbarten Relationen erzeugen zusammen nur einen Umbruch. Duplizieren übernimmt die Auswahl; neue Relationen beginnen ohne Umbruch. Bestehende Angebote bleiben ohne ausdrückliche Auswahl unverändert.

Bereitstellung: `app/Services/OfferFreightSpotService.php`, `app/Views/OfferFreightSpotRenderer.php`, `app/Views/offers/block-edit.php`, `app/Views/offers/spot/ftl-relation.php` und die neue Teilansicht `app/Views/offers/spot/relation-page-break.php` gemeinsam ausliefern. Speicherung im bestehenden Baustein-JSON (`spot_rows[].relation_page_break`), keine Migration. Vorhandene PDF-Archive werden nicht verändert.

## Relationen zur Übersicht zuklappen

In der SPOT-Bausteinbearbeitung sind Teilladung-/Stückgut- und Komplettladung-Relationen als Accordion bedienbar: Ein Klick auf den Relationskopf öffnet oder schließt den Inhalt. Das UIkit-Icon `chevron-right` kennzeichnet geschlossene, `chevron-down` geöffnete Relationen. Der Kopf ist auch per Tab erreichbar und mit Enter oder Leertaste bedienbar. Beim Öffnen einer Relation schließt die zuvor geöffnete Relation, auch über Teilladung-/Komplettladung-Gruppen hinweg; PDF-Seitenumbruch, Duplizieren und Entfernen sind separate Bedienelemente und klappen die Relation nicht um. Relationsnummer, Strecke, Duplizieren und Entfernen bleiben sichtbar. Das Zuklappen ändert keinen Bearbeitungsstatus; sämtliche Eingaben werden beim Speichern weiterhin übernommen. Neue und duplizierte Relationen öffnen sich automatisch und schließen die vorherige. Bei der Formularvalidierung bleiben ausnahmsweise alle Relationen mit ungültigen Feldern geöffnet, damit der Browser das erste fehlerhafte Feld fokussieren kann. Beim Öffnen und erneuten Laden der Seite ist nur die erste Relation in der angezeigten Reihenfolge geöffnet; alle weiteren sind zugeklappt, auch bei gemischten Teilladung-/Komplettladung-Bausteinen.

Komplettladung-Relationsköpfe zeigen „Komplettladung | Relation N“, darunter die Strecke in Fettschrift und „Preis der Relation: … €“. Der Preis summiert Anzahl × Positionspreis aller Frachtpositionen und aktualisiert sich bei Eingaben sowie beim Hinzufügen oder Entfernen von Positionen. Ohne erfassten Preis erscheint „—“. Diese Angaben bleiben auch zugeklappt sichtbar und gelten ebenso für neue und duplizierte Komplettladung-Relationen.

Bereitstellung: `app/Views/offers/block-edit.php`, `app/Views/offers/spot/ftl-relation.php`, `public/assets/admin/offer-relation-collapse.js` und `.css` gemeinsam aktualisieren und die Seite neu laden. Keine Migration erforderlich.

## Frachtmatrix bei neuen Versionen und Duplikaten

„Neue Version anlegen“ und „Duplizieren“ übernehmen im bisherigen Angebotsablauf die gespeicherten Frachtmatrizen einschließlich individueller Preise, Zeilen, Zellen und Preisaufschläge. Sie übernehmen die Werte des ausgewählten Ursprungsangebots, ohne aktuelle Katalogpreise neu einzulesen. Änderungen an der Kopie verändern das Original nicht. Ein Fehler bei der Übernahme rollt die neu angelegte Version vollständig zurück.

Für die Fehlerkorrektur vom 28.09.2026 `app/Services/OfferCloneService.php` und `app/Services/OfferFreightCloneService.php` gemeinsam bereitstellen; keine Datenbankmigration erforderlich. Bereits zuvor ohne Matrix angelegte Versionen werden nicht automatisch repariert. Bei solchen Fällen eine neue Version aus dem letzten vollständigen Angebot erstellen und vor Versand die Frachtmatrix in der Angebotsansicht und im neu erzeugten PDF prüfen. Der bestehende mandantenbezogene Kopierablauf bleibt unverändert.

Einzelfallkorrektur am 28.09.2026: Angebot 577 (AN26-00038-V4), Baustein 8226, wurde über phpMyAdmin aus dem belegten Ursprungsangebot 378, Baustein 4577, ergänzt. Übernommen wurden Matrixkopf 59 als neue Matrix 67 und 117 gespeicherte Fracht-Tarifzeilen (13 Matrixzeilen × 9 Zonen). Im Ursprung waren keine separaten Snapshot-Zeilen/-Zellen oder Preisaufschläge vorhanden. Die Transaktion prüfte Entwurfsstatus, Quellbezug, identische Bausteindaten und leere Zieldaten; gespeichert wurde nur bei vollständiger Anzahl. Abschließend waren alle 117 Werte einschließlich Mengen, Summen, Texten und Sortierung identisch; die Bearbeitungsseite zeigte alle 13 Zeilen von 3 bis 40 CBM. Keine Katalogpreise neu importiert, keine Quellwerte verändert. Kein PDF neu erzeugt oder versandt.

## Statusfarben

Unter **Einstellungen → Angebotsstati** (`/system/settings/offer-statuses`) kann für jeden Status eine Farbe gewählt und gespeichert werden. Standard: „Warte auf Freigabe“ orange (`#f59e0b`), „Heruntergeladen“ blau (`#2563eb`). Die Schriftfarbe wird für ausreichenden Kontrast automatisch schwarz oder weiß gewählt. Die Farben gelten in Angebotslisten einschließlich „Meine Angebote“ und Papierkorb sowie in Kundenansicht und Dashboard.

In derselben Tabelle legt die Spalte **Gesperrt** je Status fest, ob ein Angebot in diesem Status zur Bearbeitung gesperrt ist (alle Mandanten). Ohne gespeicherten Wert gilt das bisherige Verhalten: Entwurf, Vorbereitet, Kalkulation und In Prüfung sind bearbeitbar, alle übrigen gesperrt. Bereits übermittelte Angebote bleiben unabhängig davon bis zur bisherigen Entsperrung gesperrt. Wechselt ein Angebot von einem gesperrten in einen ungesperrten Status, wird eine bestehende Freigabe zurückgesetzt. Der Status **Vorbereitet** (`prepared`, Sortierung 11) dient der Übersicht und verhält sich wie „Angelegt“; das Dashboard zählt ihn als offenes Angebot. Voraussetzung: Migration 504. Details: `angebotsstatus-vorbereitet.md`.

Die Konfiguration liegt als `offer_status_colors_json` in der bestehenden Tabelle `offer_settings`; keine Migration erforderlich. Ohne Konfiguration gelten die Standardfarben. Service, Renderer, betroffene Controller und Einstellungsview gemeinsam bereitstellen und Seiten neu laden. Bestehende Status- und Reminder-Regeln bleiben erhalten.

## Preise erhöhen

Angebotsansicht → **Bearbeitung & Freigabe** → **Preise erhöhen** (nur bei bearbeitbarem Angebot, Recht „Bearbeiten“). Prozentsatz je Art (Frachtmatrizen, Tauschgebühren, Zusatzleistungen und Zuschläge, Laufzeiten, SVS, LVS, Mehrkosten, Übermaße, Stückgut/Teil-/Komplettladung, Maut der Tagespreise) eingeben; das Häkchen „Gültigkeit um 1 Jahr verlängern“ (standardmäßig an) verschiebt Gültig von/bis und eine eigene Frachtmatrix-Gültigkeit, **Vorschau berechnen**, prüfen und **Erhöhung übernehmen**. Neue Preise sind in der Vorschau rot. %-Angaben, „auf Anfrage“ und Grenzwerte wie Warenwerte bleiben unverändert; Beträge in Textzellen werden über €/EUR erkannt, gerundet wird kaufmännisch auf 2 Nachkommastellen. Unter **Bisherige Erhöhungen** lässt sich jede Erhöhung einzeln rückgängig machen, nur von der neuesten zur ältesten und nur, solange die betroffenen Bausteine danach nicht bearbeitet wurden. Voraussetzung: Migration 501. Details: `preiserhoehung.md`.

## Leistungsfilter in Laufzeiten und Zusatzleistungen

**Leistungskatalog im Angebot (Nutzerauftrag 11.11.2026):** Laufzeiten-, Zusatzleistungs- und Zuschlagsbausteine speichern beim Anlegen und beim Speichern den vollständigen Leistungskatalog (`data_json.service_catalog_snapshot`), sofern noch keine Kopie besteht; „Bausteinstandard laden“ übernimmt den dann aktuellen Katalog. Danach wirken Änderungen unter **Einstellungen → Leistungen** nicht mehr auf diesen Baustein. Empfängerland, Frachtart, Typkategorie und Stückgutbereich filtern weiterhin bei Anzeige und PDF. Bestehende Bausteine ohne Kopie lesen bis zum nächsten Speichern unverändert live. Die Katalogauswahl „… aus dem Katalog“ im Editor zeigt weiterhin den heutigen Katalog. Details: `leistungskatalog-im-angebot.md`.

Unter **Einstellungen → Leistungen** (`/system/settings/services`) die Zusatzleistung **Zeitfenster-Buchung** bearbeiten: Im Abschnitt „Preislogik“ den Parameter **je Buchung** wählen und den EUR-Betrag im Feld „Aufpreis“ speichern. Der Parameter steht auch in angebotsspezifischen Zusatzleistungen zur Verfügung. Angebotsausgabe und PDF zeigen beispielsweise „€ 8,50 je Buchung“; die Übernahme in eine Kundenpreisliste behält die Einheit bei. Bereits übernommene Angebotsleistungen behalten ihren gespeicherten Stand und werden bei Bedarf direkt im Angebot bearbeitet.

Bereitstellung: Migration `353_offer_service_per_booking.sql` ausführen und `OfferServiceOptionsService.php`, `OfferServiceCatalogService.php`, `OfferServiceOptionsRenderer.php` sowie `CustomerPriceListService.php` gemeinsam ausliefern. Die bestehende Schema-Nachrüstung berücksichtigt den neuen ENUM-Wert ebenfalls. Die Migration ergänzt nur die zulässigen Parameter; vorhandene Leistungen werden nicht automatisch umgestellt. Bei einer Rücknahme müssen verwendete `per_booking`-Werte in zentralen Leistungen und Angebotssnapshots zuerst fachlich geprüft werden; das ENUM nicht mit solchen Bestandswerten verkleinern.

Die Bausteinbearbeitung zeigt die wirksamen Filter Empfängerland, Frachtart und Typkategorie als schreibgeschützte Auswahlfelder. Das Land verwendet die gemeinsame Länderkomponente. Die Werte stammen aus den zugehörigen Destinationen und Frachtkosten; Änderungen erfolgen dort beziehungsweise in der Typkategorie der zentralen Leistung.

Bei Frachtkosten Teil- und Komplettladung werden tatsächlich erfasste Relationen und Touren berücksichtigt. Touren verwenden die Komplettladung-Kategorie; fehlt ein separates Empfängerland in den Destinationen, wird das eindeutige Land der Entladestellen verwendet. Technische leere Teilladung-Standardzeilen zählen nicht mit. Gemischte Transportarten oder Länder werden nicht willkürlich auf den ersten Eintrag reduziert. Die Ermittlung bleibt auf die zugehörige Logistik-Gruppe beschränkt. Sie gilt für Auswahl, Zusatzleistungsübernahme und neu erzeugte Angebots-/PDF-Ausgaben.

Fehlt eine Leistung, alle drei Filter mit ihrem Katalogeintrag vergleichen: Eine Zusatzleistung erscheint nicht unter Laufzeiten, auch wenn Land und Frachtart passen. Für die Korrektur vom 24.09.2026 `OfferLogisticsContextService.php`, `OfferServiceOptionsService.php`, `OfferServiceOptionsRenderer.php` und die neue View `offers/service-options/filters.php` bereitstellen. Keine Migration erforderlich; archivierte PDFs bleiben unverändert.

Bei ausreichender Breite für zwei Inhaltsbereiche öffnen alle Baustein-Bearbeitungslinks, auch Mehrkosten und Mautzuschläge, rechts neben der Angebotsansicht. Neuladen stellt die offene Detailansicht wieder her; auf schmalen Fenstern erfolgt die normale Seitennavigation. Dies gilt auch für die Frachtkostenerfassung (`/system/offers/freight` mit `offer_id` und `block_instance_id`). Direkte Aufrufe der Frachtkostenerfassung oder des Bausteineditors stellen bei ausreichender Breite das Angebot links und die Einstellungen rechts dar. Angebots-, Baustein- und Mandantenkontext sowie weitere Parameter und Sprungmarken bleiben erhalten. „In neuem Tab öffnen“ verwendet `detail_full=1` für eine eigenständige Ansicht. Bei gesperrtem Sitzungsspeicher bleibt der direkte Seitenaufruf erhalten. Keine Migration erforderlich; `public/assets/admin/offer-pane.js` mit ausliefern.

## Reihenfolge und Auswahl der Angebotsbausteine

Die Reihenfolge folgt der Hierarchie unter `/system/settings/offer-structure`: Ein Unterbereich mit Nummer 330 im Hauptbereich 30 steht vor dem Hauptbereich 50. Mehrkosten und Zuschläge bleiben eigenständige Dokumentpunkte, behalten aber die Position ihres konfigurierten Strukturbereichs. Die gemeinsame Sortierung gilt für Angebotsansicht und neu erzeugte PDFs; manuelle Reihenfolgen innerhalb desselben Bereichs bleiben erhalten.

Die Auswahl unter `/system/settings/block-templates` bestimmt, welche optionalen Bausteine beim Laden einer Vorlage eingefügt werden. Ist „Mehrkosten“ dort angehakt, wird es mitgeladen, auch wenn zuletzt nur „Mautzuschläge“ ergänzt wurde. Eine Abwahl in der Vorlage entfernt keine bereits geladenen Angebotsbausteine; diese müssen im betroffenen Angebot separat entfernt werden.

Für die Sortierkorrektur vom 24.09.2026 `OfferStructureService.php` und `OfferStructureLayout.php` gemeinsam bereitstellen. Keine Migration erforderlich; vorhandene PDF-Originalstände bleiben unverändert.

Der Seitenkopf der Angebotsdetailansicht zeigt den Kundennamen oberhalb von Angebotsnummer und Anfragetitel. Ohne Kundennamen erscheint „Kunde nicht zugeordnet“.

Die Auswertung ist unter `/admin/offers/statistik` über „Angebote nach Typ“ in der Angebotsübersicht und der Statusauswertung erreichbar. Anmeldung sowie beide Berechtigungen `offers.view` und `offers.analytics` sind erforderlich. Sie umfasst den gesamten Angebotsbestand innerhalb der ausgewählten Filter, entsprechend der bestehenden Statusauswertung.

In der Angebotsübersicht (auch „Meine Angebote“) öffnet ein Klick auf die ganze Tabellenzeile das jeweilige Angebot. Per Tastatur lässt sich die fokussierte Zeile mit Enter oder Leertaste öffnen. PDF, Bearbeiten und Freigabe bleiben eigenständige Aktionen.

Das Badge „Heruntergeladen“ zeigt bei Mausberührung oder Tastaturfokus Datum und Uhrzeit des letzten gespeicherten Downloads (`downloaded_at` oder der neuere Zugriff aus `offer_public_pdf_access_log` in der regulären Angebotsliste). Das Badge „Angenommen“ zeigt entsprechend den Annahmezeitpunkt (`accepted_at`, ersatzweise `customer_response_at` bei angenommener Kundenantwort). Ohne gültigen gespeicherten Zeitpunkt erscheint kein Zeit-Tooltip.

## Auswahl und Zählweise

- Grundlage ist `offers.offer_date`, nicht das technische Erstellungs-, Versand- oder Abschlussdatum. Angezeigt wird der **aktuelle** Status dieser Angebotskohorte, keine historische Statusaufnahme. Spätere Entscheidungen verändern auch frühere Monatsquoten.
- Standard beim Öffnen ohne Datumsfilter und beim Zurücksetzen: vollständiges aktuelles Kalenderjahr von 1. Januar bis 31. Dezember, Zeitraumtyp „Jahr“ (Zeitzone Europe/Vienna). Monat, Quartal und Jahr bestimmen den vollständigen Kalenderzeitraum anhand des Von-Datums; das Bis-Datum wird dabei ignoriert. Freie Auswahl berücksichtigt beide Datumsgrenzen einschließlich. Maximal zehn Jahre je Abruf.
- Die Schnellwahl trennt **Jahr** (Vorjahr / aktuelles Jahr) und **Teilzeitraum** (Ganzes Jahr, Q1–Q4, 1. HJ / 2. HJ). Die Quartalsbuttons lassen sich unabhängig ein- und ausschalten: beispielsweise Q1 + Q3 ohne Q2. Halbjahre ersetzen die Auswahl durch Q1 + Q2 bzw. Q3 + Q4. „Ganzes Jahr“ oder das Abwählen des letzten Quartals setzt auf das vollständige Jahr zurück. Jahreswechsel behalten die Quartalsmenge bei. Die Auswahl gilt für das Jahr des Von-Datums, auch bei historischen Jahren. Die Datumsfelder zeigen bei mehreren Quartalen die äußeren Grenzen; die Berichtsüberschrift nennt die tatsächlich ausgewählten Quartale. Bei Wechsel auf Monat, einzelnes Quartal, Jahr oder freie Datumswahl wird die bisherige Mehrfachauswahl durch diesen Zeitraum ersetzt.
- Sachbearbeiter bezieht sich auf `offers.created_by` und unterstützt Mehrfachauswahl (Strg / ⌘ am Desktop); ohne Auswahl werden alle Sachbearbeiter berücksichtigt. Mehrere Personen bilden eine ODER-Auswahl und erzeugen keine Mehrfachzählung. Kunde bleibt ein einzelner Filter auf `offers.customer_id` und schränkt diese Auswahl zusätzlich ein. Auswahlwerte umfassen auch inaktive Personen mit Angeboten. Ältere URLs mit einem einzelnen `created_by` bleiben kompatibel; neue Formulare senden `created_by[]`. Branchen- und Niederlassungsfilter sind nicht Bestandteil dieser Version.
- Angebote ohne Angebotsdatum und Angebote im Papierkorb (`hidden_at`) bleiben ausgeschlossen. Archivierte Angebote werden mit ihrem aktuellen Status berücksichtigt.
- Aktivierte `offer_block_instances` werden mit `offer_blocks` verknüpft und durch `OfferBlockEditorRegistry::kind()` klassifiziert. Bibliothekskonfiguration und Instanzcode entsprechen der Erkennung in der Angebotsansicht. Änderungen an aktiven Blöcken oder Bibliothekskonfigurationen können damit die Zuordnung verändern.
- `freight_spot`: Tagespreisofferte; `sea_freight`: Seefracht; `intermodal_route`: Intermodal; `warehouse_logistics`: Lagerlogistik. Ohne diese speziellen Typen gilt ausschließlich Allgemein / Straße, auch ohne aktivierte Blöcke. Begleitblöcke wie Staffel, Freitext oder Kontakt erzeugen keine zusätzliche allgemeine Zuordnung.
- Jedes Angebot zählt einmal in der Gesamtzahl und höchstens einmal je Kategorie. Mehrfachzuordnungen und deren Summe stehen getrennt in den Kennzahlenkacheln.

## Kennzahlen und Diagramme

„Versendet“ bedeutet, dass `sent_at` gesetzt und nicht leer ist, unabhängig vom aktuellen Status. Angenommen, abgelehnt, abgelaufen und storniert folgen dem zentral normalisierten Angebotsstatus. Bekannte laufende Status bilden „Offen“; archivierte und unbekannte Status bilden „Sonstige / archiviert“.

Beide Quoten sind in der Kategorie- und Monatstabelle sichtbar:

- Erfolgsquote = angenommen / (angenommen + abgelehnt).
- Versandquote = angenommen / versendet.

Ohne Nenner erscheint „–“. Fehlende Versanddaten bei angenommenen Angeboten können Werte über 100 % bewirken; diese werden nicht künstlich begrenzt. Das Monatsdiagramm und seine Detailtabelle zeigen immer Januar bis Dezember des Jahres des Von-Datums, unabhängig vom übrigen Zeitraumfilter. Auch bei einer jahresübergreifenden Auswahl gilt das Jahr des Von-Datums. Sachbearbeiter- und Kundenfilter bleiben wirksam. Angebote außerhalb des gewählten Zeitraums, aber innerhalb dieses Kalenderjahres, fließen in den Verlauf ein. Monate ohne Entscheidungen bleiben als Lücken sichtbar.

Die Balken zeigen absolute Mengen. Der Donut verwendet **Kategoriezuordnungen** als Nenner und summiert sich damit auf 100 %. Die Tabelle zeigt zusätzlich den jeweiligen Anteil an allen eindeutigen Angeboten; diese Anteile können zusammen über 100 % liegen.

Ablehnungsgründe stammen bevorzugt aus dem historischen Angebotsfeld `rejection_reason_label`, sonst aus `offer_rejection_reasons.label`, auch bei inaktiven Katalogeinträgen. Ohne verfügbaren Grund erscheint „Ohne Angabe“. „Keine Rückmeldung“ aus Migration 224 wird regulär mitgezählt. Die Auswertung führt keine automatische Ablehnung aus und zählt `spot_price_requests` nicht zusätzlich als Angebote.

## Angebote hinter einer Kennzahl öffnen

In „Kennzahlen je Kategorie“ sind alle positiven Anzahlen für „Erstellt“, „Versendet“ und die Status verlinkt. Beispiel: Seefracht / Erstellt / 2 öffnet die zwei zugeordneten Angebote; Tagespreisofferte / Storniert / 3 öffnet ausschließlich die drei stornierten Tagespreisangebote. Quoten und Nullwerte bleiben ohne Link.

Die Detailseite `/admin/offers/statistik/angebote` übernimmt den Hauptzeitraum, die ausgewählten Quartale, Sachbearbeiter und den Kundenfilter. Sie verwendet dieselbe Angebotsabfrage, Typ-Erkennung und Statusnormalisierung wie die Kennzahlen. Mehrere Blöcke derselben Kategorie erzeugen keine doppelten Einträge. „Versendet“ richtet sich weiterhin nach `sent_at`, nicht nach dem aktuellen Status. Versteckte Angebote und nicht gewählte Zwischenquartale bleiben ausgeschlossen.

Die Liste zeigt Angebotsnummer (ersatzweise ID), Titel, Kunde, Datum, Status und Sachbearbeiter; die Angebotsnummer führt nach `/admin/offers/show?id=…`. Sortierung: neuestes Angebotsdatum zuerst, anschließend ID absteigend. Maximal 50 Angebote je Seite. „Zurück zur Auswertung“ erhält die Filter und den Vergleichsmodus. Beide Rechte `offers.view` und `offers.analytics` gelten auch beim direkten Aufruf; Kategorien, Kennzahlen und Seitenzahlen werden validiert. Die Zahlen werden beim Öffnen neu ermittelt und können sich bei zwischenzeitlichen Angebotsänderungen unterscheiden.

Deployment: Statistikservice, Controller, Route, Kennzahlen- und Detailview sowie versioniertes CSS gemeinsam bereitstellen. Keine Migration und keine zusätzlichen Rechte.

## Angebote nach Kunde und Kategorie

Die Kundenliste zeigt für den Hauptzeitraum alphabetisch alle Kunden mit mindestens einem passenden Angebot. Spalten: eindeutige Gesamtzahl, Tagespreisofferte, Seefracht, Intermodal, Lagerlogistik und Allgemein / Straße. Die Summenzeile stimmt mit den übrigen Kennzahlen überein. Mehrfachtypen zählen in mehreren Kategoriespalten, aber nur einmal in „Gesamt“.

Alle gewählten Quartale, Sachbearbeiter und der Kundenfilter gelten unverändert. Kunden werden anhand ihrer ID zusammengefasst, nicht anhand ihres Namens. Ein fehlender Kundenstammsatz bleibt als „Kunde #ID (nicht verfügbar)“ erhalten; Angebote ohne Kunden-ID erscheinen unter „Ohne Kunde“. Die Liste bezieht sich bei aktivem Zeitraumvergleich ausdrücklich auf Hauptzeitraum A. Keine zusätzlichen Datenbankabfragen je Kunde, Rechte oder Schemaänderungen.

## Zeitraumvergleich

Im Filter „Vergleichen mit“ kann zusätzlich „Gleicher Zeitraum im Vorjahr“ oder „Freier Vergleichszeitraum“ gewählt werden. Beispiel: Q1/2026 wird automatisch mit 01.01.–31.03.2025 verglichen. Der Vorjahresmodus folgt Änderungen des Hauptzeitraums und übernimmt dieselbe Quartalsmenge, auch bei Lücken (Q1 + Q3/2026 gegen Q1 + Q3/2025). Freie Vergleichsdaten bleiben ein zusammenhängender, ausdrücklich gewählter Zeitraum. Beide Vergleichsarten übernehmen alle ausgewählten Sachbearbeiter. Kalender-Monatsenden werden im Vorjahr beibehalten, einschließlich Februar in Schaltjahren.

Beide Zeiträume verwenden dieselben Sachbearbeiter-/Kundenfilter, Kategorie- und Statusregeln. Die Vergleichsübersicht zeigt eindeutige Angebote und Kategorien mit Anzahl sowie Erfolgsquote nebeneinander. Aufklappbare Details zeigen sämtliche Statuszahlen, Versand und beide Quoten. Kategoriezuordnungen und Angebote mit mehreren Typen werden ebenfalls für beide Zeiträume ausgewiesen.

Veränderung = Hauptzeitraum A minus Vergleichszeitraum B. Relative Mengenänderung = (A − B) / B; bei B = 0 bleibt sie undefiniert („–“). Quotenänderungen erscheinen in Prozentpunkten, nicht als relative Prozentänderung. Ist eine Quote undefiniert, ist auch ihre Differenz undefiniert. Es erfolgt keine Normalisierung unterschiedlich langer Zeiträume. Beide Auswertungen verwenden den heutigen Status; spätere Entscheidungen verändern historische Vergleichsergebnisse.

Die bestehenden Diagramme bleiben auf Hauptzeitraum A bezogen; dessen Monatsverlauf zeigt weiterhin das vollständige Kalenderjahr. Der Vergleich kann über „Kein Vergleich“ deaktiviert werden. Ungültige Vergleichsdaten führen zu einer Validierungsmeldung statt einer Teilauswertung. Die Berechnung liegt im separaten `OfferTypeComparisonService`, die Darstellung in `reports/offer-type-comparison.php`; keine neuen Zugriffsrechte, externen Dienste oder Schemaänderungen.

## Excel-Downloads

„Excel exportieren“ an der Kundentabelle lädt den Hauptzeitraum als echte `.xlsx`-Datei herunter (`/admin/offers/statistik/kunden.xlsx`). Enthalten sind die angezeigten Kunden und Kategoriespalten mit eindeutigen Gesamtzahlen sowie eine Summenzeile mit Excel-SUM-Formeln und vorberechneten Werten.

„Excel exportieren (alle Treffer)“ in der Angebotsliste verwendet `/admin/offers/statistik/angebote.xlsx`. Exportiert werden **sämtliche** Angebote der Kategorie/Kennzahl, unabhängig von der aktuellen 50er-Seite, in derselben Reihenfolge und ohne doppelte Angebote. Enthalten sind Angebotsnummer, Titel, Kunde, Angebotsdatum, Gültig-bis-Datum, Status, Ablehnungsgrund, Sachbearbeiter und Kategorien.

Beide Downloads enthalten direkt nach dem Kunden die eigenen Spalten **PLZ** und **Ort** aus den aktuellen Kundenstammdaten. Fehlende Adressdaten bleiben leer; PLZ werden als Text ausgegeben, damit führende Nullen erhalten bleiben.

Beide Downloads übernehmen den Zeitraum, auch nicht zusammenhängende Quartale, alle gewählten Sachbearbeiter und den Kundenfilter. Zeitraum, Filter und Erstellungszeitpunkt (Europe/Vienna) stehen im Tabellenkopf. Zahlen sind numerisch, Angebotsdaten Excel-Datumswerte, Angebotsnummern und Freitext explizite Textzellen. Dadurch bleiben führende Nullen erhalten; fremde Inhalte werden nicht als Formeln ausgeführt. Die Überschriften sind fixiert und die Datenspalten filterbar. Die Dateien enthalten einen aktuellen Datenstand, keine Live-Verbindung zur Anwendung. Leere Ergebnisse erzeugen gültige Dateien mit Überschriften, bei der Kundentabelle zusätzlich Nullsummen.

Beide Routen verlangen Anmeldung sowie `offers.view` und `offers.analytics`. Ungültige Filter liefern 422 statt eines ungefilterten Downloads. Downloads werden mit `private, no-store` ausgeliefert. Benötigt wird die bereits für Office-Dateien vorgesehene PHP-Erweiterung `zip` / `ZipArchive` sowie Schreibzugriff auf das PHP-Tempverzeichnis. Temporäre Tabellen- und Archivdateien werden nach Fertigstellung, Fehlern und Auslieferung entfernt; es werden keine öffentlichen Exportdateien abgelegt. Die Excel-Zeilengrenze wird geprüft; bei Überschreitung müssen die Filter eingeschränkt werden.

Deployment umfasst `TabularXlsxExportService`, `OfferTypeExcelExportService`, den aktualisierten Statistikservice, Controller, beide Downloadrouten und die Kunden-/Detailviews. Die Angebotsliste und ihr Export teilen dieselbe Klassifizierung und Filterlogik. Keine Migration, neue Rolle, neue externe URL oder Node-Abhängigkeit im Serverbetrieb.

## Betrieb und Prüfung

Neue Klassen: `OfferTypeStatisticsController`, `OfferTypeStatisticsService`; View `reports/offer-types.php`; lokales CSS `offer-type-statistics.css`. Vier Diagrammtypen werden ohne JavaScript-Bibliothek oder externe Runtime-URLs als HTML/CSS/SVG ausgegeben. Tabellen liefern die exakten Werte auch ohne Diagramme. Auf kleinen Geräten sind die breiten Tabellen und das Zeitdiagramm innerhalb ihrer Container scrollbar.

Keine neue Migration, Cronaufgabe, Umgebungsvariable oder Rolle. Vorausgesetzt wird das aktuelle Anwendungsschema mit Angebotsbausteinen, Editor-Gruppen, `created_by`, `sent_at` und Ablehnungsgründen (unter anderem Migrationen 014 und 178). Berichtsanfragen lesen ausschließlich; fehlende Schemateile werden nicht während des Aufrufs angelegt. Deployment umfasst Controller, Service, View, Route, Navigation und CSS zusammen. Excel-Exporte für Kundentabelle und Angebotsliste sind enthalten; ein PDF-Export ist nicht Bestandteil dieser Version.

Regressionen:

```sh
php tests/offer_type_statistics_test.php
php tests/offer_type_comparison_test.php
php tests/offer_type_multi_selection_test.php
php tests/offer_type_customers_test.php
php tests/offer_type_details_test.php
php tests/offer_type_excel_export_test.php
php tests/commercial_status_analysis_test.php
php tests/router_declarative_permissions_test.php
php tests/monolith_growth_guard_test.php
php tools/check-class-imports.php
node tests/offer_type_statistics_browser_test.js
node tests/offer_type_excel_export_browser_test.js
```

Der Browsertest benötigt Playwright mit Chromium wie die bestehenden Browsertests. Er arbeitet ausschließlich mit einer lesegeschützten SQLite-Testdatenbank und lokal abgefangenen HTTP-Aufrufen, ohne Zugriff auf produktive Daten. Die Tests prüfen Mehrfachkategorien, deaktivierte/doppelte Blöcke, Quotennenner, Gründe, Datumsgrenzen, Filter, Berechtigungen, Escaping und mobile Darstellung.

Der Excel-Browsertest startet einen kurzlebigen PHP-Testserver auf Loopback mit isolierten SQLite-Daten. Er prüft echte Downloads einschließlich MIME-Typ, Dateiname, Cache-Header, Dateilänge, Zugriffsschutz und Vollständigkeit jenseits der ersten Ergebnisseite.

### Gültigkeitsdatum in der Angebotsliste

Die Detailansicht `/admin/offers/statistik/angebote` zeigt „Gültig bis“ aus `offers.valid_until` als eigene Spalte (TT.MM.JJJJ). Der Listenexport enthält den Wert als echte Excel-Datumszelle. Fehlende oder ungültige Altwerte, insbesondere `0000-00-00`, erscheinen als „–“ in der Webansicht und als leere Excel-Zelle. Die Zeitraumfilter beziehen sich weiterhin auf `offer_date`; Gültigkeitsdaten verändern keine Kennzahlen. Keine Migration erforderlich.

## Interne Umsatzplanung im Angebot

Beim Anlegen und Bearbeiten gibt es den Abschnitt „Umsatzplanung“ mit erwartetem Umsatz in EUR, Zeitraum (pro Jahr, pro Monat, pro Woche oder einmalig) und optionaler Abschlusswahrscheinlichkeit (10, 25, 50, 75 oder 100 %). Betrag und Wahrscheinlichkeit dürfen leer bleiben und später entfernt werden. Die Betragseingabe formatiert Tausenderpunkte und zwei Nachkommastellen wie bei Leads; maximal 9.999.999.999.999,99 EUR. Der Planungsbetrag bleibt auch bei einer anderen Angebotswährung ausdrücklich in EUR.

Die interne Angebotsansicht zeigt Betrag samt Zeitraum und Wahrscheinlichkeit. Diese Einschätzung ändert weder Angebotspreise noch Kunden-PDF, öffentliche Angebotsansicht oder bestehende Erfolgsstatistik. Kopien und neue Versionen übernehmen die Werte; anschließend können sie im üblichen Bearbeitungsablauf angepasst werden. Vorhandene Bearbeitungsrechte gelten zusätzlich zur Berechtigung für die Umsatzplanung. Angebotssperren schützen weiterhin die Dokumentdaten; die separate Umsatzplanung bleibt bearbeitbar.

Deployment: Migration `335_offer_sales_potential.sql` über den bestehenden Migrationsablauf ausführen. Sie ergänzt `offers.expected_revenue` (DECIMAL(15,2), nullable), `expected_revenue_period` (Standard `year`) und `closing_probability` (nullable). Bestehende Angebote erhalten keine geschätzten Beträge oder Wahrscheinlichkeiten. Ohne vollständige Migration werden keine Eingabefelder angeboten; ein entsprechender Speicherrequest wird abgewiesen. Ältere offene Formulare ohne den neuen Formularmarker lassen gespeicherte Planungswerte unverändert. Speicherung der neuen Felder erfolgt im selben INSERT/UPDATE wie die Angebotsstammdaten.

## Darstellung der Angebotsübersicht

Die Desktopliste fasst Kunde, Projektbezeichnung (nur wenn vorhanden) und Angebotsbezeichnung in einer Spalte zusammen. Inhaber, Kundenbetreuer und Disposition haben schmale Personenspalten. Status erscheint über einer einzelnen Reihe der verfügbaren Aktionsbuttons. Das Gültigkeitsdatum wird kurz und ohne Umbruch angezeigt, beispielsweise „gültig bis 05.10.26“. Im Angebotsfilter entfällt der allgemeine Tipptext der Firmen-Livesuche, damit die Suchfelder ausgerichtet bleiben. Keine Datenbankmigration erforderlich; die gemeinsame Firmen-Livesuche und das Listen-CSS müssen mit bereitgestellt werden.

## Berechtigung für Umsatzpotenzial und Wahrscheinlichkeit

Migration `336_offer_sales_potential_permission.sql` ergänzt die Berechtigung `offers.sales_potential` („Angebots-Umsatzplanung“). Die Rolle `sales_external` (Kundenbetreuer) erhält sie standardmäßig; Superadmin und Sysadmin haben entsprechend der bestehenden Rechtehierarchie Vollzugriff. Eine aktive Rollenansicht berücksichtigt die ausgewählte Rolle.

Für andere Benutzer unter **Benutzer → Bearbeiten → Rollen** die zusätzliche Rolle **Angebots-Umsatzplanung** aktivieren und speichern. Diese Zusatzrolle erteilt ausschließlich die neue Berechtigung; sie erweitert weder die sichtbaren Angebote noch die allgemeinen Bearbeitungsrechte. Alternativ kann die Berechtigung einer vorhandenen Rolle unter Rollen/Berechtigungen zugeordnet werden. Zum Entziehen die Zusatzrolle beziehungsweise Berechtigung entfernen; weitere zugewiesene Rollen können denselben Zugriff weiterhin gewähren.

Berechtigte Benutzer sehen in der Angebotsübersicht das erwartete Umsatzpotenzial mit Zeitraum und darunter die Abschlusswahrscheinlichkeit, auch auf mobilen Angebotskarten. Ohne Berechtigung fehlen Spalte, Detailabschnitt und Eingabefelder vollständig. Direkte Speicherrequests mit dem Umsatzplanungsmarker werden serverseitig abgewiesen; normale Angebotsänderungen ohne diesen Marker erhalten bestehende Werte. Die neue Anzeige betrifft die reguläre Angebotsübersicht; der lokale Mandantenpilot bleibt bei seiner begrenzten Projektion ohne diese Finanzfelder. Leads sind von dieser Angebotsberechtigung nicht betroffen.

Die Umsatzanzeige verwendet die Kurzform „€ 300T pro Jahr | 25%“ ohne Feldbeschriftungen. Ab 1.000 EUR steht T für Tausend (höchstens zwei gerundete Nachkommastellen). Nur vorhandene Werte erscheinen, der senkrechte Trennstrich nur bei beiden Angaben. Das Eingabeformular zeigt weiterhin den vollständigen Betrag.

Kundeninformationen werden in zwei Zeilen dargestellt: Kundenname, darunter „Projekt | Angebotsbezeichnung“. Ohne Projekt erscheint nur die Angebotsbezeichnung; ohne Angebotsbezeichnung nur das Projekt. Dies gilt auch für mobile Karten.

## Umsatzplanung bei gesperrten Angeboten

Über **Umsatzplanung bearbeiten** in der Angebotsdetailansicht oder im Sperrhinweis lässt sich die interne Planung auch bei versendeten, angenommenen, abgelehnten und anderweitig gesperrten Angeboten ändern. Die separate Seite `/admin/offers/sales-potential?id=…` benötigt `offers.view`, `offers.edit` und `offers.sales_potential`. Der Link ist auch ohne bisher erfasste Planungswerte verfügbar.

Der CSRF-geschützte Speicherweg schreibt ausschließlich erwarteten Umsatz, Zeitraum und Abschlusswahrscheinlichkeit. Status, Versand-/Entsperrungsdaten, Titel, Preise und Notizen bleiben erhalten; es wird keine Entsperrung ausgelöst. Das Audit-Ereignis lautet `offer.sales_potential.saved`. Versteckte und nicht vorhandene Angebote werden abgewiesen. Der lokale Mandantenpilot bleibt für diesen zusätzlichen Legacy-Schreibweg gesperrt. Keine weitere Datenbankmigration über 335/336 hinaus erforderlich.

Der Bereich „Umsatzplanung“ befindet sich innerhalb der Angebots-Aktionsfläche direkt unter „Kommunikation“ in derselben Spalte.

## Externe Auftragsnummern am Angebot

Unter „Auftragsabwicklung“ können mehrere Nummern für **Shipping.net** und **Translogica** hinterlegt werden. System auswählen, Nummer eingeben und den Plus-Button („Hinzufügen“) wählen. Das × am jeweiligen Eintrag („Entfernen“) löscht ausschließlich den zugehörigen Listeneintrag, keinen Auftrag im externen System. Eine Korrektur erfolgt durch Entfernen und erneutes Hinzufügen. Es erfolgt keine automatische Übertragung an Shipping.net oder Translogica.

Bestehende Shipping.net-Nummern werden automatisch angezeigt. Je Angebot sind bis zu 100 Einträge mit jeweils maximal 100 Zeichen möglich. Dieselbe Nummer ist je System einmal zulässig, in unterschiedlichen Systemen darf sie erneut vorkommen. Führende Nullen bleiben erhalten. `offers.edit` ist für Änderungen erforderlich; reine Leser sehen nur die Liste. Wie bisher sind operative Auftragsnummern auch bei angenommenen oder inhaltlich gesperrten Angeboten pflegbar. Der Mandantenpilot erhält hierdurch keine neue Schreibfunktion.

Voraussetzung ist Migration `337_offer_external_order_numbers.sql`. Die Liste wird in `offers.external_order_numbers_json` gespeichert; NULL liest den bisherigen Wert aus `shippingnet_order_number`. Nach Änderungen spiegelt das alte Feld die erste verbleibende Shipping.net-Nummer. Eine leere Liste wird als `[]` gespeichert. Veraltete Einzelfeldformulare werden nach Migration abgewiesen und müssen neu geladen werden. Hinzufügen/Entfernen wird als `offer.operational_data.updated` mit Vorher-/Nachher-Werten protokolliert. Neue Versionen und Duplikate übernehmen wie bisher keine operativen Auftragsnummern.
# Persönliche Angebotserfolge im Dashboard

Seit 22.09.2026 erscheinen unter der Begrüßung bis zu zwei Erfolgskarten für versendete und angenommene Angebote des abgeschlossenen Vortags. Grundlage ist derselbe persönliche Funktions-/Anlagebezug wie im Dashboard, kein Vergleich zwischen Mitarbeitenden. Daher lautet die Meldung „deiner Angebote“ und behauptet nicht, dass der angemeldete Benutzer selbst den Versand durchgeführt hat.

Ein Tagesbestwert wird nur bei strikt mehr Angeboten als an jedem früheren erfassten Tag angezeigt. Andernfalls erscheint eine Meldung, wenn die Anzahl strikt über dem Tagesdurchschnitt der vorherigen 28 Kalendertage liegt. Tage ohne Aktivität zählen mit null; der Vortag selbst und der laufende Tag sind aus dem Vergleich ausgeschlossen. Pro Kennzahl muss mindestens ein älteres Ereignis vor oder am Beginn des Vergleichszeitraums vorliegen. Ohne Historie, ohne Aktivität oder bei Gleichstand zum Durchschnitt bleibt die Karte verborgen. Die Vergleichsbasis steht sichtbar in der Karte.

Gezählt werden Angebotsdatensätze anhand `sent_at` beziehungsweise bei aktuell angenommenen Angeboten `accepted_at` (ersatzweise `customer_response_at`). Wiederholter Versand desselben Angebots erzeugt keine weiteren Zählungen. Fehlende Zeitstempel werden nicht aus Änderungsdaten geschätzt. Bestwerte gelten für den aktuellen zugeordneten und noch vorhandenen Datenbestand; gelöschte oder neu zugeordnete Angebote können den Vergleich ändern. Es gilt die Anwendungszeitzone. Benötigt `offers.view`; ohne angemeldeten Benutzer und im Mandantenpilot bleibt diese globale Auswertung ausgeschaltet.

Keine Migration, kein externer Dienst, keine KI-Abfrage und keine Benachrichtigungen. Gemeinsam ausliefern: `DashboardOfferAchievementService`, aktualisierten `DashboardController`, Dashboard-View und neue Teilansicht `dashboard/offer-achievements.php`. Regressionen: `dashboard_offer_achievement_test.php` und `dashboard_offer_achievement_browser_test.js`.

## Tagespreise: PDF-Gesamtpreis je Relation

Im Tagespreis-Baustein lässt sich unter **PDF-Preisausgabe** für Stückgut/Teilladung zusätzlich **Gesamtpreis je Relation** aktivieren. Diese dritte Preisoption ist unabhängig von Einzelpreisen und Gesamtsumme. Sie zeigt unter jeder gespeicherten Relation die Summe aus Anzahl × Einzelpreis ihrer Positionen; auch die Eingabe eines Gesamtpreises der Relation wird berücksichtigt. Relationen ohne erfassten Preis erhalten keine Preiszeile. Die Einstellung gilt ebenso für die Textausgabe. Sie ist standardmäßig ausgeschaltet und wird mit dem Baustein gespeichert. Keine Datenbankmigration erforderlich.

## Komplettladung-Relationen im SPOT-Baustein duplizieren

Im Kopf jeder Komplettladung-Relation steht das Kopieren-Icon für „Relation duplizieren“ neben dem Papierkorb-Icon für „Relation entfernen“. Beide Aktionen haben einen Tooltip und eine Screenreader-Beschriftung; dies gilt auch für Stückgut-/Teilladung-Relationen. Die Kopie wird direkt dahinter eingefügt und übernimmt auch noch nicht gespeicherte Eingaben: Adressstopps, Beschreibung, Optionen und alle Frachtpositionen. Sie lässt sich unabhängig bearbeiten. Mit „Baustein speichern“ werden die Änderungen gespeichert. „Weitere Frachtposition hinzufügen“ ergänzt dagegen eine Position innerhalb derselben Relation.

### Tourbeschreibung in Angebot und PDF

Tourbeschreibungen unterstützen Editor.js-Inhalte sowie bestehende Klartexte. Leere Beschreibungen werden ohne Beschreibungszeile ausgegeben; gespeicherte Editor-Metadaten erscheinen nicht im Dokument. Bereits erzeugte PDFs mit JSON-Ausgabe müssen nach Bereitstellung der Korrektur neu erzeugt werden. Eine erneute Eingabe der Beschreibung oder Datenmigration ist nicht erforderlich.

### Ländernamen in Adressen

Adressausgaben verwenden global ausgeschriebene Ländernamen (z. B. Österreich statt AT). Das gilt auch für Lade-/Entladestellen und Bereiche einer Tour. Technisch bleiben Länder als ISO-Code gespeichert; Länderauswahlen und fachliche Filter behalten ihre bisherigen Werte. Bereits erzeugte PDF-Dateien ändern sich erst bei erneuter Erstellung.

### Start- und Endpunkt einer Tour

Für jede Tour sind Startpunkt und Endpunkt anzugeben, beispielsweise jeweils „Wenzel Werndorf“. Bei Rundtouren dürfen beide Orte gleich sein. In der Erfassung sowie in Angebots-, Text- und PDF-Ausgabe steht der Startpunkt vor den Tourdaten und der Endpunkt direkt nach dem Block der Lade- und Entladestellen, vor Leistungsmerkmalen, Tarif und weiteren Angaben. Datum/Uhrzeit für Beginn und Ende bleiben optional und werden separat für die zeitabhängige Preisberechnung verwendet. Bei bestehenden Touren ohne diese Angaben müssen beide Orte vor dem nächsten Speichern ergänzt werden; die Angebotsprüfung meldet sie als unvollständig.

Die Angebots-/PDF-Ausgabe markiert Startpunkt, Lade-/Entladestellen und Endpunkt jeweils mit einer linken vertikalen Linie; die Lade-/Entladestellen haben keinen umlaufenden Rahmen. Unter den Überschriften Abrechnung, Leistungsmerkmale und Tarif steht eine dünne durchgehende Trennlinie. Bestehende PDFs müssen für die neue Darstellung neu erzeugt werden.

### Definierte Touradressen

Die Eingabe entspricht Komplettladung: Bezeichnung/Firma, Straße, Land, PLZ und Ort. Unter „Absender auswählen“ bzw. „Empfänger auswählen“ stehen weiterhin nur die Adressen des Angebotskunden bereit; mit „Hinzufügen“ lassen sich weitere Stellen anlegen. Das Adresssymbol an einer Stelle übernimmt eine Adresse gezielt dort. Straße, PLZ und Ort sind bei strukturierten Adressen erforderlich. Alternativ kann jede Stelle als Bereich erfasst werden. Bereits gespeicherte Freitextadressen bleiben unter „Bisherige Adresse“ sichtbar und werden unverändert weiterverwendet, bis die neuen Adressfelder ausgefüllt werden.

### Kundenadressen im Destinationen-Baustein

Abhol- und Lieferadresse verwenden die gemeinsame Kunden-Adresslivesuche. Treffer zeigen Firmenkürzel und Adressdetails; Auswahl per Maus oder Pfeiltasten und Enter. Die Suche enthält auch die Hauptadresse des ausgewählten Angebotskunden, selbst wenn keine zusätzlichen Kundenadressen angelegt sind. Firmenname, Kundennummer, Straße, PLZ, Ort und „Hauptadresse“ sind durchsuchbar. Die Suche behält den Kundenbezug und schließt zusätzliche Rechnungsadressen sowie Sonstiges aus. Ohne ausgewählten Kunden werden keine Hauptadressen ergänzt. Die Auswahl übernimmt nur die Felder der jeweiligen Adresse. Entfernen der Auswahl oder manuelles Ändern löst die Auswahlmarkierung; die übernommenen Adressfelder bleiben bearbeitbar und erhalten. Gespeichert werden weiterhin die Adressfelder, keine dauerhafte Verknüpfung zur Stammadresse. Für die Bereitstellung `CustomerAddressController.php`, `CustomerAddressSearchService.php`, Destinationen-View, `offer-destination.js` und gemeinsame `company-picker.js`/`.css` zusammen ausrollen und offene Seiten neu laden. Keine Datenmigration erforderlich.

### Weiter über die Frachtkosten-Tabelle

In der Bearbeitung eines Frachtmatrix-Bausteins führen „Nächster“, „Speichern und weiter“ und „Fertig, Speichern und weiter“ zuerst zur Frachtseite desselben Angebots und Bausteins. Dort speichert „Speichern und weiter“ die Matrix samt Grunddaten und öffnet anschließend den nächsten aktiven Baustein in der Angebotsstruktur. Ohne vorhandene Matrix steht „Weiter“ zur Verfügung. Nach dem letzten Baustein wird die Angebotsübersicht geöffnet. „Speichern“ und „Speichern & Schließen“ behalten ihre bisherigen Ziele.


### Lade- und Entladezeiten zur Empfängeradresse (28.09.2026)

Unter „Empfängeradresse“ erscheint im Angebotsformular ein Hinweis mit den hinterlegten Wochentagen und allen gültigen Zeitfenstern. Bei „Hauptadresse des Unternehmens“ stammen diese aus dem Kundenstamm; bei einer auswählbaren Zusatzadresse ausschließlich aus deren eigenen Einstellungen. Ohne Zeiten erscheint „Für die gewählte Adresse sind keine Lade- & Entladezeiten hinterlegt.“. Ohne gewählten Kunden sowie während des Ladens oder bei einem Ladefehler bleibt der Hinweis ausgeblendet. Die Anzeige aktualisiert sich beim Adress-/Kundenwechsel sowie bei der Adressübernahme aus einem Ansprechpartner. Sie ist eine Formularhilfe und wird nicht als neuer Angebots- oder PDF-Inhalt gespeichert. Das Hinweisfeld verwendet den globalen Innenabstand für UIkit-Hinweise (`--w-alert-padding: 16px` in `public/assets/admin/admin-pro.css`); Änderungen dort gelten zentral für die Hinweisvarianten.

Pflege unter Kunden bearbeiten bzw. Adresse bearbeiten → „Ladezeiten je Werktag“. Im zusätzlichen Feld „Ladezeiten – ergänzende Hinweise“ kann mehrzeiliger Freitext hinterlegt werden, beispielsweise Voranmeldung, Pausen oder Ausnahmen. Dieser erscheint unter den Zeitfenstern der gewählten Adresse, auch wenn keine festen Zeiten vorhanden sind. Editor.js-Inhalte werden für diese Anzeige in lesbaren Text mit Zeilenumbrüchen und Listen umgewandelt; auch bereits gespeicherte Editor-Daten erscheinen ohne JSON-Struktur. Für diese Korrektur `app/Services/OfferAddressScheduleService.php` bereitstellen; keine Datenmigration erforderlich. Zusatzadressen übernehmen keinen Freitext der Hauptadresse. Die Hinweise sind eine Formularhilfe bei der Angebotserstellung. Bestehende einfache Von-/Bis-Zeiten werden als werktägliche Zeitfenster unterstützt.

Bereitstellung für den Freitext: Migration `351_customer_address_loading_note.sql` ausführen; sie ergänzt nullable `TEXT`-Spalten `default_loading_note` in `customers` und `customer_addresses`, bestehende Datensätze bleiben leer. `CustomerAddressSchemaService`, `CustomerFormService`, `CustomerAddressEditService`, `OfferAddressScheduleService` und beide Kunden-/Adressformular-Views gemeinsam bereitstellen. Die vorhandene Schema-Nachrüstung kann die Spalten ebenfalls anlegen. Keine neue Berechtigung oder Runtime-URL; bestehende Kandidaten- und Mandantenprüfung bleiben erhalten.

Bereitstellung: `app/Services/OfferAddressScheduleService.php`, `app/Services/OfferFormDataService.php`, `app/Services/OfferLookupService.php`, `app/Http/Controller/TenantOfferLookupController.php`, `app/Views/offers/form.php`, `public/assets/admin/offer-create-livesearch.js`. Der Asset-Versionsparameter im Formular ist erhöht. Produktivbereitstellung steht aus.

Prüfung: `php tests/offer_address_schedule_test.php`, `php tests/offer_form_data_service_test.php`, `php tests/offer_form_save_service_test.php`, `php tests/offer_default_sales_backfill_test.php`; Browser: `tests/offer_address_schedule_browser_test.js` mit synthetischen Daten für Hauptadresse, Niederlassung, mehrere Fenster, leere Zeiten, Kundenwechsel, Entfernen und verspätete Antworten bei Desktop-/Mobilbreite.

### Auftragskontakt ohne hinterlegte Auftragsmail

Im Angebots-PDF bleibt jede Abteilung der gewählten Disponenten auch ohne aktive Auftragsmail sichtbar: Unter „Beauftragung“ wird ihre Bezeichnung zusammen mit „Wird bei Beauftragung bekanntgegeben.“ ausgegeben. Ausnahme (Nutzerentscheidung 09.11.2026): Liefert der Lagerlogistik-Baustein eine Buchungsmail, entfällt dieser Platzhalter für Lagerabteilungen – erkannt am Namen der Abteilung oder ihres Bereichs („Lagerlogistik“, „Lager“, „Warehouse“, „Kontraktlogistik“). Platzhalter anderer Abteilungen bleiben. Ein im Angebot gespeicherter Ersatztext bleibt gültig. Vorhandene Auftragsmails anderer Abteilungen und Lagerkontakte bleiben daneben erhalten. Für Ersatztexte wird kein QR-Code ausgegeben. Keine Migration erforderlich.


### Ablehnungsgründe pflegen

Unter **Einstellungen → Grundeinstellungen → Ablehnungsgründe** (`/system/settings/offer-rejection-reasons`) lassen sich Gründe anlegen, umbenennen, sortieren sowie aktivieren und deaktivieren. Neue Gründe in die drei leeren Zeilen eintragen und speichern; danach stehen erneut leere Zeilen bereit. Kleine Sortierwerte erscheinen zuerst. Die Berechtigung bleibt wie bei „Angebotsstati“ `offers.templates`. Die bisherige Pflege unter „Angebotsstati“ bleibt verfügbar und verwendet denselben globalen Katalog.

Nur aktive Gründe stehen bei neuen Angebotsablehnungen zur Auswahl. Deaktivieren ersetzt das Löschen; bereits am Angebot gespeicherte Bezeichnungen, IDs und Zusatztexte bleiben erhalten. Der bestehende automatische Tagespreis-Ablauf verwaltet seinen Grund „Keine Rückmeldung“ weiterhin selbst und kann diesen erneut aktivieren/anlegen.

Bereitstellung: `OfferSettingsController`, `app/Http/routes.php`, `SettingsNavigationCatalog` und die Views `offer-rejection-reasons.php`, `offer-rejection-reason-fields.php`, `offer-statuses.php` gemeinsam ausrollen. Keine neue Migration oder Umgebungsvariable; der vorhandene Katalog aus Migration 178 wird weiterverwendet.


## Lademittel aus Text in eine SPOT-Relation importieren

In der geöffneten Stückgut-/Teilladung-Relation öffnet **Lademittel importieren** neben **Position hinzufügen** den Textimport. Text einfügen, Vorschau prüfen und **Positionen übernehmen** wählen. Beispiel: `2x 120 x 80 x 125 cm, 144 kg` erzeugt eine Position mit Anzahl 2, Abmessungen 120 × 80 cm, Höhe 125 cm und Positionsgewicht 144 kg. Jede Textzeile wird eine eigene Position. Das Gewicht gilt standardmäßig für die gesamte Zeile; bei Auswahl **Gewicht je Lademittel** wird es mit der Anzahl multipliziert (im Beispiel 288 kg).

Unterstützt sind `x`, `X`, `×` oder `*`, Dezimalkomma/-punkt mit bis zu zwei Nachkommastellen, deutsche Tausenderpunkte, cm und kg sowie kopierte Backslashes als Zeilentrenner. Maximal 100 Positionen und 20.000 Zeichen je Import. Fehlerhafte Zeilen sperren die gesamte Übernahme bis zur Korrektur. Die Lademittelart kann aus dem vorhandenen Katalog für alle importierten Zeilen gewählt oder anschließend je Position ergänzt werden; aus Abmessungen wird keine Art erraten.

Vorhandene Positionen bleiben erhalten; eine einzelne vollständig leere Anfangsposition wird wiederverwendet. Eine bestehende Gesamtgewichtseingabe wird bei Übernahme auf **Gewicht je Position** umgestellt, damit importierte Gewichte erhalten bleiben. Darauf weist der Dialog hin; bisherige Positionsgewichte werden beibehalten. Die Preislogik bleibt wirksam, ein vorhandener Relationsgesamtpreis wird auf die neue Gesamtmenge verteilt. Abbrechen oder Escape verändert keine Position. Erst **Baustein speichern** speichert die übernommenen Werte dauerhaft.

### Freie Mailtexte mit KI erkennen

Im selben Dialog **Mit KI erkennen** wählen. Die KI schlägt Anzahl, passende Lademittelart aus dem bestehenden Katalog, Maße, Höhe, Gesamtgewicht je Position und Beschreibung vor. In der Vorschau lassen sich alle Werte korrigieren und einzelne Vorschläge entfernen. Eine fehlende Anzahl muss vor der Übernahme ergänzt werden; unbekannte Lademittelarten bleiben zur manuellen Auswahl offen. Nicht genannte Maße werden nicht aus Standard-Palettengrößen ergänzt. Der lokale Zeilenimport bleibt verfügbar.

Beispiele für die Erkennungsanweisung (die tatsächlichen Vorschläge vor dem Speichern prüfen):

| Mailtext | Formularwerte |
| --- | --- |
| `7 ldm // 4 to`, „Die ldm müssen durchgehend sein“ | Anzahl 7, Art Lademeter sofern im Katalog, Gewicht 4.000 kg, Hinweis in Beschreibung; keine erfundenen Maße |
| `1x 120*80*70cm - 40 kg` | Anzahl 1, Abmessungen 120 × 80 cm, Höhe 70 cm, Gewicht 40 kg |
| `2x EU Pal 1200x800x1600 mm - je 62kg` | Anzahl 2, Europalette, 120 × 80 cm, Höhe 160 cm, Positionsgewicht 124 kg |
| `2x 1200x800x1150 mm`, `Gesamtgewicht ca. 102 kg` | Anzahl 2, 120 × 80 cm, Höhe 115 cm, Positionsgewicht einmalig 102 kg; „ca.“ bleibt Hinweis |
| `1 Bund, 4750 x 200 x 200 mm, 300 kg` | Anzahl 1, Bund sofern im Katalog, 475 × 20 cm, Höhe 20 cm, Gewicht 300 kg |
| `1 EWP 60x36x40 cm`, nächste Zeile `41 kg` | Anzahl 1, Einwegpalette, 60 × 36 cm, Höhe 40 cm, Gewicht 41 kg |
| `3 Stellplätze (120x80x240 cm) – Gesamtgewicht: ca. 510 kg` | Anzahl 3, Stellplatz sofern im Katalog, 120 × 80 cm, Höhe 240 cm, Positionsgewicht einmalig 510 kg |

Bei `Von Zeltweg / Nach D-14774 Brandenburg an der Havel` werden zusätzlich die erste Abhol- und Zustelladresse vorgeschlagen. Die KI erhält die Adressen ausschließlich des gespeicherten Angebotskunden. Eine eindeutige passende Kundenadresse wird serverseitig abgeglichen und kann Name, Straße, Land und PLZ ergänzen. Bei mehreren passenden Adressen oder widersprüchlichem Firmennamen/Land erfolgt keine automatische Kundenzuordnung. Bereits ausgefüllte Adressen werden nur bei ausdrücklich angehaktem Ersetzen übernommen; weitere Stopps bleiben erhalten. Ohne Land ist die Adressübernahme gesperrt, sie kann abgewählt werden. Änderungen am Text verwerfen laufende Ergebnisse; zwischenzeitlich geänderte Adressen werden nicht überschrieben.

**Positionen übernehmen** füllt die gezeigte Tabelle im Bausteinformular; gespeichert wird erst mit **Baustein speichern**. Die bestehende Mengen-, Preis- und Gewichtsverteilung gilt weiterhin. Unklare Gewichtsbezüge oder Gesamtgewichte für mehrere Positionen werden zur Prüfung gemeldet, nicht still mehrfach verteilt.

Bereitstellung: `OfferLoadingImportController`, `OfferLoadingImportAiService`, `OfferLoadingImportContextService`, `app/Http/routes.php`, beide Import-/Bausteinviews und die versionierten Import-Assets gemeinsam ausliefern. Zusätzlich müssen die gemeinsamen `AiSettingsService`-/`AiSettingsSecret`-Komponenten vorhanden sein. Keine Migration. Konfiguration und Betrieb siehe [KI-Lademittelimport](06-integrationen.md#ki-lademittelimport-aus-mailtext). Der neue POST-Endpunkt verwendet dieselbe Berechtigung und Mandantenfreigabegrenze wie die Bausteinbearbeitung. Ohne KI-Konfiguration bleibt die lokale Erkennung nutzbar. Bereits übernommene Positionen sind normale Angebotspositionen.


### Nachtrag: Lademeter und eigene KI-Fachregeln

Bei `7 ldm // 4 to` mit „Die ldm müssen durchgehend sein“ lautet die Position: Anzahl **7**, Lademittel **Lademeter**, Gewicht **4.000 kg** und der Durchgehend-Hinweis in der Beschreibung. Maße werden nicht erfunden. Die Art wird bei eindeutiger Quellenangabe zusätzlich zur KI serverseitig aus dem aktiven Katalog bestimmt. Fehlt ein aktiver Lademeter-Eintrag, wird dies ausdrücklich gemeldet; Migration 356 ergänzt einen bislang fehlenden Standard, ohne eigene/deaktivierte Einträge zu ändern.

Die KI-Einstellungen haben einen eigenen Bereich **Lademittelerkennung** mit Aktivierung, Modell, Zusatzregeln und optionaler Übergabe von Kundenadressen. Signaturregeln gelten hier nicht. Die Importvorschau nennt, ob Kundenadressen übergeben werden. Die Übernahme in die vorhandene Positionstabelle und das anschließende **Baustein speichern** bleiben unverändert.


### Angebotsentwurf aus einer Kundenmail

In WeMail startet **Angebot aus Mail** die KI-Analyse der geöffneten Nachricht. Leistungen und Bausteine prüfen, Rückfragen klären und anschließend den Entwurf im Angebotsformular speichern. Bei Bedarf öffnet die Ergebnisansicht die vorhandene Preisanfrage mit vorbelegten Angaben; Disponenten zunächst manuell auswählen. Ablauf, KI-Einstellungen und Grenzen: [Angebot aus Kundenmail](angebot-aus-mail.md).


## Preisanfragen: kompakter Überschriftenblock und Schreibtisch

In der Übersicht steht **Preisanfrage #Nummer** mit einem separaten Transportart-Badge. **Von** und **Nach** stehen auf Desktop nebeneinander und auf schmalen Mobilgeräten untereinander. Automatisch erzeugte Titel wiederholen die Strecke nicht mehr; individuelle Titel bleiben sichtbar. **Bearbeiten** ist ein Stift-Icon mit Tooltip und zugänglicher Beschriftung.

Das **+** oben rechts im Überschriftenblock heftet die Preisanfrage an den persönlichen Schreibtisch. Seine Höhe entspricht den kleinen Aktionsbuttons der Karte. Der Rückfragestatus steht ebenfalls rechts. Von dort lässt sie sich nach einem Neuladen wieder öffnen und wie andere Einträge entfernen. Auch die Detailseite bietet das vorhandene Seiten-Anheften an. Gespeichert werden ausschließlich Typ und ID in den vorhandenen benutzerspezifischen Schreibtisch-Einstellungen; Titel und Zugriff werden beim Laden erneut geprüft. Tagespreis-Preisanfragen bleiben auf den bisherigen Arbeitsbereich ohne Mandantenkontext und `offers.view` beschränkt. Die globale Suche und Tagesagenda werden nicht erweitert.

Bereitstellung: `app/Views/offers/price-request-card-heading.php`, `app/Views/offers/price-request-conversation-badge.php`, `app/Services/SpotPriceRequestRenderer.php`, `app/Services/WorkspaceEntityService.php`, `public/assets/admin/admin-pro.css` und `public/assets/admin/workspace.js` gemeinsam aktualisieren. Keine Migration oder neue Route erforderlich. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Tagespreis-Preisanfragen: Preisart und Adresszeiten

Die Detailansicht fasst die Anfrage in der globalen hellen Fokusfläche zusammen: **Preisanfrage #ID**, Status, Transportart, getrennte **Von**-/ **Nach**-Angaben und Antwortzahlen. Automatisch aus der aktuellen Strecke erzeugte Titel werden nicht zusätzlich ausgegeben; individuelle Titel bleiben sichtbar. Lange Adressen brechen um, mobil stehen Von und Nach untereinander. Bei fehlender Strecke erscheint ein entsprechender Hinweis; vorhandene Hinweise auf weitere Relationen bleiben enthalten. Die gespeicherten Anfrage- und Adressdaten werden dadurch nicht verändert.

Detailansicht und Bearbeitungsseite bieten **Zurück zur Übersicht** im gemeinsamen Seitenkopf über `page_back_action()`: auf Desktop rechts, mobil unter dem Titel. Der Rücksprung ist unabhängig von der Löschberechtigung verfügbar. Am Seitenende bleibt ausschließlich das optionale Löschformular.

Preisanfragen lassen sich ausschließlich am Ende der Bearbeitungsseite `/system/offers/price-requests/edit?id=…` über **Preisanfrage löschen** entfernen. Der Button ist weiterhin nur für Superadmins sichtbar und verlangt eine ausdrückliche Bestätigung. Übersicht und Detailansicht bieten keinen Löschen-Button mehr an. Das separate Löschformular ist unabhängig von der Validierung des Bearbeitungsformulars.

### Rückfragen an den Innendienst

Direkt unter den **Transportdaten** der Detailseite `/system/offers/price-requests/show?id=…` steht **Rückfragen an den Innendienst**, auch mobil vor Preisantworten und Kontext. Der gemeinsame Verlauf zeigt Nachrichten chronologisch mit Verfasser und Zeitpunkt; eigene Beiträge sind markiert. Jeder Benutzer mit `offers.view` und `offers.edit` kann den Austausch bearbeiten, unabhängig vom ursprünglichen Anfrage-Ersteller oder der Disponenten-Zuordnung. Mit `offers.view` allein bleiben Verlauf und Status lesbar.

**Offen** bleibt der gesamte Austausch, solange niemand ihn ausdrücklich abschließt. Fragen, Antworten und weitere Beiträge schalten den Status nicht um. Jeder berechtigte Bearbeiter bestätigt mit **Rückfrage abschließen**, auch wenn er selbst die letzte Nachricht geschrieben hat. Der Button steht unter dem Gesprächsverlauf direkt über dem Nachrichtenfeld. Auch ein dritter Kollege kann übernehmen; Ersteller- oder Disponenten-Zuordnung begrenzen den Abschluss nicht. Die Anwendung prüft Anmeldung und Bearbeitungsrecht serverseitig. Wenn seit Anzeige des Buttons eine neuere Nachricht vorliegt, muss die Seite zunächst neu geladen und der aktuelle Verlauf geprüft werden.

Nach Abschluss erscheint **Abgeschlossen** mit Name und Zeitpunkt der Bestätigung. Das Antwortformular einschließlich **Nachricht senden** wird ausgeblendet; der Gesprächsverlauf bleibt sichtbar. Mit **Rückfrage erneut öffnen** wird das Antwortformular für berechtigte Bearbeiter wieder eingeblendet. Bereits geöffnete ältere Formulare ändern durch weitere Nachrichten den gespeicherten Abschluss nicht. Ohne Nachrichten wird kein Abschlussbutton angeboten. Der Abschluss ist eine eigene Aktion und funktioniert auch bei leerem Nachrichtenfeld. Die Korrektur für den letzten Verfasser einschließlich Abschlussbenachrichtigung ist seit 30.09.2026 produktiv bereitgestellt und auf Preisanfrage 19 nur lesend geprüft. In der Übersicht `/system/offers/price-requests` zeigt jede Anfrage den Rückfragestatus mit Direktlink zum Gespräch: **Offene Rückfrage** (gelb), **Rückfragen abgeschlossen** (grün) oder **Keine Rückfragen** (neutral). Nach erneutem Öffnen wechselt die Anzeige wieder auf **Offene Rückfrage**. Der Status entspricht der Detailansicht; ein Ladefehler wird als Warnung angezeigt und nicht als fehlende oder abgeschlossene Rückfrage ausgegeben. Änderungen werden beim nächsten Laden sichtbar. Preisantworten, Ablehnungen, Anfragestatus, Sperren, Filter und Reihenfolge bleiben unabhängig.

**Nachricht senden** speichert den Klartext und informiert alle anderen Beteiligten: Anfrage-Ersteller, zugeordnete Disponenten und sämtliche bisherigen Verfasser dieses Gesprächs. Wer als Dritter schreibt, informiert somit auch die bisherigen Gesprächspartner und erhält anschließend weitere Antworten. Zuordnungsänderungen entfernen bisherige Verfasser nicht aus diesem Empfängerkreis. Der aktuelle Absender und seine E-Mail-Adresse werden ausgenommen; gleiche Adressen werden unabhängig von Groß-/Kleinschreibung zusammengefasst. Beiträge zu anderen Preisanfragen begründen keinen Empfang. Es werden ausschließlich Benutzer-/Adresszuordnungen gelesen, keine Nachrichtentexte für den Mailversand.

Die Benachrichtigung enthält nur einen allgemeinen Hinweis, Anfrage-Nummer und den geschützten Gesprächslink sowie die Aufforderung, in WeConnect zu antworten. Kein Nachrichtentext, Auszug, Preis oder Gesprächsverlauf in der Mail. Versand weiterhin über `M365SenderService`/`MailDeliveryService` mit benutzerbezogenem persönlichem beziehungsweise freigegebenem Microsoft-Absender und ohne zusätzliche CC/BCC-Empfänger. Ohne verfügbares Benutzerpostfach gilt die vorhandene Systemmail-Konfiguration. Automatische Abwesenheitsmeldungen hängen vom tatsächlichen Versandabsender und den Postfacheinstellungen ab und werden nicht automatisch ausgewertet. Nach einem erfolgreich gespeicherten Abschluss erhalten alle anderen Beteiligten zusätzlich eine eigene E-Mail **Rückfragen beantwortet und abgeschlossen** mit Gesprächslink. Der Abschließende sieht die Bestätigung unmittelbar in WeConnect und erhält keine Selbstbenachrichtigung. Die Mail enthält weder Nachrichtentexte noch Preise. Nur ein tatsächlicher erfolgreicher Statuswechsel löst den Versand aus; wiederholtes Abschließen und erneutes Öffnen senden keine Abschlussmail. Bei fehlender Adresse oder Versandfehler bleibt der Abschluss gespeichert und ein Warnhinweis fordert zur anderweitigen Verständigung auf.

Bei ungültigen Empfängeradressen oder Versandfehlern bleibt die Nachricht gespeichert. Der Absender erhält einen Warnhinweis und soll den Empfänger anderweitig verständigen, statt erneut zu senden; kein automatischer Wiederholungsversand. **Aktualisieren** lädt neue Beiträge. Es gibt keine automatische Aktualisierung. Bei nicht ladbarem Status zeigt die Übersicht eine Warnung, die Detailseite bietet keinen Abschlussbutton an. Keine echten Mailtransporte in den lokalen Tests.

Das Eingabefeld bleibt Klartext (`data-editorjs="off"`), damit Pflichtfeldprüfung und Absenden funktionieren. Leere Texte und mehr als 5.000 Zeichen werden abgewiesen; Speicherfehler erhalten den Entwurf. Beide POST-Routen benötigen Anmeldung, `offers.view`, `offers.edit` und CSRF. Die bestehende Mandantensperre für Tagespreis-Preisanfragen gilt ebenfalls für `/system/offers/price-requests/conversation-status`.

Bereitstellung: Migration **360_spot_price_request_messages.sql** für Nachrichten und neu **361_spot_price_request_conversation_completion.sql** für den ausdrücklichen Abschluss; beide werden auch durch die bestehende Laufzeit-Schemapflege idempotent angelegt. Die Abschlusstabelle speichert Anfrage-ID, bestätigenden Benutzer samt Namenssnapshot, Zeitpunkt und zuletzt geprüfte Nachrichten-ID. Beim Löschen einer Preisanfrage werden Verlauf und Abschluss per Fremdschlüssel entfernt; Umbenennen/Löschen eines Benutzers verändert den gespeicherten Abschlussnamen nicht. Beide Tabellen in Backups berücksichtigen. Bestehende Nachrichten werden nicht verändert und gelten mangels ausdrücklicher Bestätigung zunächst als offen; die frühere automatische Statusableitung wird nicht als Abschluss übernommen.

Gemeinsam ausliefern: `PriceRequestConversationService`, `PriceRequestConversationController`, `PriceRequestConversationNotificationService`, `OfferPriceRequestService`, `OfferController`, `SpotPriceRequestRenderer`, `SpotPriceRequestSchemaService`, `app/Http/routes.php`, die Gesprächs-, Detailspalten-, Mail-, Badge- und Übersichts-Views sowie `price-request-conversation.css` (unverändert Version 2). Keine neuen Secrets oder externen Runtime-URLs. Lokal umgesetzt und geprüft, noch nicht produktiv bereitgestellt.

### Preisart und Adresszeiten

Die Anfragemail formatiert `{price_request.summary}` als **Anfrageübersicht** mit Kunde, Angebotszuordnung, Art, gewünschter Preisart und vorhandenem Ladedatum. Darunter stehen die Relationen mit getrennten Abhol-/Zustelladressen und zugeordneten Lade-/Entladezeiten. Adressen werden zeilenweise, Wochentage hervorgehoben ausgegeben. Die übrige Mailvorlage bleibt erhalten; ohne diesen Platzhalter wird keine Zusammenfassung ergänzt. Für diese Darstellung `app/Services/SpotPriceRequestRenderer.php` und `app/Views/offers/price-request-mail-summary.php` gemeinsam bereitstellen. Bestehende Vorlagen müssen nicht neu gespeichert werden; bereits versendete Mails bleiben unverändert.

Beim Anlegen und Bearbeiten wählt die anfragende Person unter **Gewünschte Preisart** verpflichtend **Positionspreise** oder **Gesamtpreis**. Die Auswahl steht in der Detailansicht und der Anfragemail. Bei älteren Anfragen ohne Vorgabe erscheint „Noch nicht festgelegt“; beim nächsten Bearbeiten muss die Auswahl nachgeholt werden.

Unter **Meine Antwort** wird die gewünschte Preisart vorbelegt. Innendienst bzw. Disponent kann die Preisart der eigenen Antwort ändern. Einzelpreise je Teilladung-/Stückgut-Position bzw. Komplettladung-Relation werden mit der jeweiligen Anzahl multipliziert und summiert. Bei **Gesamtpreis** bleibt das Gesamtpreisfeld immer direkt bearbeitbar. Seine Eingabe verteilt den Preis nach Anzahl auf die internen Positionsfelder. Änderungen an Positionspreisen berechnen umgekehrt die Summe neu. Beim Speichern ist ein ausdrücklich eingegebener Gesamtpreis maßgeblich. Der Zähler zeigt, wie viele Positionen bepreist sind. Verschiedene Währungen werden nicht addiert. Unvollständige Positionsantworten können als „Offen“ gespeichert werden; für „Preis abgegeben“ müssen alle Positionen bepreist sein.

Die persönliche Preisart und die Positionspreise liegen im bestehenden Antwort-Snapshot `spot_price_request_dispatchers.response_data_json`; `response_price` enthält die Summe. Andere Empfängerantworten und die gemeinsamen Transportdaten bleiben erhalten. Eine Gesamtpreisantwort zeigt in der Antwortübersicht nur die Summe; bei Positionspreisen werden die einzelnen Preise aufgeführt. In **Preisanfrage laden** kann unter **Preisantwort übernehmen** eine aktuelle abgegebene Antwort gezielt ausgewählt werden; „Nur gemeinsame Anfragedaten“ erhält die bisherige Übernahme. Ablehnungen, Entwürfe und Antworten zu inzwischen geänderten Transportdaten werden nicht angeboten und auch serverseitig abgewiesen.

Eine übernommene **Gesamtpreisantwort** verknüpft alle ihre Positionen und Relationen als Gesamtleistung. PDF und Angebotstext zeigen dafür nur einen Gesamtpreis und den Hinweis, dass keine Einzelbeauftragung möglich ist. Interne Positionspreise und Teilpreise einzelner Relationen erscheinen auch bei aktivierten PDF-Preisoptionen nicht. Normale Positionsantworten und andere Angebotsrelationen behalten ihre bestehende Preisdarstellung. Die Zuordnung bleibt beim erneuten Speichern des Bausteins erhalten; Änderungen an internen Preisen oder Mengen ändern die Summe der Gesamtleistung.

Bereitstellung: `SpotPriceResponseService`, `SpotPriceOfferTransferService`, `SpotPricePackageService`, Anfrage-/Such-/SPOT-Services und Renderer sowie die zugehörigen Views und `price-request-response.js` (Cacheversion 2) gemeinsam ausrollen. Keine Datenbankmigration: Zuordnung als `price_package` in den vorhandenen SPOT-Zeilen. Bereits übernommene Angebote und archivierte PDFs werden nicht rückwirkend verändert; bestehende Angebote bei Bedarf erneut aus der ausgewählten Antwort übernehmen und Doppelpositionen vermeiden.

Beim Auswählen einer Kunden-Hauptadresse, Niederlassungs- oder Projektadresse als Lade-/Entladeadresse erscheinen hinterlegte Wochenzeiten und ergänzende Ladehinweise direkt unter der Adresse. Die Textfelder **Ladezeiten (optional)** und **Entladezeiten (optional)** sind auch ohne hinterlegte Angaben sichtbar und können beim Erstellen oder Bearbeiten manuell ausgefüllt werden, z. B. `Montag: 06:00–13:00 Uhr`, möglichst ein Wochentag je Zeile. Mehrere Zeitfenster und freie Hinweise sind möglich; unbekannte Zeiten bleiben leer. Vorhandene Angaben sind vorbelegt und bearbeitbar.

Die Angaben werden als `loading_schedule_hint` je Stopp im Anfrage-Snapshot gespeichert und in Detailansicht und Anfragemail ausgegeben. Manuelle Eingaben verändern keine Kundenstammdaten. Spätere Stammdatenänderungen verändern den gespeicherten Hinweis nicht rückwirkend. Erneute Adressauswahl aktualisiert ihn; manuelle Änderungen an den Adressfeldern oder das Entfernen der Adresse löschen den bisherigen Hinweis, damit keine fremden Zeiten an einer geänderten Adresse verbleiben. Die Zeiten daher nach der Adresse erfassen.

In den Transportdetails stehen Abhol- und Zustellstellen in separaten Adressblöcken: Firmenname, Straße, PLZ/Ort und ausgeschriebenes Land. Darunter erscheinen Lade- bzw. Entladezeiten mit einer Zeile je hinterlegtem Wochentag und den zugehörigen Zeitfenstern. Bei nebeneinanderstehenden Blöcken beginnen beide Zeitbereiche auf gleicher Höhe, auch bei unterschiedlich langen Adressen und weiteren Stopps. Freie Hinweise bleiben erhalten; nicht angegebene Wochentage werden nicht ergänzt. Mehrere Stopps sind nummeriert. Ohne Zeitangaben erscheint dort „Keine Zeiten hinterlegt.“, ohne Adresse „Keine Adresse angegeben.“. Auf schmalen Ansichten stehen die Blöcke untereinander.

Bereitstellung: geänderte Services, Views und die Assets `price-request-response.js` sowie `price-request-address-hours.js` gemeinsam ausliefern. Für die optionalen Zeiteingaben `app/Views/offers/price-request-address-hours.php`, `public/assets/admin/price-request-address-hours.js` und `app/Services/SpotPriceRequestRenderer.php` gemeinsam aktualisieren; letzterer lädt die neue Script-Version. Für die gegliederte Adressanzeige zusätzlich `app/Views/offers/price-request-stops.php` und `public/assets/admin/admin-pro.css` aktualisieren. Keine Datenbankmigration und keine neue externe Runtime-URL erforderlich. Die Änderungen sind lokal umgesetzt, noch nicht produktiv bereitgestellt.
