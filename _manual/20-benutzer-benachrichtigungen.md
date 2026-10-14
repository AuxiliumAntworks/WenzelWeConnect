# Persönliche Benachrichtigungen und PDF-Vorbelegung

## Pflege

Unter **Benutzerverwaltung → Benutzer bearbeiten → Benachrichtigungen & Angebots-PDF** lassen sich E-Mail-Arten einzeln ein- und ausschalten. Das separate Formular speichert ausschließlich diese Präferenzen. Allgemeines Speichern der Benutzerstammdaten verändert sie nicht. Neue Benutzer zuerst anlegen, anschließend die Präferenzen pflegen. Benutzer mit `users.manage` dürfen sie administrieren; Sysadmin-Konten bleiben ausschließlich Sysadmins vorbehalten. Die POST-Route `/admin/users/notification-preferences` prüft Berechtigung und CSRF.

Benutzer können dieselben Werte unter **Mein Profil → Persönliche Einstellungen** selbst ändern. Ohne gespeicherte Vorgabe ist **Angebot für meinen Kunden angelegt (zusätzliche Vorabinformation)** ausgeschaltet. Die **Kundenbetreuerinformation nach Kundenversand**, die übrigen Benachrichtigungen und die PDF-Anzeige sind standardmäßig eingeschaltet. Bereits gespeicherte persönliche Werte haben Vorrang. Wer zuvor beide Angebotsmeldungen aktiviert gespeichert hat, schaltet die Vorabinformation hier ausdrücklich aus. Es handelt sich um Filter für bereits vorgesehene Empfänger, nicht um zusätzliche Zugriffsrechte oder eine freie Empfängerauswahl. Globale Mail-/Reminder-Einstellungen gelten weiterhin zusätzlich.

Der ausdrücklich ausgelöste Ablauf **Angebot → Intern senden** ist keine automatische Benachrichtigung und wird daher nicht über diese persönlichen Schalter aktiviert oder deaktiviert. Der Absender wählt genau einen aktiven Benutzer des aktuellen Mandanten, der das Angebots-PDF öffnen darf. Die frühere globale Option „eigene Kopie“ erzeugt in diesem Mandantenweg keine zusätzliche Nachricht; für eine Nachricht an sich selbst den eigenen Benutzer als Empfänger wählen.

Im mandantenbezogenen Angebotsfreigabeablauf gelten die Schalter **Freigabe angefordert** und **Freigabe erteilt** unmittelbar vor jedem Versand. Die Anforderung erreicht nur die ausdrücklich am Angebot gewählten Prüfer, die weiterhin zuständig sind und freigeben oder ablehnen dürfen. Die endgültige Freigabe erreicht den Anforderer und die aktuellen Kundenbetreuerzuordnungen, sofern sie das Angebot noch sehen dürfen. Eine identische E-Mail-Adresse wird je Workflow-Ereignis nur einmal angeschrieben. Abschalten unterdrückt allein die Nachricht; der Freigabeauftrag und die Entscheidung bleiben wirksam.

Im mandantenbezogenen PDF-Kundenversand steuert **Kundenbetreuerinformation nach Kundenversand** (`offer_sent`) die Information der aktuellen Angebots-Kundenbetreuerzuordnungen. Direkt vor dem Transport werden aktive Mitgliedschaft, fortbestehende Zuordnung und `action.offers.view` erneut geprüft. Abschalten unterdrückt nur die interne Nachricht. Der bestätigte Kundenversand, das Versandarchiv, der Auditnachweis und das mandantenbezogene Lead-Ereignis bleiben bestehen. Ein Benutzer erhält keine Information, wenn seine Adresse mit der Kundenempfängeradresse übereinstimmt.

## Mailarten

| Bereich | Einzeln schaltbare Benachrichtigungen |
| --- | --- |
| Eigene Kunden | Angebotsanlage (optional, standardmäßig aus); neuer Lead; geänderter Lead |
| Persönliche Lead-Verantwortung | Neue oder geänderte zugewiesene Leads |
| Angebotsversand | Kundenbetreuerinformation nach Kundenversand; eigene Kopie der Kundenmail |
| Angebotsfreigabe | Freigabe angefordert; Freigabe erteilt |
| Angebotsportal | Kundenreaktionen wie Annahme, Ablehnung und Rückfragen |
| Angebote nachfassen | Kundenbetreuer-Erinnerungen an offene Angebote |
| Ausschreibungen | Erinnerungen/Fristen; Preisanfragen/Informationen; Ergebnisse/Rückmeldungen; Freigabeanforderungen |
| Spot-Preisanfragen | Neue/aktualisierte Preisanfragen; Statusänderungen eigener Anfragen |
| Kundenbetreuer-Zuordnungen | Änderungsanforderungen |
| Verbesserungsvorschläge | Neue Vorschläge für die Systemadministration; eigene Eingangsbestätigung |
| Newsletter | Abschluss-/Statusmeldungen der Versandqueue |
| Öffentliche Anfragen | Interne Eingangsmeldungen |
| Betrieb | Automatische Kontaktdaten-, UID-Prüf- und Importberichte |

