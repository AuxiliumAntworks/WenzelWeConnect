# v1358 – Zollprüfung für Tagespreis-Relationen

- Die Angebotsprüfung wertet Nicht-EU-Länder nun auch direkt aus dem Baustein **Frachtkosten Tagespreis** aus.
- Ein separater Destinationen-Baustein ist für die Zollprüfung eines Tagespreis-Angebots nicht erforderlich.
- Geprüft werden Lade- und Entladeland aller real befüllten LTL-, Stückgut-, FTL- und sonstigen Tagespreispositionen.
- Leere Standardrelationen werden weiterhin nicht als fachlicher Inhalt gewertet.
- Mehrere Länderwerte werden aufgelöst und gemeinsam geprüft.
- Bei mindestens einem Nicht-EU-Land wird der Zollbaustein verlangt; die betroffenen Ländercodes werden im Prüfergebnis angezeigt.
- Mischangebote kombinieren weiterhin Destinationen-Länder und Länder aus Tagespreispositionen.
