# Installation v1335 – Warte auf Freigabe

1. Paket vollständig über den bestehenden Stand einspielen.
2. Migration `_database/migrations/157_offer_status_waiting_approval.sql` ausführen.
3. In **Einstellungen → Angebotsstati** prüfen, dass **Warte auf Freigabe** mit Sortierung `25` direkt vor **Gesendet** steht.
4. Testablauf:
   - Angebot öffnen.
   - Freigabe anfordern.
   - Angebotsstatus muss automatisch **Warte auf Freigabe** lauten.
   - Änderungen anfordern: Status wechselt zurück auf **Prüfung**.
   - Freigeben und anschließend an den Kunden senden: Status wechselt durch den Versand auf **Gesendet**.

Die Anwendung ergänzt den Status beim Aufruf des Freigabeprozesses zusätzlich defensiv. Die Migration bleibt für einen kontrollierten Produktiv-Rollout empfohlen.
