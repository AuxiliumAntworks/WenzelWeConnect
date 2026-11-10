# WeCombi-Angebote im eigenen Mandanten – Prüfliste und Konzept (09.11.2026)

Status: Konzept. Paket „Katalogtarife + E1“ lokal geprüft und bereitgestellt (`_manual/wecombi-tarife-firma.md`); keine Produktivänderung durch den Agenten.

## Nutzerentscheidungen 09.11.2026

- WeCombi-Angebote müssen **Angebote des WeCombi-Mandanten** sein. Die Mandantentrennung bleibt erhalten.
- Anlage im **WeCombi-Arbeitsbereich**, nicht mandantenübergreifend im Wenzel-Formular.
- Wechsel für Kolleginnen, die für beide Unternehmen arbeiten: **zwei Tabs, zwei Domains**
  (`weconnect.wenzel-logistics.com` / `weconnect.wecombi-intermodal.com`, je eine Anmeldung).
  Eine gemeinsame Domain ist verworfen, weil Newsletter, öffentliche Links, Portal-Design, Dokumentausgabe und
  Echtheitsprüfung den Mandanten aus der Domain ableiten.
- „Bereich nach Wechsel beibehalten“ ist damit gegenstandslos, denn auf jeder Domain gibt es nur einen Mandanten.
- E1: `WeCombi GmbH` wird dem WeCombi-Mandanten zugeordnet; im Wenzel-Weg entfällt die Auswahl samt Intermodal-Vorauswahl.
- Offen und nicht beauftragt: ein Link „WeCombi öffnen“ / „Wenzel öffnen“ im Kopfzeilen-Menü.

## Produktiver Ausgangsstand (lesend geprüft 09.11.2026)

| Punkt | Stand |
| --- | --- |
| Schalter | `TENANT_OFFER_READS`, `TENANT_OFFER_DELIVERY`, `TENANT_PUBLIC_OFFER_LINKS` nicht gesetzt; `TENANT_WORKSPACE_UI=1`, `TENANT_DESIGN_PARAMETERS=1` |
| Bereichsfreigaben (`tenant_area_releases`) | nur `tenders` für Wenzel, Global Mind und WeCombi; `offers` für niemanden |
| Mandantenweg | `OfferReadMode` greift nur mit Schalter **und** freigegebenem Bereich `offers` des aktuellen Mandanten. Wenzel bleibt ohne eigene Bereichsfreigabe auf dem bisherigen Weg. |
| Arbeitsbereich WeCombi | `access_enabled=1`, Arbeitsbereich freigegeben, Einstiegsdomain `weconnect.wecombi-intermodal.com` |
| Mitglieder WeCombi | Stand 09.11.2026: w.moritz@wecombi-intermodal.com (ohne Mandantenrolle), j.kaltzin@wecombi-intermodal.com (Innendienst). Regel: ein Mandant je Benutzer, getrennte Benutzer je Unternehmen (`_manual/benutzer-ein-mandant.md`). |
| Anbietende Unternehmen | `WeCombi GmbH` (id 2, `WEC`, intermodal, aktiv, 0 Angebote) und `WeCo GmbH` (id 3, inaktiv) gehören dem **Wenzel**-Mandanten |
| Vorlagen | WeCombi besitzt eigene Kopien: 3 PDF-Vorlagen und 6 Mustertexte (Startwerte); 2 Vorlagen sind freigegeben |
| Kataloge | Bausteine, Bausteinvorlagensätze, Leistungen, Strukturregeln und Zonenmodelle sind **gemeinsame Kataloge** für alle Mandanten (`TenantOfferResources::GLOBAL_KINDS`, keine Freigabe nötig; Eigentümereintrag Wenzel nur als Herkunft). Mandantenbezogen sind nur Tarifsätze (43, Wenzel), PDF-Vorlagen, Mustertexte und anbietende Unternehmen. |
| Mail | je 1 Datensatz in `tenant_mail_settings` und `tenant_mail_m365_connections` für WeCombi; Inhalt und Funktion nicht geprüft |
| Angebote | alle 905 Angebote gehören Wenzel; keines hat `WeCombi GmbH` als anbietendes Unternehmen |

## Prüfliste bis zur Freischaltung

1. **Anbietendes Unternehmen:** `WeCombi GmbH` dem WeCombi-Mandanten zuordnen (`tenant_offer_resources`, Art `company`).
   Folge: Im Wenzel-Weg ist WeCombi nicht mehr wählbar. Die Abteilungs-Vorauswahl „Intermodal → WeCombi“ muss dort
   entfallen bzw. darf keinen Fehler auslösen. → Entscheidung E1
