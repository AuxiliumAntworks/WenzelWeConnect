# Richtlinie für referenzielle Integrität

Neue Tabellen mit fachlichen Referenzen müssen den zugehörigen `FOREIGN KEY`
bereits in ihrer Erzeugungsmigration definieren. Zum Review gehören:

- identische Datentypen einschließlich `UNSIGNED` auf Kind- und Elternspalte;
- ein Index mit der Fremdschlüsselspalte als erstem Bestandteil;
- eine bewusst gewählte Löschregel (`RESTRICT`, `CASCADE` oder `SET NULL`);
- bei `SET NULL` eine nullable Kindspalte;
- ein Test mit gültigem und ungültigem Fremdschlüsselwert.

Bestandstabellen werden einzeln migriert. Vor jeder Migration ist
`php tools/foreign-key-integrity-scan.php` auszuführen und die Waisenzahl vor und
nach einer fachlich freigegebenen Bereinigung zu dokumentieren. Eine Migration
darf Waisen weder still löschen noch automatisch einer anderen Entität zuordnen.

`--remote` verwendet die vorhandenen `DB_*_REMOTE`-Variablen. `--json` erzeugt
maschinenlesbare Zählwerte; `--strict` liefert zusätzlich Exit-Code 2, solange
kuratierte Beziehungen ohne Constraint verbleiben.
