# Verknüpfte Mandantenkonten (Wechsel-Icon in der Kopfzeile)

Stand 09.11.2026: lokal geprüft, hochgeladen (23 Dateien hashgleich), Migration 492 ausgeführt; **fachliche Abnahme offen** (Verknüpfen, Springen, gemeinsames Abmelden, Microsoft-Kontovorauswahl).
Uploadliste: `verknuepfte-mandantenkonten-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261109-verknuepfte-mandantenkonten/`.
Nachweise: `nachweise/verknuepfte-mandantenkonten-20261109/`.

## Zweck

Jeder Mandant hat eigene Benutzer. Eine Person mit je einem Konto bei mehreren Mandanten, z. B. Justyna Kaltzin bei Wenzel und
WeCombi, soll schnell zwischen den Mandanten wechseln können. Das Icon in der Kopfzeile öffnet das Fenster des anderen Mandanten.
Ist dort noch niemand angemeldet, meldet sie sich mit dem Konto dieses Mandanten an. Danach springt sie per Icon hin und her.

## Nutzerentscheidungen 09.11.2026

| Frage | Entscheidung |
| --- | --- |
| Eigene Domain je Mandant | Ja (produktiv geprüft: Wenzel `weconnect.wenzel-logistics.com`, WeCombi `weconnect.wecombi-intermodal.com`) |
| Wer verknüpft? | Der Benutzer selbst |
| Nachweis des anderen Kontos | Anmeldung auf der Domain des anderen Mandanten und Bestätigung dort (kein fremdes Kennwort auf der eigenen Domain) |
| Konto bei der Anmeldung vorausfüllen | Ja |
| Abmelden | Beendet alle verknüpften Konten |
| Kopfzeile | Das Icon ersetzt das bisherige Mandantenkürzel und zeigt das **Ziel**-Kürzel mit Wechselpfeil (z. B. im Wenzel-Fenster „⇄ WC“) |
| Mehrere Ziele | Genau ein verknüpftes Konto und sonst keine Auswahl: Klick springt direkt. Sonst öffnet sich die bestehende Auswahlliste, oben „Verknüpfte Konten“, darunter die bisherigen Einträge. |
| Verwaltung | Profil (`/system/profile`), Abschnitt „Verknüpfte Mandantenkonten“ |
| Berechtigung | Jeder Benutzer, kein eigenes Recht |

Ohne Verknüpfung bleibt die Kopfzeile unverändert (bisheriges Kürzel bzw. bisherige Auswahl).

## Ablauf

1. **Verknüpfen:** Im Profil den Mandanten wählen und „Verknüpfung starten“. Es entsteht ein einmaliger Code (32 Byte Zufall,
   gespeichert nur als SHA-256), 10 Minuten gültig, an Startkonto, Startmandant und Zielmandant gebunden. Eine kurze Zwischenseite
   leitet auf die Domain des Zielmandanten weiter. Sie ist nötig, weil die Content-Security-Policy `form-action 'self'` die
   Weiterleitung eines Formulars auf eine andere Domain verbietet. Die Policy bleibt unverändert.
2. **Bestätigen:** Auf der Zieldomain normal anmelden (Microsoft bzw. Kennwort, Geräteprüfung/MFA wie bisher). Die Bestätigungsseite
   zeigt beide Konten; „Konten verknüpfen“ speichert die Verknüpfung in einer Transaktion. Dabei werden beide Konten erneut auf
   „aktiv“ geprüft.
3. **Wechseln:** Das Icon öffnet die Einstiegsdomain des anderen Mandanten (`/system/account-links/open`). Mit bestehender Sitzung
   geht es direkt zur Startseite, sonst zur Anmeldung mit vorausgewähltem Konto. Bei Microsoft ist das `login_hint` mit der E-Mail
   des verknüpften Kontos, beim Kennwortformular das ausgefüllte Feld. Der Hinweis steht nur in dieser Wechseladresse, nicht in der
   Adresse der Anmeldeseite.
4. **Fenster:** Ein bereits offenes Fenster des anderen Mandanten wird angesprochen, ohne es neu zu laden; offene Eingaben bleiben
   erhalten. Holt der Browser den Tab nicht sichtbar nach vorn, erscheint der Hinweis „Das Fenster … ist bereits geöffnet“.
