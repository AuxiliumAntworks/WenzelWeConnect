<?php
declare(strict_types=1);
            page_start('Angebot konnte nicht kopiert werden', 'Version/Duplikat fehlgeschlagen.');
            echo '<div class="uk-alert-danger" uk-alert>'.e($message).'</div><p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$sourceId.'">Zurück</a></p>';
            page_end();
