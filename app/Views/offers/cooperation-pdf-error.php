<?php
declare(strict_types=1);
            \page_start('Kooperationsvereinbarung nicht verfügbar','Das PDF konnte nicht erzeugt werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>Kooperationsvereinbarung konnte nicht erzeugt werden.</strong><br>'.\e($message).'<br><span class="w-small">Fehlerreferenz: '.\e($reference).'</span></div>';
            $offerId=isset($agreement['offer_id'])?(int)$agreement['offer_id']:0;
            echo '<p>'.($offerId>0?'<a class="uk-button uk-button-default" href="/system/offers/show?id='.$offerId.'">Zurück zum Angebot</a> ':'').'<a class="uk-button uk-button-default" href="/system/offers">Zur Angebotsliste</a></p>'; \page_end();
