# Wenzel-Umschaltung – Vorbereitung (Bestandsaufnahme 26.11.2026)

Ziel: Die Bereiche „Kunden“ und „Angebote“ für den Bestandsmandanten Wenzel freischalten, damit Wenzel denselben
Mandantenweg wie GlobalMind und WeCombi nutzt. Voraussetzung: Die Kundenansichten sind vollständig ausgebaut
(Teilpakete 1–6, Newsletter, Lead-Kartenzuordnung).

## 1. Rechte: globale Rollen gegen Wenzel-Mandantenrollen (live, lesend)

- 28 aktive Wenzel-Mitglieder; alle haben mindestens eine Mandantenrolle.
- Kombinationen global → Mandant:
  - 14× Disponent → Disponent
  - 3× Innendienst → Innendienst
  - 3× Superadmin → Administrator
  - 1× Disponent+Kundenbetreuer+Superadmin → Administrator
  - 1× Disponent+Innendienst → Innendienst
  - 1× Disponent+Superadmin → Administrator
  - 1× Kundenbetreuer → Kundenbetreuer
  - 1× Sysadmin → Administrator
  - **1× Superadmin+Lesender Zugriff → nur Lesender Zugriff** (Verlust)
  - **1× Disponent+Kundenbetreuer → Administrator** (Gewinn)
  - **1× ohne globale Rolle → Disponent** (Gewinn)
- Wesentliche Rechteunterschiede der Rollen:
  - **Disponent:**
    - global: Kunden bearbeiten; Angebote bearbeiten, kalkulieren, löschen, Mail, Senden, Portal.
    - Mandant: Kunden nur lesen; Angebote nicht anlegen, kein Status ändern, kein PDF-Versand, kein Kundenlink, kein Duplizieren, keine Version.
  - **Kundenbetreuer:** global Papierkorb; im Mandanten kein Verschieben in den Papierkorb.
  - **Umsätze:** global haben Admin, Innendienst und Superadmin `revenue.view`. Im Mandanten ist der Bereich „Umsätze“ nicht freigeschaltet und keine Rolle hat ein Recht.
  - **Ausschreibungen:** Der Disponent hat global nur `tenders.view`, im Mandanten Stufe 3 (bearbeiten).
- Technisch sind mehrere Mandantenrollen je Benutzer möglich (Primärschlüssel user/tenant/role).

## 2. Nummernkreise (live, lesend)

| Zähler | bisheriger Weg (`legacy`) | Wenzel-Mandant (`tenant:1`) |
| --- | --- | --- |
| Angebote 2026 | nächste 1037 (WEL26-01036 vergeben) | nächste 608 |
| Kooperationen 2026 | nächste 5 | nächste 3 |

Würde ohne Angleichung umgeschaltet, vergäbe der Mandantenweg bereits verwendete Nummern. Die Angleichung muss
unmittelbar vor der Freischaltung erfolgen, weil der bisherige Zähler bis dahin weiterläuft.

## 3. Weitere Punkte für die Angebots-Umschaltung (aus dem Code, offen)

- `TenantOfferPdfSettings`: Der Wenzel-Zweig liest `offer_settings`. Die Umstellung braucht einen PDF-Vorher/Nachher-Vergleich.
- KV-Einleitung: Zustand `wenzel_pending`.
- Aufhebung der Sperre `LEGACY_OWNER_PENDING` für `customers` und `offers`.
- Übernahmeprüfung der Wenzel-Angebote (Mandanten-ID, Ressourcen).

## Nutzerentscheidungen 26.11.2026

- **W1 – Rollenrechte:** „Niemand verliert etwas“. Die Wenzel-Mandantenrollen werden per Migration so ergänzt, dass jede heutige globale Berechtigung erhalten bleibt. Zusätzliche Mandantenrechte bleiben unverändert. Die Abgleichsliste wird vor der Umsetzung vorgelegt.
- **W2 – Abweichende Benutzer:** Ich lege die Liste mit Namen vor; der Nutzer entscheidet je Person.
- **W3 – Nummernkreis:** Die Angleichung erfolgt mit der Umschaltung. Die Freischaltungs-Migration setzt die Mandantenzähler (Grundzähler und Jahreszähler) unmittelbar vor der Freigabe auf den höheren Wert beider Zähler.
- **W4 – Reihenfolge:** Erst Kunden (mit Vorher/Nachher-Vergleich der Wenzel-Kundenseiten), dann Angebote in einem eigenen Paket (PDF-Vergleich, KV-Einleitung, Nummernkreis).
- **W2 entschieden (26.11.2026):**
  - Andreas Maurel (ID 19): Mandantenrolle „Administrator“ statt „Lesender Zugriff“.
  - Klaus Kurzmann (ID 21): „Administrator“ bleibt.
  - Katalin Ambrus (ID 35): „Disponent“ bleibt.
  - Umsetzung in der Migration der Kunden-Umschaltung; vorherige Zuordnung sichern.

