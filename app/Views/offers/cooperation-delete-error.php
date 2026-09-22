<?php
declare(strict_types=1);
            \page_start('Kooperationsvereinbarung löschen','Die Kooperationsvereinbarung konnte nicht gelöscht werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>Kooperationsvereinbarung konnte nicht gelöscht werden.</strong><br>'.\e($message).'<br><span class="w-small">Fehlerreferenz: '.\e($reference).'</span></div><p><a class="uk-button uk-button-default" href="/system/offers/cooperations">Zur Übersicht</a></p>'; \page_end();
