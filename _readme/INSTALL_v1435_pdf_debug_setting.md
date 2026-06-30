# Installation v1435

1. Paket vollständig über die bestehende Installation kopieren.
2. PHP-/OPcache leeren beziehungsweise PHP-FPM neu laden, sofern das Hosting alte Dateien cached.
3. Im Browser `/admin/system` öffnen.
4. Im Bereich **PDF-Diagnose** kontrollieren, dass der Status **Deaktiviert** ist.
5. Testweise ein Angebots-PDF öffnen.
6. Der Response-Header muss enthalten:

   `X-Wenzel-Build: v1435_pdf_debug_setting`

## Verwendung bei einer späteren Fehlersuche

1. `/admin/system` öffnen.
2. **PDF-Diagnoseprotokoll aktivieren** anhaken.
3. Einstellung speichern.
4. Betroffenes PDF einmal erzeugen.
5. Apache-/PHP-Fehlerprotokoll auswerten.
6. Diagnose anschließend wieder deaktivieren.

Die Diagnose schreibt keine Angebotsinhalte, sondern nur Angebots-ID, Laufzeiten, Größen und Seitenzahlen.