## Abgleichsliste W1 (berechnet 26.11.2026 aus Live-Daten, zur Freigabe)

Methode:
- Für jede Mandantenaktion ist belegt, welche globale Berechtigung den gleichen Vorgang im bisherigen Weg schützt (Fundstellen im Code, Recherche 26.11.2026).
- Superadmin und Sysadmin zählen mit allen Rechten.
- Fehlt einem Benutzer eine so ableitbare Aktion oder die nötige Datenstufe, wird sie seiner Mandantenrolle ergänzt.
- W2 ist berücksichtigt (Maurel → Administrator).
- Globale Rechte ohne Prüfstelle im Code (`offers.calculate`, `offers.delete`, `offers.send`, `offers.portal`, `offers.mail_settings`, `offers.price_adjustments`, `customers.notes`) sperren heute nichts und ergeben keine Aktion.

```
== admin | Stufen anheben: {'customers': 3, 'revenue': 2}
   + address_map.delete (8 Benutzer)
   + address_map.pdf (8 Benutzer)
   + address_map.save (8 Benutzer)
   + address_map.use (8 Benutzer)
== sales_internal | Stufen anheben: {'customers': 3, 'revenue': 2}
   + address_map.delete (4 Benutzer)
   + address_map.pdf (4 Benutzer)
   + address_map.save (4 Benutzer)
   + address_map.use (4 Benutzer)
   + customers.delete (4 Benutzer)
   + offers.analytics.export (4 Benutzer)
   + offers.cooperation.delete (4 Benutzer)
   + offers.price_requests.respond (4 Benutzer)
   + offers.sales_defaults.apply (4 Benutzer)
   + offers.sent_edit.unlock (4 Benutzer)
   + offers.trash.restore (4 Benutzer)
== sales_external | Stufen anheben: {'customers': 3}
   + address_map.delete (1 Benutzer)
   + address_map.pdf (1 Benutzer)
   + address_map.save (1 Benutzer)
   + address_map.use (1 Benutzer)
   + customers.delete (1 Benutzer)
   + offers.cooperation.create (1 Benutzer)
   + offers.cooperation.delete (1 Benutzer)
   + offers.documents.remove (1 Benutzer)
   + offers.price_requests.respond (1 Benutzer)
   + offers.sales_defaults.apply (1 Benutzer)
   + offers.sent_edit.unlock (1 Benutzer)
   + offers.trash.move (1 Benutzer)
   + offers.trash.restore (1 Benutzer)
   + offers.trash.view (1 Benutzer)
== disponent | Stufen anheben: {'customers': 3}
   + address_map.delete (14 Benutzer)
   + address_map.pdf (14 Benutzer)
   + address_map.save (14 Benutzer)
   + address_map.use (14 Benutzer)
   + customers.addresses.edit (14 Benutzer)
   + customers.contacts.edit (14 Benutzer)
   + customers.create (14 Benutzer)
   + customers.delete (14 Benutzer)
   + customers.edit (14 Benutzer)
   + customers.master.edit (14 Benutzer)
   + offers.approval.approve (14 Benutzer)
   + offers.approval.reject (14 Benutzer)
   + offers.approval.request (14 Benutzer)
   + offers.approval.view (14 Benutzer)
   + offers.archives.download (14 Benutzer)
   + offers.archives.view (14 Benutzer)
   + offers.cooperation.create (14 Benutzer)
   + offers.cooperation.delete (14 Benutzer)
   + offers.cooperation.open (14 Benutzer)
   + offers.create (14 Benutzer)
   + offers.customer_link.open (14 Benutzer)
   + offers.customer_note.view (14 Benutzer)
   + offers.documents.remove (14 Benutzer)
   + offers.download_log.view (14 Benutzer)
   + offers.duplicate (14 Benutzer)
   + offers.link.send (14 Benutzer)
   + offers.logistics.reuse (14 Benutzer)
   + offers.notes.create (14 Benutzer)
   + offers.operational_data.edit (14 Benutzer)
   + offers.pdf.download (14 Benutzer)
   + offers.pdf.send (14 Benutzer)
   + offers.price_requests.create (14 Benutzer)
   + offers.sales_defaults.apply (14 Benutzer)
   + offers.sent_edit.unlock (14 Benutzer)
   + offers.source_mail.attach (14 Benutzer)
   + offers.status.change (14 Benutzer)
   + offers.version.create (14 Benutzer)
== viewer | Stufen anheben: –
```

