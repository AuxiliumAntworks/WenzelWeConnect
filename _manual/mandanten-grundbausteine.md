# Grundbausteine für neue Mandantenangebote (09.11.2026)

## Befund

- Angebot 917 (WeCombi, WEC26-00001) wurde am 09.11.2026 13:45:40 ohne Bausteine angelegt. Die Bausteine kamen erst um 13:46:21 mit „Vorlage einfügen“ hinzu. Für dieses Angebot gibt es keinen Auditeintrag `offer.blocks.initialized`. Alle Wenzel-Angebote seit dem 06.11. (903–916) haben ihn, und ihre Bausteine wurden in derselben Sekunde wie das Angebot angelegt (lesende Produktivprüfung).
- Ursache im Code: `OfferFormSaveService::save()` legte die Grundausstattung nur im Wenzel-Pfad an (`$tenantId===null`). `OfferInitialBlocksService` verlangte zudem den bisherigen Angebotsablauf. Der Test `tenant_offer_creation_template_cases.php` legte fest, dass im Mandantenpfad keine Bausteine entstehen.

## Entscheidung und Umsetzung

- Nutzerentscheidung 09.11.2026: Weitere Mandanten erhalten dieselbe Grundausstattung wie Wenzel.
- `OfferInitialBlocksService::create()` hat einen optionalen Parameter für den Mandanten. Im Mandantenpfad gilt Folgendes:
  - Das Recht wird über `TenantOfferAccess::requireAction(…,'create')` geprüft, vor und nach dem Schreiben in derselben Transaktion. Der Sysadmin-Zugriff läuft über die bestehende gemeinsame Prüfung.
  - Die neuen Bausteininstanzen werden mit `TenantOfferCalculationAccess::validate()` geprüft, so wie beim Einfügen von Bausteinen im Mandantenpfad.
  - Der Auditeintrag `offer.blocks.initialized` enthält zusätzlich `tenant_id`.
- Der Wenzel-Pfad bleibt unverändert.
- Gleiche Fachregel wie bei Wenzel: Fehlt ein Grundbaustein im aktiven Katalog, wird das Angebot nicht angelegt, und die bekannte Meldung erscheint. Die Eingaben bleiben erhalten.
- Bestehende Angebote werden nicht nachträglich befüllt. Keine Migration, keine `.env`-Änderung, keine Änderung an der Oberfläche.

## Performance

Je Neuanlage kommen im Mandantenpfad dieselben Abfragen wie bei Wenzel hinzu: Katalogabfrage, 6 Einfügungen, Kontaktgruppen-Update und Audit. Dazu kommen eine Prüfabfrage für das Angebot, eine für die Instanzen und je Baustein eine Ressourcenprüfung. Das betrifft nur die einmalige Anlage, Listen und Ansichten sind nicht betroffen.

## Stand

Lokal geprüft und im Projektordner bereitgestellt, nicht hochgeladen. Uploadliste: `mandanten-grundbausteine-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261109-mandanten-grundbausteine/`.
