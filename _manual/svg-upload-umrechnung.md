# SVG-Uploads verweisfrei umrechnen (09.11.2026)

## Anlass

WeCombi, Angebot WEC26-00001: „PDF generieren“ brach mit „PDF-Bilder dürfen keine externen Ressourcen referenzieren.“ ab. Ursache (am Produktivlogo belegt): Das SVG-Kundenlogo von Kunde 15812 (Talke) enthält `clip-path="url(#clip-path)"`, einen internen Verweis.

Nutzerentscheidung 09.11.2026: SVGs müssen umgerechnet werden. Es darf keinerlei Verknüpfung geben, umgerechnet wird beim Upload. Die strenge PDF-Prüfung bleibt unverändert.

## Verhalten

`App\Services\SvgSelfContained` bereinigt das SVG zuerst mit `SvgSanitizer` und rechnet es dann um. Das Ergebnis enthält weder `href`/`src` noch `url(…)` noch `@import`.

- Verlustfrei aufgelöst:
  - `<use>` wird ausgeschrieben.
  - `<a>`: Der Link entfällt, der Inhalt bleibt.
  - Ein Zuschnitt (`clipPath`), der die ganze Zeichenfläche umfasst, ist wirkungslos und entfällt.
  - Unbenutzte Definitionen entfallen.
- Abgelehnt, mit Meldung beim Upload:
  - Farbverläufe, Muster, Filter, Masken
  - echter Zuschnitt
  - eingebettete oder externe Bilder
  - skalierte Symbole

  Abhilfe: die Grafik ohne diese Effekte exportieren oder, wo zulässig, als PNG/JPEG hochladen. Unterschriften müssen SVG sein.
- Upload-Wege:
  - Kundenlogo, Kontaktfoto und Unterschrift (`CustomerContactImageService`)
  - Wenzel-Branding (`DesignSettingsController`)
  - Mandanten-Designmedien (`TenantDesignParameterAssets`)
  - Mandanten-Designlogo (`TenantDesignCatalog`)
- Bereits gespeicherte Dateien werden nicht verändert. Wer eine betroffene Grafik verwenden will, lädt sie neu hoch.

## Bedienhinweis

Das Talke-Logo bei Kunde 15812 mit der Originaldatei neu hochladen. Die umgerechnete Fassung ist im PDF und im Browser pixelgleich mit dem Original (geprüft).

## Prüfung

Siehe `svg-upload-umrechnung-upload.json` (`tests_local`).

## Offen

- Online steht noch die verworfene erste Fassung von `TenantOfferPdfImages.php` (erlaubt `url(#…)`). Hochladen erst nach dem neuen Logo-Upload, siehe Reihenfolge im Manifest.
- Die Anzahl weiterer gespeicherter SVGs mit Verweisen ist unbekannt.
- Branding-Upload: Bei Ablehnung erscheint weiterhin die bisherige allgemeine Fehlermeldung.

Sicherung: `../WeConnect-Sicherungen/20261109-svg-upload-umrechnung/`.
