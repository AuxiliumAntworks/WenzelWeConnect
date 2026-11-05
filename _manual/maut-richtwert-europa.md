# Maut-Richtwert für Europa – Berechnungsmodell (30.10.2026)

> **Stand 04.11.2026:** Nutzerentscheidung für das eigene Modell (kein externer Anbieter), Lückenregel „vorsichtig hoch“, Reihenfolge BE + NL → AT + DE → Osteuropa → West-/Südeuropa. Erstes Paket (BE + NL) lokal geprüft und bereitgestellt: [mautrechner-be-nl.md](mautrechner-be-nl.md). Der Europa-Benchmark-Zweig ist nicht beauftragt; Länder ohne Tarif bleiben „offen“.

## Befund im aktuellen Projektstand

Das Streckenwerkzeug zerlegt die vorhandene OSRM-Routengeometrie bereits in Länder für 50 Staaten einschließlich Großbritannien und Türkei. Belgien wird zusätzlich in Flandern, Wallonien und Brüssel gegliedert; für Brüssel ist die Straßenart nur dort belastbar, wo eine Straßenkante zugeordnet ist. Der lokale Mautnetzindex enthält bislang eine Teilmenge für Flandern und die Niederlande. Die Tarifimporte enthalten 14 Quellstände für sieben Länder (DE, AT, BE, GB, NL, PL, TR), aber keine vollständige länder- und fahrzeugabhängige Preiswahl. Die aktuelle Route liefert deshalb noch keinen Euro-Betrag. Der Server wurde für dieses Modell nicht geändert.

## Ziel und Ergebnisvertrag

Jede erfolgreiche Route soll eine **kalkulatorische Maut** samt Preisanteilen nach Land und Mautgebiet ausgeben. Ein Richtwert ist ausdrücklich kein OBU- oder Betreiberabrechnungsbetrag. Das Ergebnis enthält pro Anteil: verwendete Kilometer oder Gültigkeitsdauer, Fahrzeugklasse, Tarif und Währung, Tarifzeitraum, Quelle, Rechenweg, Betrag und Qualitätsstufe. Es zeigt außerdem den Abstand zwischen bestätigter Strecke und geschätzter Strecke. Ein unvollständiger Tarif darf nicht still als 0 € gelten.

Die Qualitätsstufen sind `amtliche Strecke + amtlicher Tarif`, `amtlicher Tarif + geschätzte Strecke`, `amtliche Zeit-/Einzelgebühr` und `Europa-Benchmark ohne Landestarif`. Die Summe ist eine **Kalkulationssumme**, sobald ein geschätzter Teil enthalten ist. Ein zusätzliches Unsicherheitsband zeigt, wie stark unklare Straßen und nicht erkannte Sondermaut den Betrag beeinflussen können. Eine interne Mandantenkorrektur (derzeit NL 12,50 €) wird separat und erst nach ausdrücklicher Auswahl des Mandanten dargestellt; sie verändert weder Tarif noch Mautnachweis.

## Zuordnung jeder Routenstrecke

1. Die vorhandene Grenzzerlegung bestimmt Land und belgisches Mautgebiet. Auch eine nicht identifizierte Straße bleibt ihrem geografisch ermittelten Land zugeordnet. Ein nicht zuordenbarer Grenzrest wird gesondert ausgewiesen und nicht dem Nachbarland zugeschlagen.
2. Ein amtlich abgeglichenes gebührenpflichtiges Straßensegment erhält den passenden Tarif. Amtlich belegte Nulltarif-Segmente bleiben 0 €.
3. Für kleine ungeklärte Reste in Flandern und den Niederlanden gilt die bereits umgesetzte interne Regel (insgesamt höchstens 500 m, höchstens 1 % je betroffenem Gebiet und vorhandener Mautanker). Ihre Meter bleiben als Annahme sichtbar.
4. Längere unbekannte Segmente werden zunächst anhand eines **lokal gespeicherten** OSM-Straßenindexes auf Straßenart und Referenz abgeglichen. Dieser Index klassifiziert für die Kalkulation; OSM-Tags allein gelten nicht als amtlicher Mautnachweis. Die Aufnahme erfolgt offline in Kacheln, ohne zusätzliche Online-Anfrage mit Kundenkoordinaten. Der bestehende Router bleibt erhalten.
5. Ist auch die Straßenart nicht ermittelbar, wird bei einem Land mit kilometrierter Lkw-Maut für den Richtwert konservativ die gesamte offene Länderstrecke mit dem passenden amtlichen Standard-Kilometertarif bewertet. Das wird als **Vollkilometeransatz für unbekannte Straßen** benannt; zugleich werden 0 € und dieser Ansatz als Unsicherheitsband **für die allgemeine Kilometermaut** ausgewiesen. Sondermaut kann darüber liegen und bleibt separat offen. Wo Straßenarten bekannt sind, kann das Band anhand des offiziellen Mautnetzes enger werden. Bereits bestätigte Nulltarife werden nie erneut berechnet.

Es gilt die Bilanz je Land: `Straßenkilometer = bestätigte Maut + bestätigter Nulltarif + interne Annahme + sonstiger Rest`. Kein Kilometer wird doppelt berechnet. Die Ländersumme muss zur OSRM-Gesamtlänge innerhalb der dokumentierten Rundungstoleranz passen.

## Preisart je Land