## Nutzerentscheidungen zur Kunden-Umschaltung (26.11.2026)

- **W1 freigegeben – ohne `action.customers.delete`:** Die Liste oben wird per Migration ergänzt, aber `customers.delete` nicht. Diese Aktion sperrt im Code nur das Löschen von Ansprechpartnern (`CustomerContactController.php:521`) und Adressen (`CustomerAddressController.php:15`). Bewusste Einschränkung nach Hinweis: Im Wenzel-Mandantenweg löschen nur noch Administratoren Ansprechpartner und Adressen. Innendienst, Kundenbetreuer und Disponenten (19 Benutzer) können das heute mit `customers.edit` und verlieren es.
- **W5 – Formularhinweis:** „Kunde und Mandantenbeziehung …“ erscheint auch für Wenzel. Die sichtbare Änderung ist freigegeben.
- **W6 – Umsätze:** Der Bereich „Umsätze“ wird gemeinsam mit „Kunden“ für Wenzel freigeschaltet (Rollen-Stufe aus der Liste).
- **W7 – Altkarten:** Die 2 Adresskarten ohne Mandanten-ID werden per Migration dem Bestandsmandanten zugeordnet; vorher gesichert.
- **Vorher/Nachher lokal (26.11.2026):**
  - Kundenliste, Ansprechpartner, Adressen, Leads, Finanzdaten und Beziehungen sind gleich.
  - Unterschiede: der Hinweis (W5), der Umsatz-Reiter (W6) und Datensätze ohne Mandanten-ID (live nur die 2 Karten, W7).

## Umsetzungsstand

- 26.11.2026: Paket Kunden bereitgestellt (`_manual/wenzel-umschaltung-kunden.md`).
- Zusätzlich nötig und umgesetzt: die Rückrichtung des Kundenspiegels (aus B8).
- Offen: Paket Angebote (W3 Nummernkreis, PDF-Einstellungen, KV-Einleitung, Sperre `offers`).
- 26.11.2026 17:19–17:20: Kunden, Leads und Umsätze für Wenzel freigeschaltet (Nutzer). Live geprüft: Spiegel gleich, Richtlinien an.

## Paket Angebote – Befunde und Entscheidungen (26.11.2026)

- **Live geprüft:**
  - Vorpakete `angebote-c2d-rest` und `wemail-mandanten-preiswartung` sind hochgeladen.
  - Ressourcen: Alle 1.062 Wenzel-Angebote haben ein freigegebenes Unternehmen und eine freigegebene Vorlage. Alle 262 Tarifreferenzen wären im Mandantenweg erlaubt; die 199 nicht zugeordneten Importtarife werden von keinem Wenzel-Angebot verwendet.
  - KV-Einleitung: Der Mandantentext ist inhaltlich gleich dem bisherigen (nur der Editor-Zeitstempel weicht ab).
  - PDF-Einstellungen: Der Wenzel-Zweig in `TenantOfferPdfSettings` liest dieselben `offer_settings`.
  - Angebotsnummer ist global eindeutig.
- **Server-Aufräumen offen:** Die 2 Preiswartungsdateien und die alten Kundenansichten `tenant-offers/-tenders/-leads/-revenue.php` liegen noch auf dem Server.
- **W8 – Prüfweg:** Zuerst ein lokaler Nachbau synthetischer Wenzel-Angebote mit den wichtigsten Bausteinarten und ein Vergleich von Seiten und PDF in beiden Wegen. Danach eine kurze, protokollierte Testfreischaltung live (Angebote nur öffnen und PDF ansehen, danach wieder sperren). Den Zeitpunkt legt der Nutzer fest; die Angebotsliste wird vorher vorgelegt.
- **W9 – Nummernkreis:** Die Angleichung erfolgt in der Freigabe-Aktion selbst. Beim Freischalten von „Angebote“ für den Bestandsmandanten werden Grund- und Jahreszähler in derselben Transaktion auf den höheren Wert gesetzt; das wird im Freigabeprotokoll festgehalten. Bewusste Abweichung von der Migrationsregel (Teil der Geschäftsaktion, Nutzerentscheidung).

