# v1427 – Lead-Detailansicht als effiziente Arbeitsoberfläche

## Ziel
Die Lead-Detailseite wurde von einer langen, informationslastigen Datendarstellung zu einer fokussierten Arbeitsoberfläche umgebaut. Wichtige Aktionen, Kontakte, Status und der nächste Schritt sind ohne langes Suchen oder Scrollen erreichbar.

## Neue Bedienstruktur
- Prägnanter WeLead-Kopfbereich mit Leadart, Status, Betreff, Kunde, Ansprechpartner und Verantwortlichem.
- Primäraktion „Aktivität erfassen“ springt direkt in den Verlauf und fokussiert das Eingabefeld.
- Direkte Anruf- und E-Mail-Aktionen verwenden bevorzugt den Ansprechpartner und fallen auf die Unternehmensdaten zurück.
- Sekundäre Funktionen wurden in ein geordnetes „Mehr“-Menü verschoben, damit die Oberfläche nicht mehr von gleichwertigen Buttons überladen wird.
- Direkte Aktion „Angebot anlegen“ übernimmt Kunde und Ansprechpartner in ein neues Angebot.

## Kennzahlen und nächster Schritt
- Vier kompakte Kennzahlen: Status, nächste Aktivität, Verantwortlicher und letzte Bearbeitung.
- Wiedervorlagen werden als geplant, heute fällig oder überfällig hervorgehoben.
- Status und Wiedervorlage bleiben in einer sticky Seitenkarte jederzeit bearbeitbar.

## Registerkarten
- Verlauf: Aktivitätserfassung und chronologischer Bearbeitungsverlauf.
- Details: Beschreibung, Leadart, Termine, Ort, Quelle und öffentliche Anfragedaten.
- Dokumente: Upload, Outlook-E-Mail-Import, Download und Löschen.
- Nach Redirects wird anhand des URL-Ankers automatisch die passende Registerkarte geöffnet.

## Verlauf
- Ergebnis-Schnellauswahl für „kein Bedarf“, „Neuen Termin vereinbaren“, „Angebot legen“ und „Auftrag erteilt“.
- Livesuche innerhalb des Bearbeitungsverlaufs.
- Kompaktere Timeline mit Ergebnis- und Wiedervorlage-Badges.
- Bearbeiten, kommentieren, Folgetermin und Löschen bleiben vollständig erhalten.

## Kundenkontext
- Sticky Kontaktkarte mit Unternehmen, Adresse, Ansprechpartner, Funktion, Telefon und E-Mail.
- Direkte Verlinkung zum Kundenakt und zur Ansprechpartner-Bearbeitung.
- Angebot, Termin, Ort, Teams-Link, Teilnehmer, Quelle und Outlook-Status werden kompakt zusammengefasst.

## Technik
- Neue, wartbare View-Datei `app/Admin/lead_detail_view.php` statt weiterer Erweiterung des monolithischen Route-Markups.
- Lead-Abfrage um vollständige Unternehmens- und Ansprechpartner-Kommunikationsdaten ergänzt.
- Bestehende Speicher-, Berechtigungs-, Outlook-, Dokumenten-, Kommentar- und Folgeterminlogik bleibt unverändert.
- Keine Datenbankmigration erforderlich.