| Amtliches System | Berechnung des Richtwerts | Erforderlicher Nachweis |
|---|---|---|
| Kilometermaut | bewertete Kilometer × fahrzeug- und gebietsbezogener Tarif | Tarifperiode, Achsen/Gewicht/Euro-/CO₂-Klasse und Mautnetz |
| Zeitgebühr/Vignette | günstigstes amtliches Produkt, das den Reisezeitraum abdeckt; keine Multiplikation mit Kilometern | Produktgültigkeit, Fahrzeugklasse, Reisezeitraum, bereits vorhandene Vignette |
| Schranke, Brücke, Tunnel, Konzession | amtliche Einzelgebühr nur bei nachgewiesener Durchfahrt | lokalisierter Übergang, Fahrzeugklasse, Richtung und Tarifperiode |
| Kein allgemeines Lkw-Mautsystem | 0 € allgemeine Straßenmaut; erkannte Einzelgebühren separat | amtlicher Geltungsbereich und Ausnahmen |
| Noch kein importierbarer Landestarif | transparent bezeichneter Europa-Benchmark aus **versionierten amtlichen Kilometertarifen vergleichbarer Systeme**; breites Band und Quellliste | veröffentlichte Benchmark-Version und Umrechnungsdatum |

Der letzte Zweig ist ausschließlich ein Preis-**Ersatzwert** und keine Behauptung über die Rechtslage des Landes. Er wird nicht aus einer beliebigen einzelnen Nachbarrate abgeleitet. Die Benchmark-Berechnung muss pro Fahrzeugprofil und Gebührenart definiert, aus allen dafür geeigneten amtlichen Quellen reproduzierbar und gegen reale Beispielrouten plausibilisiert werden. Bis das geschehen ist, darf dieser Zweig nicht als fertiger Euro-Wert aktiviert werden. Ein reiner Kilometerbenchmark ersetzt keine bekannte Vignette oder Einzelgebühr.

Für Nicht-Euro-Währungen kommt die amtliche Originalwährung in die Länderzeile. Eine Euro-Gesamtsumme verwendet einen separat versionierten amtlichen Wechselkurs zum Kalkulationsdatum; ohne Kurs bleibt die Originalwährung sichtbar und die Euro-Summe unvollständig. Steuerbehandlung wird pro Quelle ausgewiesen, nicht pauschal vereinheitlicht.

## Konkreter nächster Implementierungsschritt

Zuerst die bereits vorhandenen Viapass- und RDW-Tarife für Fahrtdaten im geprüften Zeitraum **28.10.–31.12.2026** mit dem Fahrzeugprofil und dem Streckenergebnis verbinden. Für Flandern gelten Region, zulässige Kombinationsmasse, Euro- und CO₂-Klasse; CO₂-Klasse 5 steht laut Viapass nur für emissionsfreie Fahrzeuge. Für die Niederlande gelten technische Maximalmasse der Kombination, Euro- und CO₂-Klasse; die zeitlich reduzierte Tabelle ab 01.09.2026 darf nicht mit dem Grundtarif addiert werden. Bei fehlenden oder mehrdeutigen Eingaben/Tarifen erscheint der konkrete Grund statt eines erfundenen Preises. Für die Beispielroute von 29.10.2026 mit 30 t, Euro VI und **als zutreffend vorausgesetzter** CO₂-Klasse 5 ergeben die veröffentlichten Tabellen **0,031 €/km Flandern** und **0,028 €/km Niederlande**. 47,102 km und 115,449 km ergeben rechnerisch **1,460162 € + 3,232572 € = 4,692734 €**, als Gesamtrichtwert auf Cent gerundet **4,69 €**. Davon beruhen 0,489 km auf der intern gekennzeichneten Streckenannahme. Diese Rechnung enthält keine gesonderte interne NL-Korrektur und keine Betreiber-/OBU-Zusatzgebühr.

Danach werden die übrigen Länder in versionierten Länderadaptern angebunden. Jeder Adapter definiert Geltungsgebiet, Systemart, Fahrzeugparameter, Zeitraum, Steuern, Währung, Sonderstrecken und offizielle Quellen. Die europaweite Schätzung darf erst als vollständig bezeichnet werden, wenn für **jedes der 50 geografisch unterstützten Länder** entweder ein aktueller Tarifadapter oder ein ausdrücklich gekennzeichneter Benchmark-Zweig existiert und Referenzrouten einschließlich GB/Türkei geprüft sind. Der lokale OSM-Index und die Tarife werden offline aktualisiert; im Request werden nur benötigte Kacheln und Tarifversionen gelesen. Bei fehlenden/defekten Dateien darf kein stiller Nulltarif entstehen.

## Quellen und noch offene Fakten

- [Europäische Kommission: Kilometermaut und zeitbasierte Vignette](https://transport.ec.europa.eu/transport-modes/road/road-charging_en)
- [Viapass: Tariftabelle ab 01.07.2026, Regionen und Steuerbehandlung](https://www.viapass.be/en/rates/)
- [Viapass: CO₂-Klasse 5 nur für emissionsfreie Fahrzeuge](https://www.viapass.be/en/faqs-and-resources/co2-emission-class-calculator/)
- [RDW: Tarife und technische Fahrzeugparameter 2026](https://www.vrachtwagenheffing.nl/dit-gaat-u-betalen)
- [GOV.UK: HGV Levy als zeitbasierte Gebühr für ausländische Lkw](https://www.gov.uk/guidance/how-to-use-the-hgv-levy-service)

Offen sind amtliche Tarife und Netze für die meisten Länder, genaue Sondermaut-/Konzessionsquerungen, erforderliche Zusatzangaben (etwa Zulassungsland und vorhandene Vignette), Wechselkurse und die Kalibrierung eines belastbaren Europa-Benchmarks. Keine allgemeine Euro-Summe darf diese Lücken als amtlich berechnete Maut ausgeben. Vor produktiver Aktivierung sind amtliche Gültigkeit, Routenbeispiele, Berechtigungen, Mandantentrennung, Desktop/Mobil und normale Asset-Neuladung zu prüfen. Diese Datei ist ein **Berechnungsmodell**, keine bereits ausgelieferte Funktion.
