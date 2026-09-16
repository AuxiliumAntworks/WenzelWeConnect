<?php
use App\Admin\Layout;
use App\Admin\Ui;
Layout::pageStart('Umsätze & Deckungsbeiträge', 'Gespeicherte Umsatzdaten auswerten.', $user, 'Controlling');
echo Ui::alert('Die Datenbankmigration 164_revenue_import_and_reporting.sql wurde noch nicht ausgeführt.', 'danger', 'Modul noch nicht bereit');
echo '<p><code>_database/migrations/164_revenue_import_and_reporting.sql</code></p>';
Layout::pageEnd();