### Stand Paket Angebote (26.11.2026, Arbeitskopie, nicht bereitgestellt)

- **Code (lokal geprüft):**
  - `LEGACY_OWNER_PENDING` ist leer.
  - Die Zähler-Angleichung W9 läuft in der Freigabe-Aktion; ausgelagert nach `TenantLegacyNumberAlignment`, mit Test `tenant_legacy_number_alignment_mariadb_test`.
  - Den Freigabetest habe ich an den heutigen Stand angepasst (drei veraltete Erwartungen seit dem Kunden-Paket, eine seit den eigenen Angebotskatalogen).
- **PDF-Parität (W8, lokal):**
  - Die seit Oktober bekannt roten Paritätstests sind wieder lauffähig. Angepasst wurden fünf veraltete Vorab-Prüfungen: Die Einstellungen werden auf die gemeinsamen Werte verglichen, der CSS-Vertrag gegen die Layoutwerte, die Fremdmandantenprüfung auf ihren Kern, die Inhaltsverzeichnis-Überschrift mit CSS-Klasse.
  - Die eigentlichen Paritätsprüfungen sind unverändert.
  - Ergebnis: 32 PDF-Paare (bisheriger Weg gegen Mandantenweg) sind pixelgleich; die Dokument-HTML-Parität besteht für Einstellungen (9 Fälle), Komposit (3 Varianten), Logistik, Karten, Mini-Tabellen, Textfluss, Typografie, Kontaktgruppen, Einleitung und KV.
- **Befund Kundenlinks (blockiert die Freigabe):**
  - `TenantPublicOfferAccess` hat einen Wenzel-Zweig auf `tenant_offer_public_links`. Die Tabelle existiert nur im lokalen Testschema; live gibt es weder die Tabelle noch eine Migration (Konzept C-II-a V4: „wird erst bei der Wenzel-Umschaltung behandelt“).
  - Folge im Mandantenweg: Die Angebots-Detailseite bricht mit 500 ab (lokal reproduziert), Link-Variablen in Mails bleiben leer.
  - Live haben 1.059 Wenzel-Angebote einen aktiven Portal-Token.
  - Neue Angebote erhalten im Mandantenweg keinen Token, sondern befristete Kundenlinks (`tenant_offer_customer_links`).
  - Externe Aufrufe ohne Anmeldung laufen weiter über das bisherige Portal.
- **Weitere fehlende Tabellen (live, Code-Abgleich):**
  - `tenant_offer_comments` und `tenant_offer_comment_audit` hängen am Schalter `TENANT_OFFER_COMMENTS`, der live aus ist.
  - `tenant_lead_write_audit` betrifft nur den alten Lead-Pilot; live läuft der Lead-Weg über `LeadController` (`TENANT_LEAD_WORKFLOWS=1`). Kein Handlungsbedarf für die Umschaltung.
- **Lokale Testinstanz:** Die live gesetzten Schalter `TENANT_OFFER_TRASH`, `TENANT_OPERATION_UI` und `TENANT_PUBLIC_OFFER_LINKS` sind ergänzt.
- **Nutzerentscheidungen 26.11.2026:**
  - **W10:** Alle aktiven Wenzel-Portal-Links werden gebunden (live 1.059, Format geprüft, eindeutig). Umsetzung:
    - Migration 564 legt `tenant_offer_public_links` an und bindet die heute aktiven Tokens.
    - Die Freigabe-Aktion bindet beim Freischalten der Wenzel-Angebote in derselben Transaktion nachträglich entstandene Tokens (wie W9).
    - Ohne Tabelle liefert der Zugriff „kein Link“ statt Fehler 500.
  - **W11:** Neue Wenzel-Angebote nutzen nach der Umschaltung den sicheren, befristeten Kundenlink wie die anderen Mandanten. Kein Sonderweg; sichtbare Änderung für Wenzel ist freigegeben.

### Vorher/Nachher Wenzel-Angebotsseiten (lokal, 26.11.2026, Stand mit Migration 564)

Gleich (Desktop, Text, Knöpfe, Links, Felder):
- Detailseite, PDF-Versand, Link-Versand, Download-Protokoll, Umsatzpotenzial, Preiserhöhung
- Kooperationen, Preisanfragen (Liste und Neu), Bausteine, Bausteinvorlagen, Startseite

