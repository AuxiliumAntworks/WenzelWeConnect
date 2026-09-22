<?php
declare(strict_types=1);
            page_start('PDF-Originalstand nicht verfügbar','Archivierter Angebotsstand');
            echo '<div class="uk-alert-danger" uk-alert>'.e($message).'</div><p><a class="uk-button uk-button-default" href="/system/offers">Zur Angebotsliste</a></p>';
            page_end();
