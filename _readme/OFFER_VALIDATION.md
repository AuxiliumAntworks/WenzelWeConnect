# Modulare Angebotsprüfung

Die Angebotsprüfung besteht aus zwei Ebenen:

1. **Administrierbare Grundprüfungen** unter `Einstellungen → Angebotsprüfung`.
2. **Fachliche Prüfmodule**, die durch die im Angebot verwendeten Bausteine automatisch aktiviert werden.

Ein Angebot besitzt keinen exklusiven Angebotstyp. Enthält es reguläre Frachtkosten und Tagespreise, werden beide Module additiv geprüft. Die definierte Struktur ist immer eine Mindestanforderung; zusätzliche Haupt- und Unterbausteine bleiben zulässig.

Die fachliche Modulerkennung, Parent-/Child-Hierarchie und Prüfung vollständiger Tagespreispositionen sind technisch abgesichert und nicht über einfache Schalter deaktivierbar.

## Zollprüfung bei Tagespreisen

Für Tagespreis-Angebote ist kein Destinationen-Baustein erforderlich. Die Zollprüfung liest Lade- und Entladeland direkt aus den fachlich befüllten Positionen des Bausteins `freight.spot`. Sobald mindestens eines dieser Länder außerhalb der EU liegt, ist der Zollbaustein verpflichtend. Bei Mischangeboten werden Länder aus Destinationen und Tagespreispositionen gemeinsam ausgewertet.
