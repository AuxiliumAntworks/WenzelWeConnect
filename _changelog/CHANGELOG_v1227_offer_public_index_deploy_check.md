# v1227 – Offer Warning Hard Guard + Deploy-Check

## Problem
Die Apache-Logs zeigten nach v1226 weiterhin die alten Zeilennummern 22233/22345/22385. In v1226 sind diese Zeilen bereits andere Codebereiche. Dadurch ist sehr wahrscheinlich nicht die aktive Datei `/httpdocs/public/index.php` ersetzt worden.

## Änderung
- Build-ID `v1227_offer_public_index_deploy_check` global definiert.
- HTTP-Header `X-Wenzel-Build` ergänzt.
- Angebotsseite enthält weiterhin HTML-Build-Marker.
- Neue Superadmin-Diagnoseseite `/admin/system/build-check` ergänzt.
- Diagnose zeigt aktive Datei, Dateizeit, SHA1 und Inhalt der kritischen Zeilen 22233/22345/22385.
- Direkte Altzugriffe auf `$o['email']`, `$o['phone']` und `$sentEditOverride` werden im Build-Check erkannt.

## Hinweis
Wenn die Domain direkt auf `/httpdocs/public` zeigt, darf das Komplettpaket nicht innerhalb dieses Ordners so entpackt werden, dass ein zweiter Ordner `public/public` entsteht. Die Datei `/httpdocs/public/index.php` muss ersetzt werden.
