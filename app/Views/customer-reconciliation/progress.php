<?php

\page_start('Abgleich wird verarbeitet', 'Die Firmenliste wird in kleinen, stabilen Stapeln mit WeConnect verglichen');
if (!empty($flash)) echo '<div class="uk-alert-danger" uk-alert>'.e((string)$flash['message']).'</div>';
$total = max(1, (int)$job['total_rows']);
$processed = min($total, (int)$job['processed_rows']);
$percent = (int)floor(($processed / $total) * 100);
?>
<div class="uk-card uk-card-default uk-card-body w-card">
    <div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove"><?= e((string)$import['original_filename']) ?></h2><p class="w-card-subtitle uk-margin-small-top">Die Verarbeitung läuft stapelweise. Dadurch entstehen auch bei großen Listen keine langen Serveranfragen.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/tools/customer-reconciliation">Zur Übersicht</a></div></div>
    <div class="uk-margin-top"><progress id="reconciliationProgress" class="uk-progress" value="<?= $processed ?>" max="<?= $total ?>"></progress></div>
    <div class="uk-flex uk-flex-between uk-flex-middle"><strong id="reconciliationProgressLabel"><?= $processed ?> von <?= $total ?> Datensätzen</strong><span id="reconciliationProgressPercent" class="uk-label"><?= $percent ?> %</span></div>
    <div id="reconciliationProgressStatus" class="uk-alert-primary uk-margin-top" uk-alert>Analyseauftrag wird verarbeitet. Die Seite wechselt nach Abschluss automatisch zur Trefferprüfung.</div>
    <button id="reconciliationProcessButton" class="uk-button w-primary uk-margin-top" type="button" hidden><span uk-icon="refresh"></span> Verarbeitung fortsetzen</button>
</div>
<script>
(function(){
    var token=<?= json_encode((string)$import['import_token'], JSON_UNESCAPED_SLASHES) ?>;
    var csrf=<?= json_encode(\csrf_token(), JSON_UNESCAPED_SLASHES) ?>;
    var total=<?= $total ?>;
    var progress=document.getElementById('reconciliationProgress');
    var label=document.getElementById('reconciliationProgressLabel');
    var percent=document.getElementById('reconciliationProgressPercent');
    var status=document.getElementById('reconciliationProgressStatus');
    var button=document.getElementById('reconciliationProcessButton');
    var running=false;
    function render(job){
        var done=Math.min(total,parseInt(job.processed_rows||0,10));
        var value=Math.floor(done/total*100);
        progress.value=done; label.textContent=done+' von '+total+' Datensätzen'; percent.textContent=value+' %';
    }
    function fail(message){ running=false; status.className='uk-alert-danger uk-margin-top'; status.textContent=message||'Die Verarbeitung wurde unterbrochen.'; button.hidden=false; }
    function processNext(){
        if(running)return; running=true; button.hidden=true;
        var body=new FormData(); body.append('_csrf',csrf); body.append('token',token);
        fetch('/system/tools/customer-reconciliation/process',{method:'POST',body:body,credentials:'same-origin',headers:{Accept:'application/json'}})
            .then(function(response){return response.json().then(function(data){if(!response.ok)throw new Error(data.error||'HTTP '+response.status);return data;});})
            .then(function(data){
                running=false;
                if(!data.ok||!data.job){fail((data.job&&data.job.error_message)||data.error);return;}
                render(data.job);
                if(data.job.status==='completed'){status.className='uk-alert-success uk-margin-top';status.textContent='Analyse abgeschlossen. Trefferprüfung wird geöffnet …';window.location.href='/system/tools/customer-reconciliation/review?token='+encodeURIComponent(token);return;}
                window.setTimeout(processNext,150);
            }).catch(function(error){fail(error.message);});
    }
    button.addEventListener('click',processNext);
    <?php if ((string)$job['status'] === 'failed'): ?>fail(<?= json_encode((string)($job['error_message'] ?? 'Die Analyse ist fehlgeschlagen.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);<?php else: ?>processNext();<?php endif; ?>
})();
</script>
<?php \page_end(); ?>
