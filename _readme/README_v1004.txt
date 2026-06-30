Paket v1004

Installation:
1. Paketinhalt über den bestehenden Projektstand kopieren.
2. Keine Datenbankmigration erforderlich.
3. Browser-/PHP-Cache bei Bedarf leeren.

Testfall Zonenmodell-Import:
Land<TAB>PL

PLZ von<TAB>PLZ bis<TAB>Zone
00-000<TAB>05-999<TAB>2
06-000<TAB>09-999<TAB>3
...

Erwartetes Ergebnis:
- Land PL erkannt
- 8 PLZ-Zuordnungen erkannt
- Zonen 1 bis 4 erkannt
