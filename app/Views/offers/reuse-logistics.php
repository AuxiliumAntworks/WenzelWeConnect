<?php
declare(strict_types=1);

$source = (array)($preview['source'] ?? []);
$blocks = (array)($preview['blocks'] ?? []);
page_start('Logistik übernehmen', 'In ein bestehendes Angebot eines anderen Unternehmens importieren');
?>
<style>
.w-logistics-reuse{max-width:980px;margin:0 auto;padding:24px}.w-logistics-reuse__hero{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:24px;align-items:start;padding:28px;border:1px solid #dce3ea;border-radius:20px;background:linear-gradient(145deg,#fff 0%,#f7faf4 100%);box-shadow:0 18px 45px rgba(17,20,41,.07)}.w-logistics-reuse__kicker{margin:0 0 7px;color:#69a315;font-size:12px;font-weight:800;letter-spacing:.13em;text-transform:uppercase}.w-logistics-reuse h1{margin:0;color:#111429;font-size:clamp(25px,4vw,38px);line-height:1.08}.w-logistics-reuse__lead{max-width:700px;margin:12px 0 0;color:#5f6b7a;font-size:16px;line-height:1.55}.w-logistics-reuse__source{min-width:210px;padding:15px 17px;border-radius:14px;background:#111429;color:#fff}.w-logistics-reuse__source small,.w-logistics-reuse__source strong{display:block}.w-logistics-reuse__source small{color:#b8c1cf;font-size:11px;letter-spacing:.09em;text-transform:uppercase}.w-logistics-reuse__source strong{margin-top:4px;font-size:17px}.w-logistics-reuse__panel{margin-top:18px;padding:24px;border:1px solid #dce3ea;border-radius:18px;background:#fff}.w-logistics-reuse__facts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:18px 0}.w-logistics-reuse__fact{padding:14px;border:1px solid #e4e9ef;border-radius:12px;background:#f8fafc}.w-logistics-reuse__fact strong,.w-logistics-reuse__fact span{display:block}.w-logistics-reuse__fact strong{font-size:22px;color:#111429}.w-logistics-reuse__fact span{margin-top:2px;color:#697586;font-size:12px}.w-customer-picker{position:relative}.w-customer-picker__results{position:absolute;z-index:30;top:100%;right:0;left:0;max-height:290px;margin-top:6px;overflow:auto;border:1px solid #d7dee7;border-radius:12px;background:#fff;box-shadow:0 16px 40px rgba(17,20,41,.15)}.w-customer-picker__result{display:block;width:100%;padding:12px 14px;border:0;border-bottom:1px solid #edf0f4;background:#fff;text-align:left;cursor:pointer}.w-customer-picker__result:hover,.w-customer-picker__result:focus{background:#f2f8e8;outline:0}.w-customer-picker__result strong,.w-customer-picker__result small{display:block}.w-customer-picker__result small{margin-top:2px;color:#697586}.w-logistics-reuse__notice{display:flex;gap:10px;align-items:flex-start;margin:16px 0;padding:13px 15px;border-radius:12px;background:#f2f8e8;color:#31570f}.w-logistics-reuse__actions{display:flex;justify-content:flex-end;gap:10px;margin-top:20px}.w-logistics-reuse__blocks{display:flex;flex-wrap:wrap;gap:7px;margin-top:12px}.w-logistics-reuse__block{padding:5px 9px;border-radius:999px;background:#eef2f6;color:#3e4a59;font-size:12px}.w-logistics-reuse__error{margin-bottom:18px}@media(max-width:700px){.w-logistics-reuse{padding:12px}.w-logistics-reuse__hero{grid-template-columns:1fr;padding:20px}.w-logistics-reuse__source{min-width:0}.w-logistics-reuse__panel{padding:18px}.w-logistics-reuse__facts{grid-template-columns:1fr}.w-logistics-reuse__actions{flex-direction:column-reverse}.w-logistics-reuse__actions .uk-button{width:100%}}
</style>
<main class="w-logistics-reuse">
    <?php if ($error !== ''): ?><div class="uk-alert-danger w-logistics-reuse__error" uk-alert><strong>Übernahme nicht möglich</strong><br><?= e($error) ?></div><?php endif; ?>
    <section class="w-logistics-reuse__hero">
        <div>
            <p class="w-logistics-reuse__kicker">Sichere Wiederverwendung</p>
            <h1>Logistik in bestehendes Angebot übernehmen</h1>
            <p class="w-logistics-reuse__lead">Die vollständige Logistikstruktur einschließlich Frachtkostentabellen wird als unabhängige Kopie in ein bestehendes, bearbeitbares Angebot des neuen Unternehmens importiert. Das angenommene Ausgangsangebot bleibt unverändert und gesperrt.</p>
        </div>
        <div class="w-logistics-reuse__source"><small>Ausgangsangebot</small><strong><?= e((string)($source['offer_number'] ?? ('#'.$sourceId))) ?></strong><small><?= e((string)($source['customer_name'] ?? '')) ?></small></div>
    </section>

    <section class="w-logistics-reuse__panel">
        <h2 class="uk-h3 uk-margin-remove">Übernahmeumfang</h2>
        <div class="w-logistics-reuse__facts">
            <div class="w-logistics-reuse__fact"><strong><?= (int)($preview['block_count'] ?? 0) ?></strong><span>Logistikbausteine</span></div>
            <div class="w-logistics-reuse__fact"><strong><?= (int)($preview['matrix_count'] ?? 0) ?></strong><span>Frachtkostentabellen</span></div>
            <div class="w-logistics-reuse__fact"><strong><?= (int)($preview['freight_line_count'] ?? 0) ?></strong><span>gespeicherte Frachtpreise</span></div>
        </div>
        <div class="w-logistics-reuse__blocks">
            <?php foreach ($blocks as $block): ?><span class="w-logistics-reuse__block"><?= e(trim((string)($block['title'] ?? $block['library_name'] ?? 'Logistikbaustein')) ?: 'Logistikbaustein') ?></span><?php endforeach; ?>
        </div>
    </section>

    <section class="w-logistics-reuse__panel">
        <form method="post" action="/admin/offers/reuse-logistics" id="logistics-reuse-form">
            <?= csrf_field() ?>
            <input type="hidden" name="source_id" value="<?= (int)$sourceId ?>">
            <input type="hidden" name="customer_id" id="reuse-customer-id" value="">
            <label class="uk-form-label" for="reuse-customer-search"><strong>Unternehmen des Zielangebots *</strong></label>
            <div class="w-customer-picker">
                <input class="uk-input uk-form-large" id="reuse-customer-search" type="search" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort eingeben" required aria-autocomplete="list" aria-controls="reuse-customer-results">
                <div class="w-customer-picker__results" id="reuse-customer-results" role="listbox" hidden></div>
            </div>
            <div class="uk-margin-top">
                <label class="uk-form-label" for="reuse-target-offer"><strong>Bestehendes Zielangebot *</strong></label>
                <select class="uk-select uk-form-large" name="target_offer_id" id="reuse-target-offer" required disabled>
                    <option value="">Zuerst Unternehmen auswählen</option>
                </select>
                <div class="w-small w-muted uk-margin-small-top" id="reuse-target-help">Angezeigt werden nur bearbeitbare Entwürfe und Angebote in Kalkulation.</div>
            </div>
            <div class="w-logistics-reuse__notice"><span uk-icon="lock"></span><span>Die vorhandenen Grunddaten, Kontakte, Notizen und Bausteine des Zielangebots bleiben bestehen. Die Logistikbausteine aus dem Ausgangsangebot werden vollständig ergänzt und erhalten eigene IDs.</span></div>
            <div class="w-logistics-reuse__actions">
                <a class="uk-button uk-button-default" href="/admin/offers/show?id=<?= (int)$sourceId ?>">Abbrechen</a>
                <button class="uk-button w-primary" type="submit" id="reuse-submit" disabled><span uk-icon="forward"></span> In Zielangebot importieren</button>
            </div>
        </form>
    </section>
</main>
<script>
(function(){
    const input=document.getElementById('reuse-customer-search'),hidden=document.getElementById('reuse-customer-id'),results=document.getElementById('reuse-customer-results'),target=document.getElementById('reuse-target-offer'),targetHelp=document.getElementById('reuse-target-help'),submit=document.getElementById('reuse-submit'),form=document.getElementById('logistics-reuse-form'),sourceId=<?= (int)$sourceId ?>;
    if(!input||!hidden||!results||!target||!submit||!form)return;
    let timer=0,controller=null;
    function resetTargets(label){target.innerHTML='';const option=document.createElement('option');option.value='';option.textContent=label||'Zuerst Unternehmen auswählen';target.appendChild(option);target.disabled=true;submit.disabled=true;}
    function clearSelection(){hidden.value='';resetTargets();}
    function close(){results.hidden=true;results.innerHTML='';}
    async function loadTargets(customerId){resetTargets('Zielangebote werden geladen …');try{const response=await fetch('/admin/offers/reuse-logistics-targets?source_id='+encodeURIComponent(sourceId)+'&customer_id='+encodeURIComponent(customerId),{headers:{Accept:'application/json'}});const data=await response.json();target.innerHTML='';const first=document.createElement('option');first.value='';first.textContent=data.items&&data.items.length?'Bitte Zielangebot auswählen':'Kein bearbeitbares Angebot vorhanden';target.appendChild(first);(data.items||[]).forEach(item=>{const option=document.createElement('option');option.value=String(item.id);const date=item.offer_date?new Date(item.offer_date+'T00:00:00').toLocaleDateString('de-AT'):'';option.textContent=[item.offer_number,item.title,date].filter(Boolean).join(' · ');target.appendChild(option);});target.disabled=!(data.items&&data.items.length);if(targetHelp)targetHelp.textContent=data.items&&data.items.length?'Angezeigt werden nur bearbeitbare Angebote dieses Unternehmens.':'Für dieses Unternehmen ist kein bearbeitbares Zielangebot vorhanden.';}catch(error){resetTargets('Zielangebote konnten nicht geladen werden');}}
    function choose(item){hidden.value=String(item.id);input.value=item.name+(item.number?' · '+item.number:'');close();loadTargets(item.id);}
    function render(items){results.innerHTML='';items.forEach(item=>{const button=document.createElement('button');button.type='button';button.className='w-customer-picker__result';button.setAttribute('role','option');const strong=document.createElement('strong'),small=document.createElement('small');strong.textContent=item.name||item.display;small.textContent=item.subline||'';button.append(strong,small);button.addEventListener('click',()=>choose(item));results.appendChild(button);});results.hidden=!items.length;}
    input.addEventListener('input',()=>{clearSelection();window.clearTimeout(timer);const q=input.value.trim();if(q.length<2){close();return;}timer=window.setTimeout(async()=>{if(controller)controller.abort();controller=new AbortController();try{const response=await fetch('/admin/offers/customer-search?q='+encodeURIComponent(q),{headers:{Accept:'application/json'},signal:controller.signal});const data=await response.json();render(Array.isArray(data.items)?data.items:[]);}catch(error){if(error.name!=='AbortError')close();}},180);});
    input.addEventListener('keydown',event=>{if(event.key==='Escape')close();});
    target.addEventListener('change',()=>{submit.disabled=!target.value;});
    document.addEventListener('click',event=>{if(!event.target.closest('.w-customer-picker'))close();});
    form.addEventListener('submit',event=>{if(!hidden.value){event.preventDefault();input.setCustomValidity('Bitte wählen Sie ein Unternehmen aus der Trefferliste.');input.reportValidity();return;}input.setCustomValidity('');if(!target.value){event.preventDefault();target.reportValidity();return;}submit.disabled=true;submit.textContent='Logistik wird importiert …';});
})();
</script>
<?php page_end(); ?>
