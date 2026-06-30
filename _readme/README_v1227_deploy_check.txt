WENZEL v1227 Deploy-Check

Aktiver Serverpfad laut Apache-Log:
/var/www/vhosts/weconnect.wenzel-logistics.com/httpdocs/public/index.php

Wichtig:
Diese konkrete Datei muss ersetzt werden.
Wenn das ZIP im Ordner /httpdocs/public entpackt wird und dabei ein Unterordner public entsteht, bleibt die aktive Datei unverändert.

Prüfung nach Deployment:
1. /admin/system/build-check öffnen
2. Build-ID muss sein: v1227_offer_public_index_deploy_check
3. Header X-Wenzel-Build muss denselben Wert haben
4. Zeile 22233 darf kein $o['email'] / $o['phone'] enthalten

Schnell-Hotfix:
Das separate public_index_hotfix-ZIP enthält index.php direkt auf oberster Ebene.
Dieses ZIP ist dafür gedacht, direkt in /httpdocs/public entpackt zu werden.
