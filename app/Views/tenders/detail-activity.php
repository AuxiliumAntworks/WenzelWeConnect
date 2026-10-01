<?php
        echo '<div id="tender-activity-log" class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Aktivitätsprotokoll</h2>';
        if(!$activity) echo '<div class="w-empty">Noch keine Aktivitäten.</div>';
        else { echo '<table class="uk-table uk-table-small uk-table-divider"><tbody>'; foreach($activity as $a){ echo '<tr><td>'.e(date('d.m.Y H:i',strtotime((string)$a['created_at']))).'</td><td><strong>'.e((string)$a['event_type']).'</strong><div class="w-small w-muted">'.e((string)($a['user_name'] ?: 'System')).'</div></td><td>'.e((string)$a['message']).'</td></tr>'; } echo '</tbody></table>'; }
        echo '</div>';
