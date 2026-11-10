# Externes Formular je Mandant – Konzept und Entscheidungen

Stand: 09.11.2026. Nutzerauftrag: „Externes Formular für Mandanten abschalten können in den Einstellungen“.

## Ausgangslage (lesend geprüft am 09.11.2026)

- Öffentliche Routen `/anfrage` und `/request` (`app/Http/routes.php`, `Router::PUBLIC`) → `PublicRequestController::form()` → `PublicRequestService::handle()`.
- Der Ablauf setzt **keinen Mandantenkontext**. Einstellungen (`SettingsReader::offer`) und Mailvorlagen (`TenantMailTemplateStore::read`) fallen dadurch auf den Altmandanten (Wenzel, `mail_template_binding.legacy_tenant_id = 1`) zurück. Interne Empfänger: `PublicRequestSettingsService::internalRecipient()` mit Rückfall bis `angebote@wenzel-logistics.com`.
- Die Mandantenreiter „Externes Formular“ in den Mailvorlagen (WeCombi, GlobalMind) werden deshalb derzeit von keinem Versandweg gelesen.
- Einstiegsdomains produktiv: Wenzel `weconnect.wenzel-logistics.com`, GlobalMind `weconnect.global-mind.at` (Einrichtungssperre, HTTP 503), WeCombi `weconnect.wecombi-intermodal.com`.
- **Risiko:** `https://weconnect.wecombi-intermodal.com/anfrage` liefert HTTP 200 (Abruf 09.11.2026). Laut Code ist das das Wenzel-Formular; Eingänge würden als Wenzel-Lead mit Wenzel-Mails verarbeitet. Produktiv nicht durch Absenden geprüft (keine Testanfragen auf Echtbetrieb).
- Formularseite `app/Views/public-request.php` enthält feste Wenzel-Texte („im Wenzel-System erfasst“, „von Wenzel Logistics korrigiert“) und Wenzel-Gestaltung.
- Weitere Wenzel-Bezüge im Ablauf: Sammelkunde „Öffentliche Anfragen“ (`PublicRequestRepository::inboxCustomerId`) ohne Mandantenbezug, `app_base_url`-Rückfall auf die Wenzel-Domain, Kundenbetreff-Standard „bei Wenzel Logistics“, Logo-Rückfall `customerLogoUrl()`, Akzentfarbe `#82BC21`.

## Entscheidungen (Nutzer, 09.11.2026)

| Nr. | Frage | Entscheidung |
|---|---|---|
| E1 | Wirkung des Schalters | Formular wird **je Mandant betrieben**: eingeschaltet mit Empfängern, Texten und Logos des Mandanten; ausgeschaltet nicht verfügbar. |
| E2 | Ort des Schalters | **Mandantenpflege** (Einstellungen → Mandanten & Rechte → Mandantenpflege), beim jeweiligen Mandanten. Nur zentrale Mandantenadministratoren bzw. Sysadmin. |
| E3 | Startwert | **Wenzel an, alle übrigen und neue Mandanten aus.** |
| E4 | Umfang | **Nur Anfrage/Bestellung** (`/anfrage`, `/request`, inkl. UID-Prüfung). Öffentliche Dokumentbestellung nicht betroffen. |
| E5 | Mandantenzuordnung | Über die **Einstiegsdomain**. Unbekannte oder mehrfach vergebene Domain → nicht verfügbar, **kein Wenzel-Rückfall**. Ein Kundencode muss zum selben Mandanten gehören, sonst ungültig. |
| E6 | Aus-Zustand | Neutrale **Hinweisseite „nicht verfügbar“ mit HTTP 404**, ohne Wenzel-Bezug; gilt auch für POST und UID-Prüfung. |
| E7 | Seitengestaltung | Firmenname des Mandanten statt fester Wenzel-Texte **und zusätzlich Logo und Akzentfarbe** des Mandanten. Designänderung: vor Umsetzung mit Screenshots zur Freigabe vorlegen. Wenzel-Darstellung bleibt unverändert. |

## Arbeitspakete

1. **EF-1 Schalter und Zuordnung:** Migration (Spalte/Tabelle für den Schalter, Startwerte nach E3), Schalter in der Mandantenpflege mit Revision, Berechtigungsprüfung und Audit; Auflösung Domain → Mandant (E5); Hinweisseite (E6). Schließt das WeCombi-Domain-Risiko.
2. **EF-2 Verarbeitung im Mandanten:** Lead mit Mandant aus E5, Sammelkunde je Mandant, Kundencode-Prüfung gegen Mandant, Mails über `TenantMailTemplateStore::within()` mit Mandantenempfängern, -vorlagen, -absender (`TenantSenderPreference`) und -fußzeilen; Lead-Link auf Mandantendomain; kein `angebote@wenzel-logistics.com`-Rückfall für andere Mandanten.
3. **EF-3 Seitengestaltung (E7):** Texte, Logo, Akzentfarbe; Designvorlage zur Freigabe vor Umsetzung.

Bis EF-2 abgeschlossen ist, bleibt der Schalter für andere Mandanten als Wenzel technisch gesperrt bzw. ausgeschaltet, damit kein Mandant mit Wenzel-Verarbeitung „eingeschaltet“ wird. Offene Detailfragen werden pro Paket vor Umsetzung gestellt.
