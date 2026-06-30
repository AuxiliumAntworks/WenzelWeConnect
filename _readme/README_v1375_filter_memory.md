# Persistente Listenfilter

Admin-Listen registrieren ihre erlaubten Filterparameter zentral in `wenzel_admin_filter_memory_routes()` in `public/index.php`.

Ein Filter-Reset muss auf `?_filter_reset=1` verweisen oder das Attribut `data-filter-reset="true"` verwenden. Dadurch wird verhindert, dass ein gespeicherter Filter unmittelbar wiederhergestellt wird.

Die clientseitige Ergänzung `public/assets/admin/filter-memory.js` speichert ausschließlich die Scrollposition im aktuellen Browser-Tab. Der eigentliche Filterzustand wird serverseitig in der PHP-Session geführt.