2. **Kataloge:** Keine Kopien. Bausteine, Bausteinvorlagensätze, Leistungen, Strukturregeln und Zonenmodelle bleiben
   eine gemeinsame, zentral gepflegte Bibliothek. Firmenspezifisches läuft über Variablen und die eigenen PDF-Vorlagen
   bzw. Mustertexte. Tarifsätze: Beim Import im Angebot werden sie Eigentum von WeCombi (W4). Ob WeCombi zusätzlich
   bestehende Wenzel-Tarifsätze freigegeben bekommt: **Nutzerentscheidung 09.11.2026 – lesend freigeben**
   (`tenant_offer_resource_grants`, Art `tariff`, Mandant WeCombi). Vor der Umsetzung prüfen, dass eine Freigabe im
   Mandantenweg nur Verwendung/Lesen erlaubt und Änderungen an Wenzel-Sätzen weiterhin abgelehnt werden (C5).
   Umfang (Nutzerentscheidung 09.11.2026): alle Wenzel-Katalogtarifsätze, künftige automatisch; ausgenommen die im
   Angebot importierten Einzelsätze (`matrix_key` `offer_import_…`). Produktiv (lesend 09.11.2026) sind von 178
   Tarifsätzen 7 Katalogsätze (Wenzel zugeordnet), 36 Importsätze mit Wenzel-Zuordnung und 135 Importsätze ohne
   Zuordnung – die Freigabe betrifft also 7 Sätze. Offen technisch: automatische Freigabe als Regel (z. B. „Katalog-
   tarife des Altmandanten gelten für alle Mandanten lesend“) statt Einzelgrants, generisch für N Mandanten; ob die
   Regel gilt für **alle weiteren Mandanten** einschließlich Global Mind (Nutzerentscheidung 09.11.2026): allgemeine
   Leseregel im Code (Katalogtarifsätze des Altmandanten, nicht `offer_import_…`), keine Einzelgrants, kein
   mandantenspezifischer Code. Änderungen an diesen Sätzen bleiben dem Altmandanten vorbehalten.
3. **Benutzer:** Kolleginnen als Mitglieder in WeCombi aufnehmen und Rollen bzw. Angebotsrechte im WeCombi-Mandanten
   vergeben. Das geschieht über die Mandantenpflege; wer welche Rolle bekommt, entscheidet der Nutzer. → E3
4. **Nummernkreis:** Prüfen, ob Angebote im WeCombi-Weg den `WEC`-Kreis von `WeCombi GmbH` verwenden und ob der Kreis
   je Unternehmen oder je Mandant läuft (Code-Prüfung offen).
5. **Mail und Versand:** WeCombi-Absender und Microsoft-Verbindung prüfen, Bindung `tenant_mail_configuration_binding`,
   Mailvorlagen mit Wenzel-Texten (Prüfliste „Texte mit Wenzel“), lokaler Ablauftest ohne echten Versand
   (offener Punkt aus C-II-a).
6. **Kundenlinks:** Die Domain `weconnect.wecombi-intermodal.com` dient als Linkdomain; `TENANT_PUBLIC_OFFER_LINKS` und
   ein Portaltest auf dieser Domain sind nötig.
7. **Design:** WeCombi-Profil prüfen (Logo, Portal-Bezeichnung, Webseite/Impressum), außerdem Briefpapier der eigenen
   PDF-Vorlagen.
8. **Microsoft-Login** auf der WeCombi-Domain: Die Redirect-URI ist in Entra einzutragen (Code ist hochgeladen).
9. **Aktivierung:** Sicherung anlegen, Schalter `TENANT_OFFER_READS=1` (wirkt nur für Mandanten mit freigegebenem
   Bereich), `offers` für WeCombi freigeben, danach `TENANT_OFFER_DELIVERY` / `TENANT_PUBLIC_OFFER_LINKS` setzen.
   Jeder Schritt erst nach Zustimmung; Wenzel-Weg vorher/nachher vergleichen.
10. **Abnahme:** Anlage, Kalkulation, PDF, Freigabe, Versand, Kundenlink und Archiv im WeCombi-Mandanten mit
    autorisiertem Testfall; die Wenzel-Liste zeigt keine WeCombi-Angebote.

## Nebenbefund

`TenantDomain::enforceSetupLock()` sperrt `weconnect.global-mind.at` fest im Code. Das widerspricht der Vorgabe
„keine mandantenspezifische Logik“. Für WeCombi hat es keine Wirkung; die Sperre wird bei der Global-Mind-Freischaltung
behandelt.

## Lesende Prüfung Punkte 4–7 (09.11.2026)

