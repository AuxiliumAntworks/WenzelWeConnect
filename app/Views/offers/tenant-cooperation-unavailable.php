<?php
declare(strict_types=1);
            page_back_action($backUrl, 'Zurück zum Angebot');
            page_start('Kooperationsvereinbarung nicht möglich', 'Nur angenommene Angebote können umgewandelt werden.');
            echo '<div class="uk-alert-warning" uk-alert>Dieses Angebot ist noch nicht angenommen. Eine Kooperationsvereinbarung kann erst nach Annahme erstellt werden.</div>';
            page_end();
