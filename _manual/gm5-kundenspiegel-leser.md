# GM-5 Schritt 2a: Kundenbetreuer aus der Mandantenbeziehung auch für Wenzel (28.11.2026)

**Anlass:** Bestandsaufnahme GM-5 (`_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`, Abschnitt 11). Drei Stellen lasen für Wenzel noch `customers.default_sales_contact_id` bzw. `default_processor_contact_id`, für alle anderen Mandanten dagegen `customer_tenant_relations`.

**Umgestellt (für alle Mandanten gleich):**
- Benachrichtigung „Neues Angebot“, „Neuer Lead“ und „Lead geändert“ an den Kundenbetreuer (`CustomerActivityNotificationService`).
- Ansprechpartner-Suche für Kundendokumente: Vorbelegung von Innendienst und Kundenbetreuer (`TenantCustomerDocumentLookup`).
- „Kundenbetreuer übernehmen“ in der Angebotsliste (`TenantOfferSalesDefaults`).

**Warum unsichtbar für Wenzel** (lesend geprüft am 28.11.2026):
- Alle 3.533 Kunden haben eine Wenzel-Beziehung.
- Kundenbetreuer und Innendienst stimmen in beiden Speichern überein (0 Abweichungen), auch bei den 5 neuen Kunden der letzten 7 Tage.
- Der Spiegel `TenantLegacyCustomerMirror` hält beide Seiten weiter synchron.

**Zurückgestellt:** Die Statusauswertung (Kundenbetreuer-Filter). Dort würde sich für Wenzel die Auswahlliste ändern: bisher alle Wenzel-Kundenbetreuer einschließlich inaktiver, die noch bei Kunden eingetragen sind, künftig nur die freigegebenen Kontakte. Das wird mit den sichtbaren Punkten einzeln entschieden.

**Prüfung lokal:**
- Die drei angepassten Tests verwenden Testdaten wie live (gespiegelte Wenzel-Beziehung) und prüfen, dass die alte Kundenspalte nicht mehr gelesen wird. Gegen den alten Code schlagen sie fehl.
- Regression über 45 Tests mit Kundenbeziehungsbezug: gleich dem Ausgangsstand. 14 Tests waren schon vorher rot.
- `composer check` ist bestanden.

**Upload:** 3 Dateien, keine Migration (`_manual/gm5-kundenspiegel-leser-upload.json`). **Sicherung:** `../WeConnect-Sicherungen/20261128-gm5-kundenspiegel-leser/`. **Status:** hochgeladen (Hash geprüft 28.11.2026).
