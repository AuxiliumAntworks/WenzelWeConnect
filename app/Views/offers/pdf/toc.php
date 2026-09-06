<?php
echo '<div class="offer-toc"><h2>Inhaltsverzeichnis</h2>';
echo '<table class="offer-toc-table">';
$n = 1;
foreach ($entries as $title) {
    echo '<tr><td class="offer-toc-no">'.(int)$n.'.</td><td class="offer-toc-title">'.htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
    $n++;
}
echo '</table><div class="offer-toc-note">Die nachfolgenden Inhalte beginnen auf der nächsten Seite.</div></div>';
