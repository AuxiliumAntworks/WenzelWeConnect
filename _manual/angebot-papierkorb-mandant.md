# Angebot „In den Papierkorb“ im Mandantenpfad (25.11.2026)

**Fehler:** Bei WeCombi-Angeboten meldete „Verwaltung → In den Papierkorb“ „Nicht unterstützte Formularfelder.“

**Ursache (festgestellt):** Für Mandanten mit freigegebenem Angebotsbereich (Stand 25.11.2026: GlobalMind, WeCombi)
läuft `/system/offers/hide` bzw. `/system/offers/restore` über `TenantOfferTrashController`. Dieser nimmt nur einen
signierten Formularbezug an (`context`, `signature`, optional `reason`). Die Angebotsseite `offers/show.php` sendete
aber die Felder des Wenzel-Wegs (`offer_id`, `return_to`). Das betraf auch „Wiederherstellen“.

**Korrektur:**
- `TenantOfferTrash::showFormFields()` signiert den Formularbezug. Er enthält Angebot, Mandant, Arbeitsbereich, erwarteten Datenstand und `return=show`.
- `TenantOfferFullPageData` übergibt ihn als `$offerTrashFields` an die Angebotsseite.
- `offers/show.php` sendet im Mandantenpfad nur diese Felder. Ohne zulässigen Formularbezug erscheint dort kein Papierkorbbutton mehr, der nur in einen Fehler führen würde. Der Wenzel-Weg ist unverändert. Beschriftung, Rückfrage und Aussehen sind unverändert.
- `TenantOfferTrashController` leitet bei `return=show` wie der Wenzel-Weg weiter: Nach dem Verschieben öffnet sich der Papierkorb des Mandanten, nach dem Wiederherstellen das Angebot.

**Hinweise:** Der Formularbezug ist eine Stunde gültig. Ändert sich das Angebot zwischen Seitenaufruf und Klick, meldet
das Programm „Bitte neu laden“. Das Verhalten entspricht den übrigen signierten Mandantenformularen.

**Entscheidungen 25.11.2026:** Die Korrektur gilt für alle Mandanten. Weitergeleitet wird wie im Wenzel-Weg auf den Papierkorb.

Upload, Tests und Sicherung: `angebot-papierkorb-mandant-upload.json`.