Bei einer **Angebotsannahme durch den Kunden** enthält die Benachrichtigung an Innendienst/Kundenbetreuer sowie die bisher vorgesehenen Disponenten einen direkten **Angebots-PDF-Link ohne WeConnect-Anmeldung**. Der Link ist auch in weitergeleiteten Mails nutzbar: Der enthaltene Angebots-Token ermöglicht den Zugriff auf das zugehörige PDF. Der interne Angebotslink bleibt zusätzlich enthalten. Ein deaktivierter öffentlicher Angebotszugang sperrt weiterhin auch den PDF-Link; ein PDF-Aufruf verändert den angenommenen Status nicht. Die bestehenden Benachrichtigungspräferenzen gelten weiterhin.

„Mein Kunde“ bedeutet: Der Standard-Kundenbetreuer des Unternehmens ist mit dem Wenzel-Kontakt des Benutzers verknüpft (`users.wenzel_contact_id`). Fehlt eine explizite Verknüpfung, ist für nicht anderweitig verknüpfte Benutzer eine übereinstimmende E-Mail-Adresse der Rückfall. Benachrichtigungen zu Kundenaktivitäten gehen nur an aktive Benutzer mit gültiger E-Mail und gültigem aktivem Kundenbetreuerkontakt. Die neuen Meldungen umfassen auch eigene Anlagen. Bei Änderungen mit zusätzlicher persönlicher Lead-Verantwortung wird dieselbe Empfängeradresse nicht doppelt angeschrieben. Die beiden Rollen haben unabhängige Schalter: Wer beide Mailarten erhält, kann beide abschalten.

Angebotsanlagen einschließlich Kopien/Versionen sowie manuelle und integrierte Lead-Anlagen werden an ihren Speichergrenzen gemeldet. Leadänderungen umfassen insbesondere Stammdaten, Status, Verlauf/Kommentare, Dokumentlöschung, Mailimport, Mailentwürfe/Versand und aus Outlook übernommene Terminänderungen. Kalender-Synchronisationsmetadaten erzeugen keine eigene Mail. Neue Meldungen werden nach abgeschlossenen Speichervorgängen ausgelöst; laufende Transaktionen werden nicht vorzeitig per Mail bekanntgegeben. Ein Versandfehler macht den gespeicherten Vorgang nicht rückgängig; diese Meldungen besitzen keine separate Wiederholungsqueue.

Einstellungen werden direkt am Versandweg geprüft. Externe Empfänger ohne Benutzerzuordnung behalten ihr bisheriges Verhalten. Mehrere interne Empfänger werden einzeln gefiltert. Unterdrückte Angebots-/Freigabemeldungen werden nicht als erfolgreich versendete Mail protokolliert. Freigaben bleiben ohne E-Mail bearbeitbar. Kundenbetreuer-Änderungsanforderungen bleiben bei deaktivierter Empfängermail mit dem Hinweis **E-Mail vom Empfänger deaktiviert** bestehen. Deaktivierte wiederkehrende Reminder werden nicht als versendet markiert und können nach erneutem Einschalten wieder fällig sein. Newsletter-Abschlussmeldungen werden bei Deaktivierung mit Hinweis abschließend abgearbeitet.

Sicherheitsmails, Einladungen zur Anmeldung, ausdrücklich versendete Kunden-/Kontaktmails, manuelle Antworten auf Verbesserungsvorschläge und Testmails werden nicht durch diese Schalter unterdrückt. Öffentliche Kundenbestätigungen sowie Kunden-Reminder behalten ihre fachlichen Einstellungen. Ausdrücklich erneut angeforderte UID-/Importberichte verwenden den vorhandenen manuellen Versandpfad.

## Darstellung der Angebots-Versandinformation