5. **Abmelden:** Setzt bei allen verknüpften Konten `users.account_link_logout_at`. Deren Sitzungen, die vorher angemeldet wurden,
   enden beim nächsten Seitenaufruf. Dafür ist keine zusätzliche Abfrage nötig, weil `Auth::user()` die Spalte bereits liest.
   Bei Impersonation/Ansichtswechsel wird nicht weitergegeben.
6. **Lösen:** Im Profil „Lösen“ (mit Rückfrage). In einer Zweiergruppe wird die ganze Verknüpfung aufgelöst.

## Regeln und Schutz

- Die Verknüpfung **gewährt keinen Zugang**. Jedes Konto meldet sich auf seiner Domain selbst an; Rechte, Mandantenmitgliedschaft,
  Geräteprüfung, Kontoaktivität und Sysadmin-Regel gelten unverändert je Konto.
- Je Gruppe höchstens ein Konto je Mandant, ein Konto in höchstens einer Gruppe. Ein Konto aus einer anderen Gruppe muss zuerst
  gelöst werden.
- Gesperrte Konten erscheinen nicht als Wechselziel und können nicht bestätigen.
- Höchstens 10 Verknüpfungsstarts je Konto und Stunde.
- Domains ohne eindeutigen Mandanten (geteilte Domains) erlauben keinen Start.
- Neue Pfade: `POST /system/account-links/start`, `GET|POST /system/account-links/confirm`, `POST /system/account-links/unlink`
  (Login, Grundfunktion in jedem Mandanten wie das Profil) und `GET /system/account-links/open` (öffentlich, leitet nur zur
  Startseite oder Anmeldung weiter).
- Protokoll: `account_link.requested`, `account_link.linked`, `account_link.unlinked`, `account_link.logout_propagated`.
- Fensternamen: Ohne Verknüpfung bleiben `wenzel-weconnect`/`wenzel-wemail` unverändert. Bei verknüpften Konten wird die Domain
  angehängt (z. B. `wenzel-weconnect-weconnect.wecombi-intermodal.com`), damit Haupt- und WeMail-Fenster der Mandanten getrennt bleiben.

### NIS2

Betroffen sind Zugriffsschutz/MFA, Mandantentrennung, sicherheitsrelevante Protokollierung und Sitzungsbeendigung. Umgesetzte
Maßnahmen: Kontonachweis durch vollständige Anmeldung auf der Zieldomain, keine Rechteübertragung, nur gehashte, kurzlebige,
einmalige Codes, Begrenzung der Startversuche, erneute Aktivprüfung in der Schreibtransaktion, Protokollierung, gemeinsames
Abmelden. Diese Code-Maßnahmen begründen keine NIS2-Konformität. Organisatorische Pflichten (Rollen, Meldeprozesse) sind davon
nicht berührt.

## Migration 492

Additiv und wiederholbar: `user_account_link_groups`, `user_account_link_members`, `user_account_link_requests`, Spalte
`users.account_link_logout_at` (NULL, ALGORITHM=INSTANT). Bestandsdaten werden nicht verändert. Ohne Migration ist die Funktion
vollständig unsichtbar (lokal geprüft).

## Performance

Gleicher Projektstand mit und ohne Paket, Testdatenbank mit Produktivschema: normale Seite +2 Abfragen (1 Tabellenprüfung je
Request, 1 Indexabfrage), Profilseite +5. Der Ausführungsplan nutzt Primärschlüssel und Gruppenindex.

## Prüfungen und Grenzen

- Lokal geprüft: siehe `tests_local` in der Uploadliste, Browserprüfung mit 30 Punkten, Screenshots Desktop 1440 px und Mobil 390 px.
- **Offen:** ob der Browser einen bereits offenen Tab sichtbar nach vorn holt (browserabhängig, automatisiert nicht nachweisbar;
  sonst Hinweis). Microsoft-Anmeldung mit Kontohinweis auf der WeCombi-Domain (lokal nicht prüfbar). Produktive Abnahme insgesamt.
- Bei der Übernahme hatten parallele Arbeiten `Layout.php`, `routes.php` und `TenantAreaBoundary.php` bereits geändert. Das Paket
  wurde auf diesen Stand übertragen und dort erneut geprüft. Nur die eigenen Stellen wurden ergänzt.
