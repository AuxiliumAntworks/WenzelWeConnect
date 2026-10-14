<?php declare(strict_types=1);
    $offerUrl='/system/offers/show?id='.$offerId.(isset($tenantId) ? '&tenant='.(int)$tenantId : '');
    page_back_action($offerUrl, 'Zum Angebot');
    page_start('Download-Protokoll '.(string)$offer['offer_number'],'Öffentliche PDF-Zugriffe über den Kundenlink.');
    echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">'.e((string)$offer['title']).'</h2><p class="w-card-subtitle uk-margin-remove">'.e((string)$offer['customer_name']).' · Status '.e($statusLabel).'</p></div><div class="w-actions">'.(($canOpenPdf ?? true) ? '<a class="uk-button uk-button-default" href="/system/offers/pdf?id='.$offerId.(isset($tenantId) ? '&amp;tenant='.(int)$tenantId : '').'" target="wc-offer-pdf-'.$offerId.'"><span uk-icon="file-pdf"></span> Aktuelles PDF</a>' : '').'</div></div>';
    if(!$logInstalled){
        echo '<div class="uk-alert-warning" uk-alert><strong>Download-Protokoll noch nicht installiert.</strong><br>Bitte die Migration <code>213_offer_public_pdf_access_log.sql</code> ausführen.</div>';
    }
    echo '<div class="w-offer-archive-summary uk-margin-bottom"><div><span>Zugriffe</span><strong>'.(int)$totalAccessCount.'</strong></div><div><span>Unterschiedliche IPs</span><strong>'.(int)$uniqueIpCount.'</strong></div><div><span>Letzter Zugriff</span><strong>'.e($fmtDateTime($lastAccess)).'</strong></div><div><span>Status</span><strong>'.e($statusLabel).'</strong></div></div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><div class="uk-card-header"><h3 class="w-card-title uk-margin-remove">PDF-Zugriffe</h3><p class="w-card-subtitle uk-margin-remove">Jedes erfolgreiche Öffnen des PDFs über den öffentlichen Angebotslink wird separat protokolliert.</p></div>';
    if($totalAccessCount>count($rows)){
        echo '<div class="uk-alert-primary uk-margin" uk-alert>Es werden die neuesten '.count($rows).' von '.(int)$totalAccessCount.' Zugriffen angezeigt.</div>';
    }
    if($rows){
        echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-middle uk-table-small uk-margin-remove"><thead><tr><th>Zeitpunkt</th><th>IP-Adresse</th><th>Browser / Gerät</th><th>Datei</th><th>Status</th><th>Details</th></tr></thead><tbody>';
        foreach($rows as $row){
            $metadata=json_decode((string)($row['metadata_json'] ?? ''),true);
            if(!is_array($metadata)){$metadata=[];}
            $contactName=trim((string)(($row['contact_title'] ?? '') ? $row['contact_title'].' ' : '').(string)($row['contact_first_name'] ?? '').' '.(string)($row['contact_last_name'] ?? ''));
            $contactEmail=trim((string)($row['contact_email'] ?? ''));
            $country=trim((string)($row['cf_country'] ?? ''));
            $language=trim((string)($row['accept_language'] ?? ''));
            $statusBefore=trim((string)($row['status_before'] ?? ''));
            $statusAfter=trim((string)($row['status_after'] ?? ''));
            $beforeKey=$row['status_before_key'];
            $afterKey=$row['status_after_key'];
            $beforeLabel=$statusBefore!==''?($statusOptions[$beforeKey] ?? $statusBefore):'—';
            $afterLabel=$statusAfter!==''?($statusOptions[$afterKey] ?? $statusAfter):'—';
            $details=[];
            $detailValues=[
                'Angebotskontakt'=>$contactName.($contactEmail!=='' ? ' · '.$contactEmail : ''),
                'Proxy-IP'=>(string)($row['proxy_ip'] ?? ''),
                'Land (Cloudflare)'=>$country,
                'Sprache'=>$language,
                'Referrer'=>(string)($row['referrer'] ?? ''),
                'Request'=>trim((string)($row['request_method'] ?? '').' '.(string)($row['request_path'] ?? '')),
                'Cloudflare Ray'=>(string)($row['cf_ray'] ?? ''),
            ];
            foreach($metadata as $key=>$value){
                if(is_scalar($value)){$detailValues['Meta: '.str_replace('_',' ',(string)$key)]=(string)$value;}
            }
            foreach($detailValues as $label=>$value){
                $value=trim((string)$value);
                if($value!==''){$details[]='<dt>'.e($label).'</dt><dd>'.e($value).'</dd>';}
            }
            echo '<tr><td><strong>'.e($fmtDateTime($row['created_at'] ?? '')).'</strong></td><td><code>'.e((string)(($row['client_ip'] ?? '') ?: '—')).'</code>'.($country!==''?'<div class="w-small w-muted">'.e($country).'</div>':'').'</td><td><div style="max-width:360px;overflow-wrap:anywhere">'.e((string)(($row['user_agent'] ?? '') ?: '—')).'</div>'.($language!==''?'<div class="w-small w-muted">'.e($language).'</div>':'').'</td><td><strong>'.e((string)(($row['filename'] ?? '') ?: '—')).'</strong><div class="w-small w-muted">'.e($fmtBytes($row['file_size'] ?? 0)).'</div></td><td><span class="uk-label">'.e($beforeLabel).'</span><span class="uk-margin-small-left uk-margin-small-right">→</span><span class="uk-label w-badge-active">'.e($afterLabel).'</span></td><td>'.($details?'<details><summary class="uk-button uk-button-default uk-button-small">Technische Daten</summary><dl class="uk-description-list uk-margin-small-top">'.implode('',$details).'</dl></details>':'—').'</td></tr>';
        }
        echo '</tbody></table></div>';
    }else{
        echo '<div class="w-empty uk-margin">Noch kein öffentlicher PDF-Zugriff protokolliert.</div>';
    }
    echo '</div>';
    page_end();