Die Kundenbetreuerinformation nach dem Kundenversand zeigt im Systemmail-Rahmen den Badge **Neues Angebot**, darunter den **Kundennamen** als Überschrift und die **Angebotsbezeichnung** als separate Zeile. Der E-Mail-Betreff bleibt für Suche und Zuordnung erhalten, wird aber nicht erneut als lange Überschrift ausgegeben. Eine fehlende Bezeichnung erzeugt keine leere Zeile. Bestehende Nachrichtenvorlagen und Versandregeln bleiben erhalten.

Der graue Außenhintergrund entfällt bei allen von WeConnect erzeugten Mailrahmen: Kundenmails (einschließlich „Ihr Link zum Angebot“ und PDF-Versand), internen Benachrichtigungen, Kopien, Formularbestätigungen/-meldungen und Newslettern. Kopf, Inhaltsfläche, Signaturtext, Fußzeile und bewusst hinterlegte Inhaltsblöcke bleiben erhalten. Standardlogos am Ende der Mails verwenden die zentrale Variante **Logo für Mail** aus den Markenmedien; eigene Firmenlogos bleiben erhalten (Details in Kapitel 25). Keine Migration oder Einstellungsänderung erforderlich; die Änderung gilt für neu erzeugte Nachrichten. Bereits versendete Nachrichten werden nicht verändert.

Der bisherige Standardwert `Angebot versendet` für `offer_sales_sent_notice_eyebrow` wird bei dieser Mail als `Neues Angebot` dargestellt; individuell abweichende Badge-Texte bleiben erhalten. Die Änderung benötigt keine Migration. Bei deaktiviertem Systemmail-Rahmen bleibt die konfigurierte Nachricht ohne den neuen Rahmen bestehen. Anlege- und Versandbenachrichtigung bleiben separate, persönlich schaltbare Ereignisse.

## PDF-Vorbelegung

**Meinen Ansprechpartner standardmäßig im Angebots-PDF anzeigen** steuert die anfängliche Sichtbarkeit neu hinzugefügter Ansprechpartner-Zuordnungen. Die Zuordnung als Innendienst/Kundenbetreuer und die vorgesehenen Benachrichtigungsempfänger bleiben bestehen, auch wenn die PDF-Anzeige aus ist. Ausgeblendete Bereichsleiter werden bei der PDF-Erzeugung nicht automatisch erneut ergänzt. Automatisch ergänzte Innendienstkontakte und neue Kundenbetreuerzuordnungen berücksichtigen die Benutzervorgabe ebenfalls. Ohne Benutzervorgabe bleibt die bisherige Anzeige aktiv.

Bestehende Zuordnungen behalten ihre gespeicherte Sichtbarkeit, auch wenn das Angebot erneut gespeichert oder die persönliche Vorgabe später geändert wird. Die PDF-Auswahl im einzelnen Angebot kann weiterhin bewusst geändert werden. Kopien übernehmen vorhandene Zuordnungen; sie ändern bestehende PDFs nicht rückwirkend.

## Betrieb und Auslieferung

Die Einstellungen liegen in der vorhandenen Tabelle `user_preferences` aus Migration **299_user_preferences.sql**. Für die Präferenzen selbst ist keine neue Migration und kein neues Secret erforderlich. Präferenzschlüssel: `notifications.*` und `offers.contact_pdf_visible`. Das allgemeine Präferenzsystem bleibt `UserPreferenceService`; Katalog, Empfängerzuordnung und Auswertung liegen in `UserNotificationPreferenceService`. Der mandantenbezogene Angebotsfreigabeablauf ergänzt mit Migration 057 die dauerhafte Tabelle `tenant_offer_approval_notifications`; der bestätigte Kundenversand ergänzt mit Migration 058 `tenant_offer_sent_notifications`. Beide besitzen getrennte minütliche CLI-Worker aus Kapitel 04.

Alle geänderten Services, Controller, Views und die Routentabelle gemeinsam ausliefern. Die Benachrichtigungen für Verbesserungsvorschläge wurden aus `public/index.php` nach `ImprovementSuggestionNotificationService` verschoben; im Frontcontroller bleiben nur Kompatibilitätsaufrufe. Keine neue Fachlogik im Monolithen oder in Übergangs-Handlern.

Neue Benutzereinstellungen werden als `user.notification_preferences.updated` protokolliert. Erfolgreiche neue Kundenaktivitätsmeldungen verwenden `user.notification.sent`; Versandfehler stehen im bestehenden Fehlerlog. Die vorhandenen Mailprotokolle bleiben für die übrigen Mailarten zuständig.