| Punkt | Befund (produktiv, lesend) | Offen |
| --- | --- | --- |
| Nummernkreis | `tenant_number_ranges` WeCombi: Angebote `WEC-AN`, Format `{prefix}{yy}-{number:5}`, nächster Wert 1 → erste Nummer `WEC-AN26-00001`; Kooperationen `WEC-KV`. Kein Kundenkreis für WeCombi und Global Mind (Wenzel: `K`). Wenzel: `WEL26-…`. | Präfix-Entscheidung (Pflege in den WeCombi-Nummernkreiseinstellungen, kein Code) |
| Mailversand | `tenant_mail_settings` WeCombi: Absender `weconnect@wenzel-logistics.com`, Name „WeCombi GmbH“, Archiv-BCC Wenzel, Transport `microsoft_graph_system`; **keine** Microsoft-Verbindung (`tenant_mail_m365_connections` leer); **keine** Mailfreigabe (`tenant_mail_releases` nur Global Mind). Testempfänger/Antwortadresse in `tenant_mail_configuration` = Wenzel-Adresse. | Absenderadresse, Archiv-BCC, Microsoft-Verbindung, Mailfreigabe |
| Mailvorlagen | WeCombi-Vorlagen sind die Kopie vom 05.11. und enthalten „Wenzel“. | Texte durch WeCombi anpassen |
| Kundenlinks | Portal-Bezeichnung, Webseite, Impressum im WeCombi-Designprofil nicht gepflegt → Rückfall V5 (nur Mandantenname, keine Links). | Werte pflegen |
| Design/Briefpapier | Designprofil WeCombi vorhanden (eigene Logos, Primärfarbe). Briefpapier nur für Jahresofferte (Vorlage 6); Tagespreisofferte (7) ohne Briefpapier. | Briefpapier Tagespreisofferte |

### Nutzerentscheidungen 09.11.2026 (nach der Prüfung)
- **Angebotsnummern WeCombi: `WEC26-00001`** (Präfix `WEC`, Format `{prefix}{yy}-{number:5}`, wie Wenzel). Pflege in den
  Nummernkreiseinstellungen des WeCombi-Mandanten (`/system/settings/tenant-operations`, Bereich Nummernkreise), kein Code.
- **Versand über persönliche Absender:** Angebotsmails gehen über das persönliche Microsoft-Postfach der versendenden
  WeCombi-Benutzerin (z. B. j.kaltzin@wecombi-intermodal.com). Voraussetzungen: eigene Microsoft-Verbindung des
  WeCombi-Benutzers, Postfachfreigabe für den Mandanten WeCombi (`/system/settings/mail-senders`, ausdrückliche Freigabe je
  Mandant), technische Mailfreigabe WeCombi, Schalter `TENANT_OFFER_DELIVERY`. Ob WeCombi-Adressen über die bestehende
  Microsoft-App erreichbar sind, ist ungeprüft (siehe Microsoft-Login). Das Mandantenpostfach (Absender/Archiv-BCC) bleibt
  Rückfall und ist noch mit Wenzel-Adressen belegt.
- **Befund 09.11.2026 (Microsoft-Login WeCombi):** Der Login auf der WeCombi-Domain funktioniert (`login.microsoft_success` für
  w.moritz@wecombi-intermodal.com, 12:12). WeCombi-Adressen sind über die bestehende Microsoft-App erreichbar. Die Mailkonten-Seite war
  in WeCombi gesperrt. Nutzerentscheidung: Grundfunktion in jedem Mandanten; Paket `_manual/mailkonten-mandanten.md`. Zusätzliche
  Entra-Redirect-URI `https://weconnect.wecombi-intermodal.com/admin/leads/microsoft/callback` nötig.
- **Nutzerentscheidungen 09.11.2026 (Backend-Darstellung):** Weitere Mandanten sehen im Backend ihr Mandantendesign, und gesperrte
  Menüpunkte und Aktionen werden ausgeblendet (`_manual/mandanten-backend-darstellung.md`). Das Mailkonten-Paket ist hochgeladen (hashgleich).
- **Nutzerentscheidung 09.11.2026 (Versandwege):** Kundenmails (PDF/Link) laufen über das beim Versand gewählte persönliche
  oder geteilte Postfach des WeCombi-Benutzers (`TenantOfferPersonalSender`; Voraussetzung: Postfach im eigenen Mailkonto,
  Exchange „Senden als“, Freigabe für WeCombi unter `/system/settings/mail-senders`). **„Intern senden“ bleibt beim
  Systemabsender des Mandanten** (`TenantOfferInternalDelivery` → `TenantMailDelivery::prepare()`); keine Codeänderung.
  Befund (lesend, 09.11.2026): WeCombi hat `access_enabled=1` (technische Mailfreigabe `tenant_mail_releases` daher nicht nötig),
  aber keine Microsoft-Mandantenverbindung (`tenant_mail_m365_connections` leer), Absender `weconnect@wenzel-logistics.com`,
  keine Postfachfreigaben (`tenant_m365_sender_grants` leer), `weconnect@wecombi-intermodal.com` in keinem Mailkonto vorhanden.
  Offen: Mandantenverbindung und Absender WeCombi einrichten, Postfachfreigaben, `TENANT_OFFER_DELIVERY` (Freigabe nötig).