Unterschiede (zu klären; *ungeklärt*, ob Testdaten oder echter Ablaufunterschied):
1. **Liste:** im Mandantenweg Mandantenname und Knopf „Papierkorb“; die Symbol-Links zu Betreuer-Anfragen und Nummernkreis fehlen; die Zählung ist nur Wenzel (bisher alle 4 Angebote, auch die von WeCombi).
2. **Bearbeiten/Neu:** Die Felder Abschlusswahrscheinlichkeit, erwarteter Umsatz, Zeitraum (Umsatzpotenzial) und „Inhaber“ fehlen. Die Nummernvorschau zeigt WEL26-01037 statt AN26-00001 (Testwert).
3. **Freigabe:** Die Liste der Freigebenden ist leer („Es sind keine …“).
4. **Intern senden:** andere Maske (Empfängerauswahl statt An/CC/BCC/Reply-To); „Intern senden“ gesperrt.
5. **PDF-Archiv:** Titel „PDF-Archiv“ statt „PDF-Originalstände <Nr>“; Knopf „Aktuelles PDF“ fehlt.
6. **Dokumente:** Hochladen fehlt; die Karte fehlt (Testkarte ohne Mandant, live mit W7 erledigt).
7. **Papierkorb:** 403 „Bitte den passenden Arbeitsmandanten wählen.“ beim direkten Aufruf.
8. **Statistik/Auswertung:** Mandantenweg 0 Angebote, bisheriger Weg 3 (zählt auch WeCombi).
9. **Frachtkosten ohne Angebot:** 403 „Angebot nicht verfügbar“ statt Hinweisseite.
10. **Kundenseite:** Ausschreibung fehlt (Testdaten ohne Mandanten-ID, live alle zugeordnet).
11. **Einstellungen Nummernkreis:** im Mandantenweg erreichbar (bisher 403 für local-admin).

### Klärung der 11 Unterschiede (26.11.2026)

- **Testdaten oder ohne Bedeutung:**
  - 3: Freigebende; live 58 Wenzel-Kontakte, die 7 nicht zugeordneten gehören GM/WeCombi und stehen in keinem Wenzel-Angebot.
  - 7: Papierkorb nur per Direktaufruf ohne `?tenant=`.
  - 9: Die Frachtseite ist nie ohne Angebot verlinkt.
  - 10: Testdaten.
  - 11: lokal fehlender Absender im bisherigen Weg.
- **Korrekt nach Umschaltung:**
  - 8: Liste und Statistik filtern im bisherigen Weg nicht nach Mandant (`OfferListPageService`, `TenantOfferReportScope` nur mit `OfferReadMode`).
  - Wenzel sieht live auch die 27 GM/WeCombi-Angebote. Diese bestehende Lücke entfällt mit der Umschaltung.
- **Im Live-Test bestätigen:** 6 (Hochladen bei Angebotsdokumenten; hängt an den Dokumentrechten, live vorhanden).
- **Nutzerentscheidungen 26.11.2026:**
  - **W12 – Liste:** Wie bisher, für alle Mandanten: Das Menü „Verwalten“ enthält Papierkorb, Einstellungen und Kundenbetreuer-Änderungsanforderungen (je nach Recht). Der Papierkorb-Knopf im Kopf entfällt; die Designänderung für GM/WeCombi ist freigegeben.
  - **W13 – Formular:** „Umsatzplanung“ und „Besitzer“ (Superadmin) werden im Mandanten-Formular nachgebaut, für alle Mandanten. Es gelten die Mandantenrechte für Umsatzpotenzial; als Besitzer sind nur Mitglieder des Mandanten wählbar.
  - **W14 – Intern senden:** Wenzel übernimmt die Mandantenmaske (Empfängerauswahl); freie Adressen, CC/BCC und Antwort-an entfallen.
  - **W15 – PDF-Archiv:** Wie bisher, für alle Mandanten: Titel „PDF-Originalstände <Nummer>“ und Knopf „Aktuelles PDF“ (mit Recht „PDF öffnen“).
- 26.11.2026: Paket Angebote bereitgestellt (`_manual/wenzel-umschaltung-angebote.md`, 13 Dateien, Migration 564). W12, W13 und W15 sind umgesetzt; der Live-Test (W8) ist vorbereitet.
