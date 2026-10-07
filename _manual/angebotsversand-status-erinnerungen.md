# Angebote: Versandstatus, erste Versanddaten und Erinnerungsplanung

Stand 06.10.2026: lokal isoliert geprüft und als abgegrenztes Paket zum Nutzerupload bereitgestellt. Keine produktive Aktivierung, kein Upload, keine Produktivdatenänderung und keine echte Nachricht durch den Agenten. Die bestehenden Ansichten, PDFs, Layouts und fachlichen Versandbedingungen bleiben erhalten.

## Umfang

Der zusammengesetzte Kunden-PDF-Versand und seine ausdrücklich bestätigte Versandklärung verwenden den bestehenden `OfferDeliveryStatusService` mit explizitem Mandanten. Wie auf dem abgeglichenen Server bleibt `accepted` erhalten. `sent_at` und `delivered_at` werden nur ergänzt, wenn sie fehlen. Die vorhandene Erinnerungsplanung verwendet die Einstellungen des Angebotsmandanten, auch wenn im Aufrufer ein anderer Arbeitskontext gesetzt ist. Deaktivierte Erinnerungen und null Tage folgen unverändert dem bestehenden Dienst. Ein erneuter, eigener Versandauftrag plant wie bisher neu; ein Replay desselben Auftrags tut das nicht.

Der bisherige Aufruf mit drei Argumenten bleibt unverändert verwendbar, einschließlich älterem Schema ohne `delivered_at`. Ohne aktive Mandanten-Mailkonfiguration darf nur der belegte primäre Bestandsmandant die bisherigen globalen Werte verwenden; andere Mandanten erhalten keinen Wenzel-Fallback. Es werden Termine gespeichert, keine Erinnerungsnachrichten ausgelöst und keine Jobs installiert. Die vorhandenen Reminder-Worker sind dadurch nicht produktiv abgenommen.

## PDF-Bindung bei Terminänderungen

Der neue Wiederholversandtest zeigte: Die ursprüngliche Inhaltsprüfung zählt auch Zustell- und Erinnerungsfelder zum Hash. Nach dem ersten Versand konnte deshalb ein unverändertes PDF beim zweiten Versand abgewiesen werden.

`TenantOfferDeliveredState` legt vor dem Transport innerhalb der bereits gesperrten Versandvorbereitung einen zusätzlichen Prüfnachweis an – ausschließlich, wenn die bestehende PDF-Bindung exakt zum aktuellen Angebotsinhalt passt. Die Versandklärung kann denselben Nachweis nur bei noch exakt gültiger Bindung ergänzen. Im Workflow-Audit werden Version, ursprünglicher Hash und ein zusätzlicher Hash ohne genau neun Zustell-/Erinnerungsfelder gespeichert. Keine Mailtexte, Fehlertexte, Zugangsdaten oder PDF-Inhalte werden dafür kopiert. Vorhandene Dokument-IDs, ursprüngliche Hashes, Freigaben und Archivdateien werden nicht umgeschrieben.

Bei späterer Prüfung bleiben alle anderen Angebots- und Kalkulationsdaten Bestandteil der Bindung. Nur der zu Mandant, Angebot und ursprünglichem Hash passende Nachweis erlaubt die bereits belegten technischen Abweichungen. Ohne Nachweis, bei unlesbarem Nachweis, anderem Mandanten/Angebot oder geänderten Inhalten gibt es keine Freigabe. Änderungen während des Transports werden nicht nachträglich als freigegebener Inhalt legitimiert. Vorhandene Formular-Fingerprints, frische Rechteprüfung und PDF-Dateiintegrität bleiben zusätzlich wirksam.

Die gemeinsame Prüfung wird auch bei Freigabe, Bestandsübergang/-inventar und bestehendem Linkversand verwendet, damit diese dieselbe Bindung bewerten. Alte Hashes bleiben zunächst exakt geprüft; es erfolgt keine pauschale historische Neuberechnung. Diese Kompatibilitätsprüfung ändert keine Versand-, Freigabe- oder Portalberechtigung.

## Prüfung und Grenzen

