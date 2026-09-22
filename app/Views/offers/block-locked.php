<?php
page_start('Bausteine gesperrt', 'Dieses Angebot wurde bereits an den Kunden gesendet.');
echo $warningHtml;
echo '<p><a class="uk-button uk-button-default" href="/system/offers/show?id='.(int)$offerId.'">Zurück zum Angebot</a></p>';
page_end();
