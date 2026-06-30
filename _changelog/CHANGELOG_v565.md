# Version 565 – Vorlagenreihenfolge nach neuer Struktur

- Vorlagenverwaltung verwendet dieselbe kanonische Struktur wie Angebote.
- Logistik- und Kontakt-Unterbausteine werden eingerückt direkt unter dem jeweiligen Überbaustein angezeigt.
- Mehrkosten, Zuschläge und Versicherungen bleiben eigenständige Hauptbausteine.
- Sichtbare Nummerierung in der Vorlagenverwaltung wird aus der neuen Struktur berechnet.
- Bestehende Vorlagen werden beim Öffnen der Vorlagenverwaltung automatisch neu sortiert.
- Beim Speichern wird die Reihenfolge serverseitig kanonisch ermittelt; POST- oder alte DOM-Reihenfolgen können sie nicht überschreiben.
- Beim Laden einer Vorlage in ein Angebot wird die Reihenfolge nochmals kanonisch sortiert.
- Keine Datenbankmigration erforderlich.
