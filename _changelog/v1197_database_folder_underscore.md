# v1197 - Paketstruktur: database -> _database

## Änderung

Der Ordner `database` wird im ZIP-Paket künftig als `_database` ausgegeben.

## Zweck

Damit liegen Datenbank-/Migrationsdateien nicht mehr direkt im Hauptverzeichnis als Standardordner `database`, sondern analog zu `_changelog` und `_readme` in einem klar gekennzeichneten technischen Unterordner.

## Hinweis

Die enthaltenen Dateien wurden nicht verändert, nur der Paketpfad wurde angepasst.
