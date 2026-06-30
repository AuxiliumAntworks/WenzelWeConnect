# v1179 – PDF-Signatur Seite 2 korrigiert

## Behoben

Auf Seite 2 des Angebots-PDFs wurde die Signatur doppelt ausgegeben:

- zuerst automatisch erzeugte Kurzsignatur mit Name/Funktion/E-Mail/Telefon
- danach zusätzlich die vollständige User-Signatur

Dadurch entstand eine falsche Darstellung und die vollständige Signatur lief teilweise in einer Zeile zusammen.

## Neue Logik

Wenn für den Wenzel-Ansprechpartner eine Benutzer-/Ansprechpartner-Signatur vorhanden ist, wird diese Signatur im PDF als führende Signatur verwendet.

Die automatisch erzeugte Kurzsignatur wird dann nicht zusätzlich ausgegeben.

## Zusätzlich

- Mehrzeilige Signaturen bleiben im PDF als einzelne Zeilen erhalten.
- Die Grußformel `Mit freundlichen Grüßen` wird nicht doppelt ausgegeben, weil sie im PDF-Signaturblock bereits separat gesetzt wird.
- Fallback bleibt bestehen: Wenn keine Signatur gepflegt ist, wird weiterhin die Kurzsignatur aus Name, Funktion, E-Mail und Telefon gebildet.

## Prüfung

- PHP-Syntaxprüfung erfolgreich: `public/index.php`
