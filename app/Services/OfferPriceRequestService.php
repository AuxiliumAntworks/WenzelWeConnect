<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class OfferPriceRequestService
{
    public function customerMasterAddress(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); $pdo = Database::pdo();
        header('Content-Type: application/json; charset=utf-8');
        try {
            $customerId = (int)($_GET['customer_id'] ?? 0);
            $addresses = \App\Services\SpotPriceRequestService::customerMasterAddresses($pdo, $customerId);
            if (!$addresses) {
                echo json_encode(['ok'=>false, 'message'=>'Für diesen Kunden wurde keine Stammdatenadresse gefunden.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            echo json_encode(['ok'=>true, 'address'=>$addresses[0], 'addresses'=>$addresses], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok'=>false, 'message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function createPage(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $customers = [];
        try {
            $customerNumberExpr = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'customer_number') ? 'customer_number' : (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'main_customer_number') ? 'main_customer_number' : '""');
            $cityExpr = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'city') ? 'city' : '""';
            $customers = $pdo->query('SELECT id, name, '.$customerNumberExpr.' AS customer_number, '.$cityExpr.' AS city FROM customers ORDER BY name LIMIT 2500')->fetchAll() ?: [];
        } catch (Throwable) {}
        $customerContacts = [];
        try { $customerContacts = $pdo->query('SELECT id, customer_id, CONCAT_WS(" ", first_name, last_name) AS name, email, phone, mobile FROM customer_contacts WHERE COALESCE(status,"active") IN ("active","invited","") ORDER BY last_name, first_name LIMIT 5000')->fetchAll() ?: []; } catch (Throwable) {}
        $dispatcherUsers = \App\Services\SpotPriceRequestService::dispatcherUsers($pdo);
        page_start('Neue Preisanfrage', 'Schnelle Tagespreis-Preisanfrage ohne Angebotszwang.');
        echo '<style>.w-spot-live-wrap{position:relative}.w-spot-live-results{display:none;position:absolute;z-index:50;left:0;right:0;top:calc(100% + 6px);background:#fff;border:1px solid #dfe5ed;border-radius:14px;box-shadow:0 18px 42px rgba(17,20,41,.16);padding:6px;max-height:285px;overflow:auto}.w-spot-live-results.is-open{display:block}.w-spot-live-result{display:block;width:100%;border:0;background:transparent;text-align:left;border-radius:10px;padding:10px 11px;cursor:pointer}.w-spot-live-result:hover,.w-spot-live-result:focus{background:#f1f6ea;outline:none}.w-spot-live-result strong{display:block;color:#111429}.w-spot-live-result span{display:block;color:#667085;font-size:.82rem;margin-top:2px}.w-spot-selected-value{margin-top:6px;color:#667085;font-size:.82rem}.w-spot-live-empty{padding:10px;color:#667085;font-size:.88rem}.w-spot-contact-disabled{opacity:.65}</style>';
        echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">Neue schnelle Preisanfrage</h2><p class="w-card-subtitle uk-margin-small-top">Nur Transportdaten erfassen, Disponenten auswählen und absenden. Kunde und Angebot können später zugeordnet werden.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/price-requests"><span uk-icon="list"></span> Preisanfragen</a></div></div>';
        echo '<form method="post" action="/admin/offers/price-requests/create-save" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field();
        echo '<div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-3@m"><label>Kunde optional</label><div class="w-spot-live-wrap" id="spotQuickCustomerLiveWrap"><input class="uk-input" id="spotQuickCustomerSearch" type="search" autocomplete="off" placeholder="Kein Kunde oder Kunde suchen …"><div class="w-spot-live-results" id="spotQuickCustomerResults"></div><div class="w-spot-selected-value" id="spotQuickCustomerSelected">Kein Kunde ausgewählt</div><select class="w-lead-hidden-select" name="spot_customer_id" id="spotQuickCustomer"><option value="">Kein Kunde</option>';
        foreach($customers as $c){ $meta = trim(((string)($c['customer_number'] ?? '') !== '' ? (string)$c['customer_number'] : '') . (((string)($c['city'] ?? '') !== '') ? ' · '.(string)$c['city'] : '')); echo '<option value="'.(int)$c['id'].'" data-search="'.e((string)$c['name'].' '.$meta).'">'.e((string)$c['name']).($meta!==''?' · '.e($meta):'').'</option>'; }
        echo '</select></div><div class="uk-margin-small-top"><button type="button" class="uk-button uk-button-default uk-button-small" id="spotQuickCustomerClear"><span uk-icon="close"></span> Ohne Kunde</button></div></div>';
        echo '<div class="uk-width-1-3@m"><label>Ansprechpartner</label><select class="uk-select" name="spot_customer_contact_id" id="spotQuickContact" disabled><option value="">Zuerst Kunde auswählen</option>';
        foreach(\App\Services\PersonNameService::forList($customerContacts) as $cc){ $name = trim((string)($cc['name'] ?? '')); $email = trim((string)($cc['email'] ?? '')); $phone = trim((string)($cc['phone'] ?? '')); $mobile = trim((string)($cc['mobile'] ?? '')); $metaParts = array_filter([$email, $phone, $mobile], static fn($v)=>$v !== ''); $label = $name !== '' ? $name : ($email !== '' ? $email : ('Kontakt #'.(int)$cc['id'])); echo '<option value="'.(int)$cc['id'].'" data-customer-id="'.(int)$cc['customer_id'].'" data-base-label="'.e($label).'" data-meta="'.e(implode(' · ', $metaParts)).'">'.e($label).'</option>'; }
        echo '</select><div class="w-small w-muted uk-margin-small-top" id="spotQuickContactHint">Ohne Kunde wird kein Ansprechpartner ausgewählt.</div></div>';
        echo '<div class="uk-width-1-3@m"><label>Art der Tagespreis-Anfrage</label><select class="uk-select" name="spot_request_type" id="spotQuickRequestType">'.\App\Services\SpotPriceRequestRenderer::typeOptionsHtml('ltl').'</select></div>';
        echo '<div class="uk-width-1-4@m"><label>Ladedatum von</label><input class="uk-input" type="date" name="spot_request_loading_date_from"></div><div class="uk-width-1-4@m"><label>Ladedatum bis / Zeitraum</label><input class="uk-input" type="date" name="spot_request_loading_date_to"></div><div class="uk-width-1-2@m"><label>Laufzeit</label><input class="uk-input" name="spot_request_transit_time" placeholder="z. B. 24–48h / nach Vereinbarung"></div>';
        echo \App\Services\SpotPriceRequestRenderer::ltlPositionsHtml(\App\Services\LoadEquipmentCatalogService::labels($pdo), [], false);
        echo \App\Services\SpotPriceRequestRenderer::ftlFormHtml([], false);
        echo '<div class="uk-width-1-1"><label>Zusätzliche Information für die Disposition</label><textarea class="uk-textarea" data-editorjs="off" rows="4" name="spot_request_note" placeholder="Original-Mail/Fakten des Kunden, Ware, Einschränkungen, Fixtermin …"></textarea></div>';
        echo '<div class="uk-width-1-1"><label>Disponenten auswählen *</label><div class="uk-grid-small uk-child-width-1-3@m" uk-grid>';
        foreach (\App\Services\PersonNameService::forList($dispatcherUsers) as $du) { $duEmail=trim((string)($du['email'] ?? '')); echo '<label class="uk-card uk-card-default uk-card-body" style="padding:10px 12px"><input class="uk-checkbox" type="checkbox" name="spot_dispatcher_user_ids[]" value="'.(int)$du['id'].'"> <strong>'.e((string)($du['name'] ?: $duEmail)).'</strong>'.($duEmail!==''?'<div class="w-small w-muted">'.e($duEmail).'</div>':'').'</label>'; }
        if (!$dispatcherUsers) { echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Keine Disponenten gefunden. Bitte einem User die Rolle Disponent zuweisen.</div></div>'; }
        echo '</div></div><div class="uk-width-1-1 uk-text-right"><button class="uk-button w-primary"><span uk-icon="mail"></span> Preisanfrage an Disposition senden</button></div></div></form>';
        echo '<script>(function(){function norm(v){return String(v||"").toLocaleLowerCase("de-DE").normalize("NFD").replace(/[\u0300-\u036f]/g,"").trim();}const sel=document.getElementById("spotQuickRequestType"); const ltl=[...document.querySelectorAll(".js-spot-request-ltl")], ftl=[...document.querySelectorAll(".js-spot-request-ftl")]; function syncType(){const isFtl=sel&&sel.value==="ftl"; ltl.forEach(el=>el.style.display=isFtl?"none":""); ftl.forEach(el=>el.style.display=isFtl?"":"none");} if(sel){sel.addEventListener("change",syncType); syncType();} const cInput=document.getElementById("spotQuickCustomerSearch"), cSelect=document.getElementById("spotQuickCustomer"), cResults=document.getElementById("spotQuickCustomerResults"), cSelected=document.getElementById("spotQuickCustomerSelected"), cClear=document.getElementById("spotQuickCustomerClear"), contact=document.getElementById("spotQuickContact"), contactHint=document.getElementById("spotQuickContactHint"); function customerLabel(){const opt=cSelect&&cSelect.options[cSelect.selectedIndex]; return opt&&opt.value ? opt.text : "Kein Kunde ausgewählt";} function clearResults(){if(cResults){cResults.innerHTML="";cResults.classList.remove("is-open");}} function syncContacts(){if(!cSelect||!contact)return; const cid=cSelect.value; const existing=contact.value; contact.innerHTML=""; if(!cid){contact.disabled=true; contact.classList.add("w-spot-contact-disabled"); const opt=document.createElement("option"); opt.value=""; opt.textContent="Zuerst Kunde auswählen"; contact.appendChild(opt); if(contactHint)contactHint.textContent="Ohne Kunde wird kein Ansprechpartner ausgewählt."; return;} contact.disabled=false; contact.classList.remove("w-spot-contact-disabled"); const first=document.createElement("option"); first.value=""; first.textContent="Kein Ansprechpartner"; contact.appendChild(first); let count=0; document.querySelectorAll("#spotQuickContact option[data-customer-id]"); const source=document.getElementById("spotQuickContactSource"); const opts=source?Array.prototype.slice.call(source.options):[]; opts.forEach(function(o){if(o.dataset.customerId!==cid)return; const clone=o.cloneNode(true); const meta=o.dataset.meta||""; clone.textContent=(o.dataset.baseLabel||o.textContent)+(meta?" · "+meta:""); contact.appendChild(clone); count++;}); if(existing){contact.value=existing;} if(contact.selectedIndex<0||!contact.value){contact.value="";} if(contactHint)contactHint.textContent=count?count+" Ansprechpartner dieses Kunden verfügbar.":"Für diesen Kunden sind keine Ansprechpartner angelegt.";} function chooseCustomer(value,label){if(!cSelect)return; cSelect.value=value||""; if(cInput)cInput.value=value?label:""; if(cSelected)cSelected.textContent=value?label:"Kein Kunde ausgewählt"; if(cInput)cInput.setCustomValidity(""); clearResults(); syncContacts();} function renderCustomers(){if(!cInput||!cSelect||!cResults)return; const q=norm(cInput.value); const opts=Array.prototype.slice.call(cSelect.options).filter(o=>o.value); let shown=0; cResults.innerHTML=""; cResults.classList.add("is-open"); if(!q){const none=document.createElement("button"); none.type="button"; none.className="w-spot-live-result"; none.innerHTML="<strong>Kein Kunde</strong><span>Preisanfrage ohne Kundenbezug anlegen</span>"; none.addEventListener("click",function(){chooseCustomer("","");}); cResults.appendChild(none);} opts.forEach(function(o){const hay=norm((o.dataset.search||"")+" "+o.textContent); if(q&&hay.indexOf(q)===-1)return; if(shown>=14)return; const btn=document.createElement("button"); btn.type="button"; btn.className="w-spot-live-result"; const parts=String(o.textContent||"").split(" · "); const strong=document.createElement("strong"); strong.textContent=parts.shift()||o.textContent; btn.appendChild(strong); if(parts.length){const span=document.createElement("span"); span.textContent=parts.join(" · "); btn.appendChild(span);} btn.addEventListener("click",function(){chooseCustomer(o.value,o.textContent);}); cResults.appendChild(btn); shown++;}); if(q&&shown===0){const div=document.createElement("div"); div.className="w-spot-live-empty"; div.textContent="Kein passender Kunde gefunden"; cResults.appendChild(div);}} if(cInput){cInput.addEventListener("input",function(){if(cSelect)cSelect.value=""; if(cSelected)cSelected.textContent="Kein Kunde ausgewählt"; syncContacts(); renderCustomers();}); cInput.addEventListener("focus",renderCustomers);} if(cClear){cClear.addEventListener("click",function(){chooseCustomer("",""); if(cInput)cInput.focus();});} document.addEventListener("click",function(ev){const box=document.getElementById("spotQuickCustomerLiveWrap"); if(box&&!box.contains(ev.target)){clearResults();}}); if(cSelected)cSelected.textContent=customerLabel(); if(contact){const source=document.createElement("select"); source.id="spotQuickContactSource"; source.style.display="none"; Array.prototype.slice.call(contact.options).forEach(function(o){if(o.dataset.customerId)source.appendChild(o.cloneNode(true));}); contact.parentNode.appendChild(source); syncContacts();}})();</script>';
        echo \App\Services\SpotPriceRequestRenderer::formScript('spotQuickRequestType');
        page_end(); exit;
    }

    public function create(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); csrf_check(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        try {
            $payload = \App\Services\SpotPriceRequestService::payloadFromPost([]);
            $dispatchers = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['spot_dispatcher_user_ids'] ?? [])), static fn($v)=>$v>0)));
            $customerId = (int)($_POST['spot_customer_id'] ?? 0);
            $contactId = (int)($_POST['spot_customer_contact_id'] ?? 0);
            if ($customerId <= 0) {
                $customerId = 0;
                $contactId = 0;
            } elseif ($contactId > 0) {
                $chk = $pdo->prepare('SELECT COUNT(*) FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                $chk->execute([':id'=>$contactId, ':customer_id'=>$customerId]);
                if ((int)$chk->fetchColumn() <= 0) {
                    throw new RuntimeException('Der ausgewählte Ansprechpartner gehört nicht zum ausgewählten Kunden. Bitte Kunde und Ansprechpartner neu auswählen.');
                }
            }
            $id = \App\Services\SpotPriceRequestService::create($pdo, null, null, $payload, $dispatchers, $customerId ?: null, $contactId ?: null, 'quick');
            if ($id <= 0 || !\App\Services\SpotPriceRequestService::full($pdo, $id)) {
                throw new RuntimeException('Preisanfrage wurde angelegt, konnte aber unmittelbar danach nicht geladen werden. Bitte Tabellenstruktur und Datenbankverbindung prüfen.');
            }
            redirect('/admin/offers/price-requests/show?id='.$id.'&saved=1');
        } catch (Throwable $e) {
            http_response_code(500); page_start('Preisanfrage konnte nicht gespeichert werden'); echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers/price-requests/create">Zurück</a></p>'; page_end(); exit;
        }
    }

    public function edit(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $id=(int)($_GET['id'] ?? 0);
        $r=\App\Services\SpotPriceRequestService::full($pdo,$id);
        if(!$r){http_response_code(404); page_start('Preisanfrage nicht gefunden'); echo '<div class="uk-alert-danger" uk-alert>Preisanfrage nicht gefunden.</div>'; page_end(); exit;}
        $payload=(array)($r['payload'] ?? []);
        $type=strtolower((string)($payload['type'] ?? $r['request_type'] ?? 'ltl'));
        $type=\App\Services\SpotPriceRequestService::typeNormalize($type);
        $ltlRelations=$type!=='ftl' ? \App\Services\SpotPriceRequestService::formRelations($payload,$type) : [];
        $ftlRelations=$type==='ftl' ? \App\Services\SpotPriceRequestService::formRelations($payload,'ftl') : [];
        $selectedCustomerId=(int)($r['customer_id'] ?? 0);
        $selectedContactId=(int)($r['customer_contact_id'] ?? 0);
        $customers=[];
        try {
            $customerNumberExpr = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'customer_number') ? 'customer_number' : (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'main_customer_number') ? 'main_customer_number' : '""');
            $cityExpr = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'customers', 'city') ? 'city' : '""';
            $customers = $pdo->query('SELECT id, name, '.$customerNumberExpr.' AS customer_number, '.$cityExpr.' AS city FROM customers ORDER BY name LIMIT 2500')->fetchAll() ?: [];
        } catch (Throwable) {}
        $customerContacts=[];
        try { $customerContacts = $pdo->query('SELECT id, customer_id, CONCAT_WS(" ", first_name, last_name) AS name, email, phone, mobile FROM customer_contacts WHERE COALESCE(status,"active") IN ("active","invited","") ORDER BY last_name, first_name LIMIT 5000')->fetchAll() ?: []; } catch (Throwable) {}
        $dispatcherUsers=\App\Services\SpotPriceRequestService::dispatcherUsers($pdo);
        $selectedDispatchers=[];
        foreach((array)($r['dispatchers'] ?? []) as $d){ $selectedDispatchers[(int)($d['user_id'] ?? 0)] = true; }
        $currentStatus = (string)($r['status_code'] ?? 'submitted');
        if (!isset(\App\Services\SpotPriceRequestService::statuses()[$currentStatus])) { $currentStatus = 'submitted'; }
        $currentDispatcherPrice = trim((string)($r['dispatcher_price'] ?? ''));
        $currentDispatcherNote = trim((string)($r['dispatcher_note'] ?? ''));
        page_start('Preisanfrage bearbeiten', 'Tagespreis-Preisanfrage vollständig bearbeiten.');
        echo '<style>.w-spot-live-wrap{position:relative}.w-spot-live-results{display:none;position:absolute;z-index:50;left:0;right:0;top:calc(100% + 6px);background:#fff;border:1px solid #dfe5ed;border-radius:14px;box-shadow:0 18px 42px rgba(17,20,41,.16);padding:6px;max-height:285px;overflow:auto}.w-spot-live-results.is-open{display:block}.w-spot-live-result{display:block;width:100%;border:0;background:transparent;text-align:left;border-radius:10px;padding:10px 11px;cursor:pointer}.w-spot-live-result:hover,.w-spot-live-result:focus{background:#f1f6ea;outline:none}.w-spot-live-result strong{display:block;color:#111429}.w-spot-live-result span{display:block;color:#667085;font-size:.82rem;margin-top:2px}.w-spot-selected-value{margin-top:6px;color:#667085;font-size:.82rem}.w-spot-live-empty{padding:10px;color:#667085;font-size:.88rem}.w-spot-contact-disabled{opacity:.65}</style>';
        echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">Preisanfrage bearbeiten</h2><p class="w-card-subtitle uk-margin-small-top">#'.$id.' · '.e((string)$r['title']).'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/price-requests/show?id='.$id.'"><span uk-icon="search"></span> Öffnen</a><a class="uk-button uk-button-default" href="/admin/offers/price-requests"><span uk-icon="list"></span> Übersicht</a></div></div>';
        echo '<div class="uk-alert-primary" uk-alert><strong>Bearbeitungsmodus aktiv.</strong> Anfragedaten, Disponenten und Preisantwort können in einem Schritt gepflegt werden.</div>';
        echo '<form method="post" action="/admin/offers/price-requests/update" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-3@m"><label>Kunde optional</label><div class="w-spot-live-wrap" id="spotQuickCustomerLiveWrap"><input class="uk-input" id="spotQuickCustomerSearch" type="search" autocomplete="off" placeholder="Kein Kunde oder Kunde suchen …"><div class="w-spot-live-results" id="spotQuickCustomerResults"></div><div class="w-spot-selected-value" id="spotQuickCustomerSelected">Kein Kunde ausgewählt</div><select class="w-lead-hidden-select" name="spot_customer_id" id="spotQuickCustomer"><option value="">Kein Kunde</option>';
        foreach($customers as $c){ $meta = trim(((string)($c['customer_number'] ?? '') !== '' ? (string)$c['customer_number'] : '') . (((string)($c['city'] ?? '') !== '') ? ' · '.(string)$c['city'] : '')); echo '<option value="'.(int)$c['id'].'" data-search="'.e((string)$c['name'].' '.$meta).'"'.selected((string)$selectedCustomerId,(string)(int)$c['id']).'>'.e((string)$c['name']).($meta!==''?' · '.e($meta):'').'</option>'; }
        echo '</select></div><div class="uk-margin-small-top"><button type="button" class="uk-button uk-button-default uk-button-small" id="spotQuickCustomerClear"><span uk-icon="close"></span> Ohne Kunde</button></div></div>';
        echo '<div class="uk-width-1-3@m"><label>Ansprechpartner</label><select class="uk-select" name="spot_customer_contact_id" id="spotQuickContact"'.($selectedCustomerId>0?'':' disabled').'><option value="">'.($selectedCustomerId>0?'Kein Ansprechpartner':'Zuerst Kunde auswählen').'</option>';
        foreach(\App\Services\PersonNameService::forList($customerContacts) as $cc){ $name=trim((string)($cc['name'] ?? '')); $email=trim((string)($cc['email'] ?? '')); $phone=trim((string)($cc['phone'] ?? '')); $mobile=trim((string)($cc['mobile'] ?? '')); $metaParts=array_filter([$email,$phone,$mobile],static fn($v)=>$v!==''); $label=$name!==''?$name:($email!==''?$email:('Kontakt #'.(int)$cc['id'])); echo '<option value="'.(int)$cc['id'].'" data-customer-id="'.(int)$cc['customer_id'].'" data-base-label="'.e($label).'" data-meta="'.e(implode(' · ',$metaParts)).'"'.selected((string)$selectedContactId,(string)(int)$cc['id']).'>'.e($label).'</option>'; }
        echo '</select><div class="w-small w-muted uk-margin-small-top" id="spotQuickContactHint">'.($selectedCustomerId>0?'Ansprechpartner des gewählten Kunden.':'Ohne Kunde wird kein Ansprechpartner ausgewählt.').'</div></div>';
        echo '<div class="uk-width-1-3@m"><label>Art der Tagespreis-Anfrage</label><select class="uk-select" name="spot_request_type" id="spotQuickRequestType">'.\App\Services\SpotPriceRequestRenderer::typeOptionsHtml($type).'</select></div>';
        echo '<div class="uk-width-1-4@m"><label>Ladedatum von</label><input class="uk-input" type="date" name="spot_request_loading_date_from" value="'.e((string)($payload['loading_date_from'] ?? '')).'"></div><div class="uk-width-1-4@m"><label>Ladedatum bis / Zeitraum</label><input class="uk-input" type="date" name="spot_request_loading_date_to" value="'.e((string)($payload['loading_date_to'] ?? '')).'"></div><div class="uk-width-1-2@m"><label>Laufzeit</label><input class="uk-input" name="spot_request_transit_time" value="'.e((string)($payload['transit_time'] ?? '')).'" placeholder="z. B. 24–48h / nach Vereinbarung"></div>';
        echo \App\Services\SpotPriceRequestRenderer::ltlPositionsHtml(\App\Services\LoadEquipmentCatalogService::labels($pdo), $ltlRelations);
        echo \App\Services\SpotPriceRequestRenderer::ftlFormHtml($ftlRelations);
        echo '<div class="uk-width-1-1"><label>Zusätzliche Information für die Disposition</label><textarea class="uk-textarea" data-editorjs="off" rows="4" name="spot_request_note" placeholder="Original-Mail/Fakten des Kunden, Ware, Einschränkungen, Fixtermin …">'.e((string)($payload['note'] ?? '')).'</textarea></div>';
        $currentCalculatedPrice = \App\Services\SpotPriceRequestService::priceSummary($r);
        echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-spot-section-card"><div class="w-actionbar uk-margin-remove"><div><h4 class="uk-margin-remove">Preisantwort</h4><div class="w-small w-muted uk-margin-small-top">Die Preisantwort wird automatisch aus Einzelpreis mal Anzahl je LTL-/Stückgut-Position bzw. FTL-Relation berechnet.</div></div></div><div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-4@m"><label>Status</label><select class="uk-select" name="status_code">'; foreach(\App\Services\SpotPriceRequestService::statuses() as $k=>$l){echo '<option value="'.e($k).'"'.selected($currentStatus,$k).'>'.e($l).'</option>'; } echo '</select></div><div class="uk-width-1-3@m"><label>Berechnete Preisantwort</label><input class="uk-input uk-text-right js-spot-calculated-price" value="'.e($currentCalculatedPrice !== '' ? $currentCalculatedPrice : 'Noch keine Positionspreise erfasst').'" readonly></div><div class="uk-width-1-1"><label>Antwort / Notiz der Disposition</label><textarea class="uk-textarea" data-editorjs="off" rows="4" name="dispatcher_note" placeholder="Gültigkeit, Einschränkungen, Hinweise …">'.e($currentDispatcherNote).'</textarea></div></div></div></div>';
        echo '<div class="uk-width-1-1"><label>Disponenten auswählen *</label><div class="uk-grid-small uk-child-width-1-3@m" uk-grid>';
        foreach(\App\Services\PersonNameService::forList($dispatcherUsers) as $du){ $duEmail=trim((string)($du['email'] ?? '')); $duId=(int)$du['id']; echo '<label class="uk-card uk-card-default uk-card-body w-spot-dispatcher-choice"><input class="uk-checkbox" type="checkbox" name="spot_dispatcher_user_ids[]" value="'.$duId.'"'.(!empty($selectedDispatchers[$duId])?' checked':'').'> <strong>'.e((string)($du['name'] ?: $duEmail)).'</strong>'.($duEmail!==''?'<div class="w-small w-muted">'.e($duEmail).'</div>':'').'</label>'; }
        if(!$dispatcherUsers){ echo '<div class="uk-width-1-1"><div class="uk-alert-warning" uk-alert>Keine Disponenten gefunden. Bitte einem User die Rolle Disponent zuweisen.</div></div>'; }
        echo '</div></div><div class="uk-width-1-1 uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div class="w-small w-muted">Preisantwort = Summe aus Einzelpreis × Anzahl.</div><button class="uk-button w-primary"><span uk-icon="check"></span> Preisanfrage speichern</button></div></div></form>';
        echo '<script>(function(){function norm(v){return String(v||"").toLocaleLowerCase("de-DE").normalize("NFD").replace(/[\u0300-\u036f]/g,"").trim();}const cInput=document.getElementById("spotQuickCustomerSearch"), cSelect=document.getElementById("spotQuickCustomer"), cResults=document.getElementById("spotQuickCustomerResults"), cSelected=document.getElementById("spotQuickCustomerSelected"), cClear=document.getElementById("spotQuickCustomerClear"), contact=document.getElementById("spotQuickContact"), contactHint=document.getElementById("spotQuickContactHint"); function customerLabel(){const opt=cSelect&&cSelect.options[cSelect.selectedIndex]; return opt&&opt.value ? opt.text : "Kein Kunde ausgewählt";} function clearResults(){if(cResults){cResults.innerHTML="";cResults.classList.remove("is-open");}} function syncContacts(){if(!cSelect||!contact)return; const cid=cSelect.value; const existing=contact.value; contact.innerHTML=""; if(!cid){contact.disabled=true; contact.classList.add("w-spot-contact-disabled"); const opt=document.createElement("option"); opt.value=""; opt.textContent="Zuerst Kunde auswählen"; contact.appendChild(opt); if(contactHint)contactHint.textContent="Ohne Kunde wird kein Ansprechpartner ausgewählt."; return;} contact.disabled=false; contact.classList.remove("w-spot-contact-disabled"); const first=document.createElement("option"); first.value=""; first.textContent="Kein Ansprechpartner"; contact.appendChild(first); let count=0; const source=document.getElementById("spotQuickContactSource"); const opts=source?Array.prototype.slice.call(source.options):[]; opts.forEach(function(o){if(o.dataset.customerId!==cid)return; const clone=o.cloneNode(true); const meta=o.dataset.meta||""; clone.textContent=(o.dataset.baseLabel||o.textContent)+(meta?" · "+meta:""); contact.appendChild(clone); count++;}); if(existing){contact.value=existing;} if(contact.selectedIndex<0||!contact.value){contact.value="";} if(contactHint)contactHint.textContent=count?count+" Ansprechpartner dieses Kunden verfügbar.":"Für diesen Kunden sind keine Ansprechpartner angelegt.";} function chooseCustomer(value,label){if(!cSelect)return; cSelect.value=value||""; if(cInput)cInput.value=value?label:""; if(cSelected)cSelected.textContent=value?label:"Kein Kunde ausgewählt"; clearResults(); syncContacts();} function renderCustomers(){if(!cInput||!cSelect||!cResults)return; const q=norm(cInput.value); const opts=Array.prototype.slice.call(cSelect.options).filter(o=>o.value); let shown=0; cResults.innerHTML=""; cResults.classList.add("is-open"); if(!q){const none=document.createElement("button"); none.type="button"; none.className="w-spot-live-result"; none.innerHTML="<strong>Kein Kunde</strong><span>Preisanfrage ohne Kundenbezug führen</span>"; none.addEventListener("click",function(){chooseCustomer("","");}); cResults.appendChild(none);} opts.forEach(function(o){const hay=norm((o.dataset.search||"")+" "+o.textContent); if(q&&hay.indexOf(q)===-1)return; if(shown>=14)return; const btn=document.createElement("button"); btn.type="button"; btn.className="w-spot-live-result"; const parts=String(o.textContent||"").split(" · "); const strong=document.createElement("strong"); strong.textContent=parts.shift()||o.textContent; btn.appendChild(strong); if(parts.length){const span=document.createElement("span"); span.textContent=parts.join(" · "); btn.appendChild(span);} btn.addEventListener("click",function(){chooseCustomer(o.value,o.textContent);}); cResults.appendChild(btn); shown++;}); if(q&&shown===0){const div=document.createElement("div"); div.className="w-spot-live-empty"; div.textContent="Kein passender Kunde gefunden"; cResults.appendChild(div);}} if(cInput){cInput.addEventListener("input",function(){if(cSelect)cSelect.value=""; if(cSelected)cSelected.textContent="Kein Kunde ausgewählt"; syncContacts(); renderCustomers();}); cInput.addEventListener("focus",renderCustomers);} if(cClear){cClear.addEventListener("click",function(){chooseCustomer("",""); if(cInput)cInput.focus();});} document.addEventListener("click",function(ev){const box=document.getElementById("spotQuickCustomerLiveWrap"); if(box&&!box.contains(ev.target)){clearResults();}}); if(contact){const source=document.createElement("select"); source.id="spotQuickContactSource"; source.style.display="none"; Array.prototype.slice.call(contact.options).forEach(function(o){if(o.dataset.customerId)source.appendChild(o.cloneNode(true));}); contact.parentNode.appendChild(source); syncContacts();} if(cSelected)cSelected.textContent=customerLabel(); if(cInput&&cSelect&&cSelect.value){cInput.value=customerLabel();}})();</script>';
        echo \App\Services\SpotPriceRequestRenderer::formScript('spotQuickRequestType');
        page_end(); exit;
    }

    public function update(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); csrf_check(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $id=(int)($_POST['id'] ?? 0); $r=\App\Services\SpotPriceRequestService::full($pdo,$id); if(!$r){redirect('/admin/offers/price-requests');}
        try {
            $payload=\App\Services\SpotPriceRequestService::payloadFromPost((array)($r['payload'] ?? []));
            $dispatchers=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['spot_dispatcher_user_ids'] ?? [])),static fn($v)=>$v>0)));
            $customerId=(int)($_POST['spot_customer_id'] ?? 0);
            $contactId=(int)($_POST['spot_customer_contact_id'] ?? 0);
            if($customerId<=0){$customerId=0;$contactId=0;}
            elseif($contactId>0){$chk=$pdo->prepare('SELECT COUNT(*) FROM customer_contacts WHERE id=:id AND customer_id=:customer_id LIMIT 1'); $chk->execute([':id'=>$contactId, ':customer_id'=>$customerId]); if((int)$chk->fetchColumn()<=0){throw new RuntimeException('Der ausgewählte Ansprechpartner gehört nicht zum ausgewählten Kunden. Bitte Kunde und Ansprechpartner neu auswählen.');}}
            \App\Services\SpotPriceRequestService::update($pdo,$id,$payload,$dispatchers,$customerId ?: null,$contactId ?: null);
            $status=trim((string)($_POST['status_code'] ?? ($r['status_code'] ?? 'submitted')));
            if(!isset(\App\Services\SpotPriceRequestService::statuses()[$status])){$status='submitted';}
            $note=trim((string)($_POST['dispatcher_note'] ?? ''));
            $payloadHasPrice = \App\Services\SpotPriceRequestService::payloadPricesComplete($payload);
            $price=$payloadHasPrice ? \App\Services\SpotPriceRequestService::calculatedPriceSummary($payload) : '';
            if($status==='submitted' && ($note!=='' || $payloadHasPrice)){$status='answered';}
            $responseChanged = $status !== (string)($r['status_code'] ?? '') || $price !== trim((string)($r['dispatcher_price'] ?? '')) || $note !== trim((string)($r['dispatcher_note'] ?? ''));
            $responded = ($status==='answered' || $note!=='' || $payloadHasPrice) && $responseChanged;
            $sql='UPDATE spot_price_requests SET status_code=:status, dispatcher_price=:price, dispatcher_note=:note, updated_by=:uid, updated_at=NOW()'.($responded?', responded_by=:uid2, responded_at=NOW()':'').' WHERE id=:id';
            $params=[':status'=>$status, ':price'=>$price, ':note'=>$note, ':uid'=>current_user_id(), ':id'=>$id];
            if($responded){$params[':uid2']=current_user_id();}
            $oldStatus=(string)($r['status_code'] ?? 'submitted');
            $pdo->prepare($sql)->execute($params);
            \App\Services\SpotPriceRequestService::notifyCreatorStatus($pdo, $id, $oldStatus, $status, 'update');
            redirect('/admin/offers/price-requests/show?id='.$id.'&saved=1&request_updated=1');
        } catch (Throwable $e) {
            http_response_code(500); page_start('Preisanfrage konnte nicht aktualisiert werden'); echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers/price-requests/edit?id='.$id.'">Zurück zur Bearbeitung</a></p>'; page_end(); exit;
        }
    }

    public function delete(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); csrf_check(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            page_start('Zugriff verweigert', 'Nur Superadmins dürfen Preisanfragen löschen.');
            echo '<div class="uk-alert-danger" uk-alert>Nur Superadmins dürfen Preisanfragen löschen.</div><p><a class="uk-button uk-button-default" href="/admin/offers/price-requests">Zur Übersicht</a></p>';
            page_end(); exit;
        }
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        try {
            $deleted = \App\Services\SpotPriceRequestService::delete($pdo, $id);
            redirect('/admin/offers/price-requests'.($deleted ? '?deleted=1' : '?delete_missing=1'));
        } catch (Throwable $e) {
            http_response_code(500);
            page_start('Preisanfrage konnte nicht gelöscht werden');
            echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers/price-requests/show?id='.$id.'">Zurück</a></p>';
            page_end(); exit;
        }
    }

    public function reject(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $id=(int)(($_POST['id'] ?? $_GET['id'] ?? 0));
        $r=\App\Services\SpotPriceRequestService::full($pdo,$id);
        if(!$r){http_response_code(404); page_start('Preisanfrage nicht gefunden'); echo '<div class="uk-alert-danger" uk-alert>Preisanfrage nicht gefunden.</div>'; page_end(); exit;}
        if(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'){
            csrf_check();
            try {
                \App\Services\SpotPriceRequestService::saveDispatcherResponse($pdo, $id, (int)(current_user_id() ?: 0), 'rejected', '', trim((string)($_POST['response_note'] ?? '')), (array)($r['payload'] ?? []));
                try{Audit::log('spot.price_request.rejected',current_user_id(),'spot_price_request',(string)$id,[]);}catch(Throwable){}
                redirect('/admin/offers/price-requests/show?id='.$id.'&status_rejected=1');
            } catch (Throwable $e) {
                http_response_code(500); page_start('Preisanfrage konnte nicht abgelehnt werden'); echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers/price-requests/show?id='.$id.'">Zurück</a></p>'; page_end(); exit;
            }
        }
        page_start('Preisanfrage ablehnen', 'Statusänderung ohne Bearbeitungsmaske');
        echo '<div class="uk-card uk-card-default uk-card-body w-card"><h2 class="uk-margin-small-bottom">Preisanfrage ablehnen?</h2><p class="w-muted">Ihre Antwort zur Preisanfrage <strong>#'.$id.'</strong> wird als <strong>Abgelehnt</strong> gespeichert. Die Preisanfrage bleibt für andere Empfänger offen.</p><form method="post" action="/admin/offers/price-requests/reject">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><div class="uk-margin"><label>Notiz optional</label><textarea class="uk-textarea" data-editorjs="off" rows="4" name="response_note"></textarea></div><button class="uk-button uk-button-danger" type="submit"><span uk-icon="ban"></span> Meine Antwort ablehnen</button> <a class="uk-button uk-button-default" href="/admin/offers/price-requests/show?id='.$id.'">Abbrechen</a></form></div>';
        page_end(); exit;
    }

    public function show(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $id=(int)($_GET['id'] ?? 0); $r=\App\Services\SpotPriceRequestService::full($pdo,$id); if(!$r){http_response_code(404); page_start('Preisanfrage nicht gefunden'); echo '<div class="uk-alert-danger" uk-alert>Preisanfrage nicht gefunden.</div>'; page_end(); exit;}
        $payload = is_array($r['payload'] ?? null) ? $r['payload'] : [];
        $loadSecuringHtml = LoadSecuringService::snapshotHtml((array)($payload['load_securing'] ?? []));
        $typeLabel = \App\Services\SpotPriceRequestService::typeLabel((string)($r['request_type'] ?? ($payload['type'] ?? 'ltl')));
        $statusLabel = \App\Services\SpotPriceRequestService::statusLabel((string)$r['status_code']);
        $routeLabel = trim(\App\Services\SpotPriceRequestService::routeLabel($payload));
        $responseCounts = \App\Services\SpotPriceRequestService::responseCounts($r);
        $priceLabel = $responseCounts['answered'].' Preisantwort'.($responseCounts['answered'] === 1 ? '' : 'en');
        $offerLabel = trim((string)($r['offer_number'] ?? '')) !== '' ? (string)$r['offer_number'] : 'noch keinem Angebot zugeordnet';
        $expected = \App\Services\SpotPriceRequestService::expectedPriceCount($payload);
        $filled = count(\App\Services\SpotPriceRequestService::payloadPriceItems($payload));
        page_start('Preisanfrage Tagespreis', (string)($r['customer_name'] ?? '').' · '.e($typeLabel)); alert_saved();
        if(isset($_GET['status_rejected'])) echo '<div class="uk-alert-success" uk-alert>Ihre Antwort wurde als abgelehnt gespeichert.</div>';
        $rejectAction = '<a class="uk-button uk-button-danger" href="/admin/offers/price-requests/reject?id='.$id.'"><span uk-icon="ban"></span> Ablehnen</a>';
        echo '<div class="w-actionbar"><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/price-requests"><span uk-icon="arrow-left"></span> Preisanfragen</a></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/price-requests/edit?id='.$id.'"><span uk-icon="pencil"></span> Bearbeiten</a>'.$rejectAction.(((int)($r['offer_id'] ?? 0)>0)?'<a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$r['offer_id'].'"><span uk-icon="file-text"></span> Angebot</a>':'').(current_user_is_superadmin()?'<form method="post" action="/admin/offers/price-requests/delete" style="display:inline" onsubmit="return confirm(&quot;Preisanfrage endgültig löschen? Disponenten-Zuordnung und Mailstatus werden ebenfalls entfernt. Diese Aktion kann nicht rückgängig gemacht werden.&quot;);">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button class="uk-button uk-button-danger" type="submit"><span uk-icon="trash"></span> Löschen</button></form>':'').'</div></div>';
        echo '<div class="w-pr-detail-hero"><div class="w-pr-hero-main"><div class="w-pr-status-row"><span class="w-pr-status-chip">'.e($statusLabel).'</span><span class="w-pr-type-badge">'.e($typeLabel).'</span></div><h2>'.e((string)$r['title']).'</h2><p>'.e($routeLabel !== '' ? $routeLabel : 'Relation noch nicht vollständig angegeben').'</p></div><div class="w-pr-price-panel"><span>Antworten</span><strong>'.e($priceLabel).'</strong><small>'.e($responseCounts['rejected'].' abgelehnt · '.$responseCounts['pending'].' offen').'</small></div></div>';
        echo \App\Services\SpotPriceRequestRenderer::detailMetaHtml($r);
        echo '<div class="uk-grid-large uk-margin-top" uk-grid><div class="uk-width-2-3@m">'.\App\Services\SpotPriceRequestRenderer::detailTransportHtml($payload).($loadSecuringHtml !== '' ? '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">'.$loadSecuringHtml.'</div>' : '').'</div><div class="uk-width-1-3@m"><div class="w-pr-side-stack">'.\App\Services\SpotPriceRequestRenderer::responsePanelHtml($r).\App\Services\SpotPriceRequestRenderer::dispatchersPanelHtml($r).'<div class="w-pr-panel"><div class="w-pr-panel-head"><div><h3>Kontext</h3><p>Zuordnung und Historie.</p></div></div><div class="w-pr-context-list"><div><span>Kunde</span><strong>'.e(trim((string)($r['customer_name'] ?? '')) !== '' ? (string)$r['customer_name'] : 'ohne Kunde').'</strong></div><div><span>Angebot</span><strong>'.e($offerLabel).'</strong></div><div><span>Erstellt von</span><strong>'.e((string)($r['created_by_name'] ?? '—')).'</strong></div>'.(trim((string)($r['responded_by_name'] ?? '')) !== '' ? '<div><span>Letzte Antwort</span><strong>'.e((string)$r['responded_by_name']).'</strong></div>' : '').'</div></div></div></div></div>';
        page_end(); exit;
    }

    public function respond(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); csrf_check(); $pdo=Database::pdo(); \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $id=(int)($_POST['id'] ?? 0); $r=\App\Services\SpotPriceRequestService::full($pdo,$id); if(!$r){redirect('/admin/offers/price-requests');}
        $uid=(int)(current_user_id() ?: 0);
        $status=trim((string)($_POST['response_status'] ?? 'pending')); if(!isset(\App\Services\SpotPriceRequestService::responseStatuses()[$status])){$status='pending';}
        $payload=(array)($r['payload'] ?? []);
        $price=trim((string)($_POST['response_price'] ?? '')); $note=trim((string)($_POST['response_note'] ?? ''));
        \App\Services\SpotPriceRequestService::saveDispatcherResponse($pdo, $id, $uid, $status, $price, $note, $payload);
        redirect('/admin/offers/price-requests/show?id='.$id.'&saved=1');
    }

    public function searchForSpot(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Http\OfferBlockPrerequisites::requireEditor();
        $pdo = Database::pdo();
        \App\Services\SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $offerId = (int)($_GET['offer_id'] ?? 0);
        $blockInstanceId = (int)($_GET['block_instance_id'] ?? $_GET['id'] ?? 0);
        if ($offerId <= 0 || $blockInstanceId <= 0) { redirect('/admin/offers'); }
    
        $defaultTextAlignSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_text_align') ? ', ob.default_text_align, ob.default_text_align AS library_default_text_align' : ', NULL AS default_text_align, NULL AS library_default_text_align';
        $defaultDataSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_data_json') ? ', ob.default_data_json AS library_default_data_json' : ', NULL AS library_default_data_json';
        $defaultPageSelect = '';
        $defaultPageSelect .= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_page_break_before') ? ', ob.default_page_break_before AS library_default_page_break_before' : ', 0 AS library_default_page_break_before';
        $defaultPageSelect .= \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_page_break_after') ? ', ob.default_page_break_after AS library_default_page_break_after' : ', 0 AS library_default_page_break_after';
        $libraryGroupSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'group_code') ? ', ob.group_code AS library_group_code' : ', NULL AS library_group_code';
        $libraryDisplaySelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'default_display_number') ? ', ob.default_display_number AS library_default_display_number' : ', NULL AS library_default_display_number';
        $libraryStructureSelect = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks', 'structure_area_key') ? ', ob.structure_area_key AS library_structure_area_key' : ', NULL AS library_structure_area_key';
        $stmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.block_type, ob.description AS library_description, ob.config_json, ob.default_content AS library_default_content, ob.default_title AS library_default_title, ob.sort_order AS library_sort_order, ob.is_required'.$defaultTextAlignSelect.$defaultDataSelect.$defaultPageSelect.$libraryGroupSelect.$libraryDisplaySelect.$libraryStructureSelect.', g.name AS group_name FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id LEFT JOIN offer_block_groups g ON g.code=obi.group_code WHERE obi.id=:id AND obi.offer_id=:offer_id AND obi.is_enabled=1 LIMIT 1');
        $stmt->execute([':id'=>$blockInstanceId, ':offer_id'=>$offerId]);
        $block = $stmt->fetch();
        if (!$block) { redirect('/admin/offers/show?id='.$offerId); }
        if (\App\Services\OfferBlockEditorRegistry::kind($block) !== 'freight_spot') { redirect('/admin/offers/block-edit/?offer_id='.$offerId.'&id='.$blockInstanceId.'&spot_takeover_error=invalid_target'); }
    
        $options = \App\Services\SpotPriceRequestService::offerBlockOptions($pdo, $offerId);
        page_start('Schnell-Preisanfrage suchen', 'Geeignete Tagespreis-Preisanfrage auswählen und direkt in den Frachtkosten-SPOT-Baustein übernehmen.');
        echo '<style>.w-spot-search-hero{background:#fff;border:1px solid #e8edf3;border-radius:18px;padding:18px 20px;margin-bottom:16px}.w-spot-search-input{height:48px;border-radius:14px}.w-spot-search-toolbar{display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap}.w-spot-search-count{color:#667085;font-size:.9rem}.w-spot-search-list{display:grid;gap:10px}.w-spot-search-card{display:flex;justify-content:space-between;gap:16px;align-items:stretch;background:#fff;border:1px solid #e6ebf2;border-radius:16px;padding:14px 15px;box-shadow:0 8px 22px rgba(17,20,41,.04)}.w-spot-search-card.is-ready{border-left:4px solid #82BC21}.w-spot-search-card.is-pending{opacity:.72}.w-spot-search-main{min-width:0;flex:1}.w-spot-search-kicker{display:flex;gap:7px;flex-wrap:wrap;margin-bottom:5px}.w-spot-search-kicker span{font-size:.72rem;line-height:1;background:#f3f6f9;border-radius:999px;padding:5px 8px;color:#4f5f72;font-weight:700}.w-spot-search-card h3{font-size:1rem;line-height:1.3;margin:0 0 9px;color:#111429}.w-spot-search-meta{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px 12px}.w-spot-search-meta span{font-size:.84rem;color:#667085;min-width:0}.w-spot-search-meta strong{display:block;color:#111429;font-size:.72rem;text-transform:uppercase;letter-spacing:.03em;margin-bottom:1px}.w-spot-search-actions{display:flex;flex-direction:column;gap:8px;align-items:stretch;justify-content:center;min-width:145px}.w-spot-search-apply-form{margin:0}.w-spot-search-empty{display:none}.w-spot-search-empty.is-visible{display:block}@media(max-width:900px){.w-spot-search-card{display:block}.w-spot-search-actions{margin-top:12px;flex-direction:row}.w-spot-search-meta{grid-template-columns:1fr}}</style>';
        $closeFallbackUrl = '/admin/offers/block-edit/?offer_id='.$offerId.'&id='.$blockInstanceId;
        echo '<div class="w-actionbar"><div><h2 class="w-card-title uk-margin-remove">Schnell-Preisanfrage suchen</h2><p class="w-card-subtitle uk-margin-small-top">Livesuche nach Kunde, Relation, PLZ, Preis, Anfrageart, Status oder Angebotsnummer. Mit <strong>Übernehmen</strong> wird die Anfrage in das Ursprungsangebot übernommen und dieses Fenster geschlossen.</p></div><div class="w-actions"><button type="button" class="uk-button uk-button-default" onclick="if(window.opener&amp;&amp;!window.opener.closed){window.close();}else{location.href=&quot;'.e($closeFallbackUrl).'&quot;;}"><span uk-icon="close"></span> Fenster schließen</button></div></div>';
        echo '<section class="w-spot-search-hero"><div class="w-spot-search-toolbar"><div style="flex:1;min-width:260px"><input class="uk-input w-spot-search-input" type="search" id="spotRequestLiveSearch" autocomplete="off" placeholder="Suchen: Kunde, PLZ, Relation, Preis, Stückgut, LTL, FTL …"></div><div class="w-spot-search-count" id="spotRequestLiveCount">'.count($options).' Preisanfragen</div></div></section>';
        echo '<div class="w-spot-search-list" id="spotRequestSearchList">';
        if ($options) { foreach ($options as $r) { echo \App\Services\SpotPriceRequestRenderer::searchCardHtml($r, $offerId, $blockInstanceId); } }
        echo '</div><div class="w-empty w-spot-search-empty" id="spotRequestSearchEmpty">Keine passende Schnell-Preisanfrage gefunden.</div>';
        if (!$options) { echo '<div class="w-empty">Noch keine Schnell-Preisanfragen vorhanden. Tagespreis-Anfragen werden unter Angebote → Preisanfragen erstellt.</div>'; }
        echo '<script>(function(){const input=document.getElementById("spotRequestLiveSearch"), list=document.getElementById("spotRequestSearchList"), count=document.getElementById("spotRequestLiveCount"), empty=document.getElementById("spotRequestSearchEmpty"); if(!input||!list)return; const cards=[].slice.call(list.querySelectorAll(".w-spot-search-card")); function norm(v){return String(v||"").toLocaleLowerCase("de-DE").normalize("NFD").replace(/[\\u0300-\\u036f]/g,"").trim();} function run(){const q=norm(input.value); let visible=0; cards.forEach(function(card){const hay=norm(card.getAttribute("data-search")||card.textContent||""); const ok=!q||hay.indexOf(q)!==-1; card.style.display=ok?"":"none"; if(ok)visible++;}); if(count)count.textContent=visible+" von "+cards.length+" Preisanfragen"; if(empty)empty.classList.toggle("is-visible", visible===0&&cards.length>0);} input.addEventListener("input",run); run();})();</script>';
        page_end(); exit;
    }

    public function applyToSpotBlock(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireEditor(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $blockInstanceId = (int)($_POST['block_instance_id'] ?? $_POST['id'] ?? 0);
        $requestId = (int)($_POST['spot_request_id'] ?? 0);
        $result = \App\Services\SpotPriceRequestService::applyToBlock($pdo, $offerId, $blockInstanceId, $requestId, $_POST);
        if (($result['error'] ?? '') === 'invalid_target') { redirect('/admin/offers'); }
        $targetUrl = \App\Services\SpotPriceRequestService::applyRedirectUrl($offerId, $blockInstanceId, $result, $requestId);
        if (!empty($_POST['popup'])) {
            page_start(!empty($result['ok']) ? 'Preisanfrage übernommen' : 'Übernahme nicht möglich', 'Fenster wird geschlossen.');
            echo '<div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title uk-margin-remove">'.(!empty($result['ok']) ? 'Preisanfrage übernommen' : 'Übernahme nicht möglich').'</h2><p class="w-card-subtitle uk-margin-small-top">Das Angebotsfenster wird aktualisiert. Dieses Fenster schließt sich automatisch.</p><p><a class="uk-button w-primary" href="'.e($targetUrl).'" target="_blank" rel="noopener">Angebotsbaustein öffnen</a></p></div>';
            echo '<script>(function(){var u='.json_encode($targetUrl).'; if(window.opener && !window.opener.closed){try{window.opener.location.href=u;}catch(e){} setTimeout(function(){window.close();},250);}else{window.location.href=u;}})();</script>';
            page_end(); exit;
        }
        redirect($targetUrl);
    }

}
