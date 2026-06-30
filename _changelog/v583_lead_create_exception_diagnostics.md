# v583 – Lead-Create Exception-Diagnose

- Der komplette Controllerpfad `/admin/leads/create` ist mit einem zentralen `Throwable`-Handler abgesichert.
- Statt eines anonymen HTTP-500-Fehlers wird die konkrete Exception mit Fehlertyp, Meldung, Datei, Zeile und Referenz angezeigt.
- Der vollständige Stacktrace wird mit derselben Referenz in das PHP-Error-Log geschrieben.
- Die Diagnoseantwort wird bewusst mit HTTP 200 ausgegeben, damit Hoster keine generische 500-Seite darüberlegen.
