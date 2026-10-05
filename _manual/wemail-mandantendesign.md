# WeMail im Design des aktiven Mandanten

Stand: 05.10.2026. Lokal geprüft; Paket im normalen Projektordner für den Nutzerupload bereitgestellt. Noch kein Upload und keine produktive Abnahme.

## Umfang

Die WeMail-Seite `/mail` (einschließlich `/system/wemail` und der bestehenden WeMail-Ansicht des Maileingangs) liest beim Rendern das Design des aktuell berechtigten Arbeitsmandanten. Eigene Werte aus `tenant_design_parameter_profiles` überlagern die gemeinsamen Grundwerte. Normale Mitglieder benötigen zum Anzeigen ihres Designs kein Recht zur Designverwaltung. Die gespeicherte Global-Mind-Primärfarbe wurde lesend mit `#53B89B` bestätigt; separat gespeicherte Button-, Flächen- und Schriftwerte werden beachtet und nicht automatisch neu berechnet oder überschrieben.

Gemeinsame Muster: `TenantDesignParameterContext`, `Layout`, vorhandene `wc-button`-Varianten und Design-Tokens. Die beiden bestehenden WeMail-Styles verwenden diese Markenwerte für Kopf, Akzente, Auswahl, Schrift und Flächen. HTML-Struktur, Navigation, Beschriftungen, Filter und Bedienabläufe bleiben erhalten. An bereits geschriebenen oder angezeigten Mailinhalten wird nichts geändert. Kein zusätzlicher Logo-Platz wird in die Vollbildoberfläche eingefügt; vorhandene gemeinsame Logoausgaben verwenden das Mandantenmedium.

Der Kontext gilt ausschließlich für die Darstellung der WeMail-Eingangsseite. Keine Änderung an Microsoft-Verbindungen, Postfachrechten, Nachrichtenzuordnung, Versand, persönlichen Signaturen oder Mandantenfreigaben. Andere Fachseiten behalten ihren bestehenden Designweg. Ohne aktivierte Design-/Arbeitsbereichsfunktion oder ohne ausgewählten zulässigen Arbeitsmandanten bleibt die bisherige Darstellung verfügbar; diese Designänderung führt keinen zusätzlichen fachlichen Zugangsschritt ein.

Die getrennte Sysadmin-Dashboard-Designvorschau bleibt ein eigener Kontext. Sie wechselt den Arbeitsmandanten nicht und wird mit diesem Paket nicht über die WeMail-Navigation weitergereicht. Der Nutzer hat den aktiven Arbeitsmandanten als Bezug genannt; eine zusätzliche Vorschauübernahme ist nicht entschieden und nicht Voraussetzung dieses Pakets.

## Berechtigungen und Medien

`TenantWorkspace` prüft das aktive Konto, die aktuelle Mitgliedschaft beziehungsweise den gemeinsamen globalen `SysadminAccess`, Domainzugehörigkeit und die bestehende Betriebsfreigabe. Ein aktiver globaler Sysadmin benötigt keine zusätzliche Mitgliedschaft oder Design-Einzelberechtigung. Entzug von Konto-/Rollen-/Mandantenzugriff entfernt den Designkontext beim nächsten Aufruf. Keine Hilfsgrants, Mitgliedschaften oder Betriebsfreigaben werden erzeugt.

Die neue GET-Route `/mail/design-media` besitzt dieselbe deklarative Zugriffsregel `customers.edit` wie WeMail und liest ausschließlich `main_logo`, `main_logo_dark` und `site_favicon` aus dem aktiven Mandantendesign. Die gewünschte Mandanten-ID muss zum erneut geprüften aktuellen Arbeitsmandanten passen. Kein Zugriff auf Briefpapier, Geheimnisse, Historie oder beliebige Hashes; keine Design-Verwaltungsberechtigung wird vergeben. Ein fehlendes dunkles Logo verwendet nur das normale Logo desselben wirksamen Profils. Inhaltsprüfung, Bild-MIME-Prüfung und private No-Store-Antworten bleiben enthalten.

## Upload

Verbindliches Manifest: `wemail-mandantendesign-upload.json`, acht Laufzeitdateien mit Reihenfolge und SHA-256. Alle Dateien liegen an ihren vorgesehenen relativen Pfaden im normalen Projektordner. Nur diese Dateien hochladen; Tests, synthetische Daten und die Arbeitskopie gehören nicht auf den Server. Der Nutzer führt den Upload aus.

Voraussetzungen: bereits vorhandene Designparameter-Migration 381 und übernommene Grundwerte, gemeinsame Designklassen/Assets, vorhandener Arbeitsbereich. Die bestehenden Schalter `TENANT_DESIGN_PARAMETERS=1` und `TENANT_WORKSPACE_UI=1` steuern die Nutzung. Dieses Paket benötigt keine neue Migration, keine Einstellungsänderung, keine OAuth-Verbindung und keine Mandantenaktivierung. Ein noch nicht betriebsbereiter Mandant wird dadurch nicht freigegeben.

