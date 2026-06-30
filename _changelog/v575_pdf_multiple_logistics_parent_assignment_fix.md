# v575 – PDF-Zuordnung bei mehreren Logistik-Bausteinen korrigiert

## Ursache
Die kanonische Struktur-Engine verwendete für Parent-Child-Zuordnungen ausschließlich `structure_parent_id` oder eine positionsbasierte automatische Zuordnung. Bei älteren bzw. bereits bestehenden Angeboten war die korrekte Auswahl jedoch häufig nur in `logistics_child_ids` beziehungsweise `contact_child_ids` gespeichert. Diese Zuordnung wurde ignoriert. Bei mehreren Logistik-Überbausteinen konnten dadurch Unterbausteine dem falschen, meist letzten Logistikblock zugeordnet werden.

## Korrektur
- `structure_parent_id` bleibt die primäre Zuordnung.
- Gespeicherte `logistics_child_ids` und `contact_child_ids` werden als verbindlicher Fallback in die kanonische Struktur übernommen.
- Erst danach greift die positionsbasierte automatische Zuordnung für tatsächlich noch unzugeordnete Kinder.
- Ein Child kann nur einem Parent zugeordnet werden; bei widersprüchlichen Altdaten gewinnt die erste eindeutige Zuordnung.
- Adminansicht, Nummerierung, Inhaltsverzeichnis und mPDF-Ausgabe nutzen damit dieselbe Parent-Child-Struktur.

## Betroffene Datei
- `public/index.php`