- 48 native MariaDB-Vergleiche mit einer aus dem aktuellen Serverstand kopierten Referenzklasse: vier Statuswerte, vier Kombinationen erster Versand-/Zustelldaten, aktive/deaktivierte Erinnerungen und null Tage. Gespeicherte Zustandswerte identisch.
- Abweichende Einstellungen im fremden Mandanten/Arbeitskontext, falscher Mandant, ungültige IDs, inaktive Mandantenkonfiguration sowie bisherige Drei-Argument-API und älteres Schema geprüft.
- Tatsächlicher zusammengesetzter Versanddienst mit synthetischem PDF und Speichertransport: Erinnerungstermine, Replay ohne weitere Wirkung, neuer Versandauftrag, unveränderte historische Bindung, angenommener Status, bestätigte Versandklärung und anschließender neuer Versand.
- Echte Inhaltsänderungen, fehlender/fehlerhafter/fremder Prüfnachweis und während des Transports über eine zweite Verbindung gespeicherte Änderung werden nicht als gültiger PDF-Inhalt übernommen.
- Vollständige native Angebots-/Mailregressionskette einschließlich Formular, Transportgrenze, Archiv, Historie, Mandanten-/Rechteentzug, persönlichem Absender und Sysadmin. Historische Freigabeinventarisierung separat auch ohne neue Nachweistabelle geprüft. Bestehende Reminder-, Freigabe- und Mailcontrollerregressionen erfolgreich.
- PHP-Syntax am endgültigen Paket geprüft. Keine View-, CSS-, JavaScript- oder PDF-Rendereränderung; keine neue visuelle Abnahme in diesem Backendpaket. Zielsystem, echte Zustellung und Reminder-Worker bleiben offen.

Nachweise: `/private/tmp/weconnect-delivered-state-jkfdcwsy/evidence/`, insbesondere `native-final.log` und `server-comparison-final.json`. Serverquellen vor Umsetzung und vor Übergabe ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung verglichen. Wissensgraph war nicht erreichbar; gezielte Dateilesung verwendet.

## Upload und Rückweg

Neun Laufzeitdateien als zusammengehöriges Delta; genaue Hashes und Abhängigkeiten in `angebotsversand-backend-upload.json`:

1. `app/Tenancy/TenantOfferDeliveredState.php` (neu, zuerst)
2. `app/Services/OfferDeliveryStatusService.php`
3. `app/Tenancy/TenantOfferCustomerPackage.php`
4. `app/Tenancy/TenantOfferDispatchGuard.php`
5. `app/Tenancy/TenantOfferApprovalWorkflow.php`
6. `app/Tenancy/TenantOfferLegacyApprovalTransition.php`
7. `app/Tenancy/TenantOfferApprovalTransitionInventory.php`
8. `app/Tenancy/TenantOfferPublicLinkDelivery.php`
9. `app/Tenancy/TenantOfferDelivery.php`

Der Nutzer startet den Upload. Keine neue Migration in diesem Delta; das kumulative Paket verlangt weiterhin die bereits dokumentierte Migration 393. Keine Änderung an `.env`, Betriebsfreigaben oder Jobs. Vor Upload geänderte Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Keine produktive Aktivierung des lokalen Angebotsmodus.

Vor Aktivierung lassen sich die acht geänderten Laufzeitdateien gemeinsam auf die gesicherte Basis zurücknehmen; die unbenutzte neue Klasse kann verbleiben. Keine Datenbankrücksicherung und keine Löschung von Versand-/Freigabe-/Prüfnachweisen. Nach tatsächlicher Nutzung würde ein alter Prüfer neue Nachweise nicht verstehen; deshalb ist ein späterer Rückweg ein kompatibler Codefix, kein unkontrolliertes Zurückspielen alter Prüflogik.

## Weiterhin offen – OP-008

Status-/Datums- und Terminparität sind lokal nachgewiesen. Vor produktiver Angebotsumschaltung fehlen weiterhin:

- Sichtbares Lead-Ereignis mit tatsächlichem Mailbetreff sowie Kundenaktivitäts- und Kalenderfolgen entsprechend dem Bestand.
- **Backend inzwischen lokal geprüft, produktive Abnahme offen:** Getrennte Behandlung bestätigter Transportübergabe und anschließendem Archiv-/Datenbank-/Folgefehler; siehe `angebotsversand-nachbereitung.md`. Ursprünglicher Befund: Der neue Versandpfad kann hier weiterhin `uncertain` melden; keine automatische Wiederholung vorsehen.
- Vollständige produktive Angebotsdetailansicht/Rückmeldungen, echte Browser-/Editor-/POST-Kette und Übergang offener Formulare.
- Autorisierter echter Zustell-/Archivnachweis, Kontakt-Workeranbindung, Umgang mit unklaren Kontaktinformationen sowie vollständiger Link-/Internversand gemäß bisherigen Unterlagen.

Als Nächstes die bestätigte Zustellung von Folgefehlern trennen und Lead-/Kalenderfolgen gegen den vorhandenen Ablauf vervollständigen. Abschlusskriterium bleibt der belegte, unveränderte Ablauf im Zielsystem; dieses Backendpaket ist keine Aktivierungsfreigabe.