Vor Upload vorhandene Dateien sichern und bei zeitlicher Verzögerung den Serverstand erneut vergleichen. Hilfsklassen zuerst, CSS und Medienroute vor Aktivierung des geänderten Eingangscontrollers übertragen. Nicht anschließend ältere Versionen dieser Dateien aus anderen Paketen darüberkopieren. Parallele Änderungen im Projektordner bleiben erhalten.

Nach Upload normal neu laden: die URLs für `wemail.css` und `wemail-resizable.css` enthalten automatisch zwölf Stellen ihres SHA-256. Kein Hard-Reload erforderlich. Im tatsächlich aktiven Mandanten Farben/Buttonzustände und vorhandene Logos lesend kontrollieren, danach Desktop/Mobil sowie Ordner-/Postfachauswahl prüfen. Keine produktiven Nachrichten zum Test senden, verschieben, löschen oder zuordnen.

## Lokaler Nachweis

Isolierte Arbeitskopie: `/private/tmp/weconnect-wemail-tenancy-20261005`, einschließlich eigenständigem Composer-Autoloader, ohne produktive `.env` oder operative Uploadablage. Synthetische Datenbank mit zufälligem Namen auf der lokalen MariaDB-Socketinstanz; Marker, Datenverzeichnis, ausgeschaltetes Netzwerk und Event-Scheduler werden im Test geprüft. Der Test entfernt ausschließlich seine eigene Datenbank.

Erfolgreich: `tenant_wemail_design_mariadb_test.php` (zwei Mandanten, Vererbung/eigene Werte, normale Mitglieder ohne Designgrant, globaler Sysadmin ohne Mitgliedschaft, Superadmin-Abgrenzung, Konto-/Rollen-/Mitgliedschafts-/Freigabeentzug, tatsächlicher Mediencontroller, ungültige/fremde Medienanforderungen, deklarative Route, unveränderte gespeicherte Profile und Renderkontext-Aufräumen). Außerdem bestehende WeMail-View-, Postfachnavigation-, Compose-, Auswahl-, Ausschreibungsquelle-, Angebotsquelle- und Microsoft-Routenregressionen, Syntax, Klassenimporte und `design-system-audit.php` bestanden. Microsoft-Aufrufe simuliert; keine echte Nachricht.

Browser: gemeinsame Layoutausgabe und Original-WeMail-View mit synthetischen Nachrichten bei 1440×1000 und 390×844 geprüft. Global-Mind-Primärbutton und Auswahlkante ergeben `rgb(83,184,155)`. Ein weiterer synthetischer Farbwechsel, leeres Postfach, Fehlermeldung, langer Betreff und mobiles Ordnerpanel geprüft. Kopf-/Ordner-/Nachrichten-/Lesespalten besitzen vor/nach der Änderung exakt dieselben Browserrechtecke. Neue CSS-Hash-URLs nach normalem Neuladen bestätigt. Keine neue Layoutausnahme eingeführt.

Sechs bestehende Zieldateien per FTPS ausschließlich lesend mit dem ausgelieferten Stand abgeglichen. Fünf stimmten mit der Arbeitsbasis überein; `wemail-resizable.css` enthält lokal zusätzlich den bereits vorhandenen Stil `.wemail-flash__action`, der im Paket erhalten bleibt. Keine fremden Serveränderungen entfernt. Die produktive Designverwaltung für GlobalMind zusätzlich lesend als Farb-/Buttonreferenz aufgenommen; keine Einstellung gespeichert.

## Offene Grenzen

- Nutzerupload und Abnahme des tatsächlich ausgelieferten Designs stehen aus. Lokale Prüfung ist keine produktive Abnahme.
- Vorbestehende Überlappung des mobilen WeMail-Kopfs und überbreite Desktop-Aktionsleiste bleiben unverändert; keine Layoutkorrektur beauftragt. Dokumentierter Vorher-/Nachhervergleich identisch.
- Grafikprüfung: vorher/nachher jeweils 468 Bestandswarnungen, davon acht in WeMail; keine neue Warnungsart oder betroffene Stelle durch das Paket. Keine pauschale Richtlinienkonformität behauptet.
- Der ältere statische Test `wemail_surface_test.php` scheitert bereits an der Bestandsannahme eines alten Menüeintrags. `router_declarative_permissions_test.php` erwartet einen überholten Angebotsnummern-Controller; derselbe Fehler wurde gegen die zurückgelesene Serverroute reproduziert. Der breite `tenant_route_policy_test.php` benötigt einen separat eingerichteten Ausschreibungs-Datenbankkontext und wurde hier nicht erfolgreich abgeschlossen. Diese fachfremden Tests nicht für die Designänderung umgebaut; die neue Route ist im gezielten Integrationstest geprüft.

## Rückweg

Nur die gesicherten Fassungen der sechs bestehenden Paketdateien gemeinsam wiederherstellen; zwischenzeitliche Änderungen abgleichen. Die beiden neuen, anschließend unreferenzierten PHP-Klassen können liegen bleiben. Keine Datenbank zurückspielen, keine Designprofile löschen, keine globale Betriebsfreigabe oder Mailkonfiguration ändern. Das Paket schreibt keine Fach- oder Designdaten.
