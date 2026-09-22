<?php
declare(strict_types=1);
            page_start('Kooperationsvereinbarung nicht möglich', 'Nur angenommene Angebote können umgewandelt werden.');
            echo '<div class="uk-alert-warning" uk-alert>Dieses Angebot ist noch nicht angenommen. Eine Kooperationsvereinbarung kann erst nach Annahme erstellt werden.</div>';
            echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$offerId.'">Zurück zum Angebot</a></p>';
            page_end();
