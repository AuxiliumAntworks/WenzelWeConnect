<?php declare(strict_types=1);

page_back_action($id ? '/system/customers/show?id='.$id : '/system/customers', 'Zur Übersicht');
$customerFormName = trim((string)($customer['name'] ?? '')) ?: ($id ? 'Unternehmen #'.$id : 'Neues Unternehmen');
$customerFormNumber = trim((string)($customer['main_customer_number'] ?? ''));
$GLOBALS['wenzel_page_header_aside_html'] = ($GLOBALS['wenzel_page_header_aside_html'] ?? '').\App\Admin\Ui::button('Speichern', '', 'primary', 'check', ['type'=>'submit', 'form'=>'customerEditForm']);
page_start($id ? $customerFormName : 'Kunde anlegen', $id?'Kundendaten sowie Anfrage- und Bestellzugang in übersichtlichen Bereichen verwalten.':'Unternehmen mit den erforderlichen Basisdaten anlegen.', false, $id ? ($customerFormNumber ?: 'Noch keine Kundennummer') : null);
\App\Admin\Ui::alertSaved();
if (!empty($_SESSION['customer_duplicate_uid']) && is_array($_SESSION['customer_duplicate_uid'])) {
    $duplicateUidInfo = $_SESSION['customer_duplicate_uid'];
    unset($_SESSION['customer_duplicate_uid']);
    $duplicateCustomerId = (int)($duplicateUidInfo['id'] ?? 0);
    $duplicateCustomerName = trim((string)($duplicateUidInfo['name'] ?? ''));
    $duplicateCustomerNumber = trim((string)($duplicateUidInfo['main_customer_number'] ?? ''));
    $duplicateUid = trim((string)($duplicateUidInfo['uid_normalized'] ?? $duplicateUidInfo['uid_number'] ?? ''));
    echo '<div class="uk-alert-danger" uk-alert><p><strong>UID bereits vorhanden.</strong></p><p>Die UID <code>'.e($duplicateUid).'</code> ist bereits beim Kunden <strong>'.e($duplicateCustomerName !== '' ? $duplicateCustomerName : 'ID '.$duplicateCustomerId).'</strong>'.($duplicateCustomerNumber !== '' ? ' <span class="w-small w-muted">('.e($duplicateCustomerNumber).')</span>' : '').' gespeichert. Ein weiterer Kunde mit derselben UID darf nicht angelegt werden.</p>'.($duplicateCustomerId > 0 ? '<p><a class="uk-button uk-button-default uk-button-small" href="/system/customers/show?id='.$duplicateCustomerId.'"><span uk-icon="link"></span> Bestehenden Kunden öffnen</a></p>' : '').'</div>';
}
if(!empty($_SESSION['customer_upload_error'])){ echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['customer_upload_error']).'</div>'; unset($_SESSION['customer_upload_error']); }
$registerVisibility = \App\Services\CustomerRegisterPolicy::visibility($customer['customer_type_code'] ?? null);
echo '<form method="post" enctype="multipart/form-data" class="w-customer-edit-form wc-stack wc-stack--vertical" id="customerEditForm" data-customer-id="'.(int)$id.'">'.csrf_field().($newsletterDeliveryId>0?'<input type="hidden" name="newsletter_delivery_id" value="'.(int)$newsletterDeliveryId.'">':'');
foreach(($tenantFormFields??[]) as $key=>$value)echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
echo '<input type="hidden" name="customer_form_tab" value="master">';
if(!empty($tenantContext))echo \App\Admin\Ui::alert('Stammdaten gelten gemeinsam. Status, Konditionen, Betreuung und interne Angaben gelten nur für '.$tenantContext['name'].'.','info','Kunde und Mandantenbeziehung');
echo '<div class="w-customer-edit-source" id="customerEditSectionSource">';
$fieldGroups = [
    ['key'=>'master','title'=>'Stammdaten','description'=>'Unternehmensbezeichnung, Hauptkundennummer, Hauptadresse und Kontakt.','icon'=>'database','fields'=>['name'=>'Kundenbezeichnung *','main_customer_number'=>'Hauptkundennummer','tl_match_code'=>'TL-Matchcode','legal_name'=>'Rechtlicher Name *','name_addition'=>'Ergänzender Firmenname','customer_type_code'=>'Kundenart *','street'=>'Straße','street_addition'=>'Straße 2. Zeile','zip'=>'PLZ','city'=>'Ort','country_code'=>'Land','region_id'=>'Bundesland / Region','email'=>'E-Mail','phone'=>'Telefon','website'=>'Website']],
];
foreach ($fieldGroups as $fieldGroup) {
    echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="'.e((string)$fieldGroup['key']).'" data-section-title="'.e((string)$fieldGroup['title']).'" data-section-description="'.e((string)$fieldGroup['description']).'" data-section-icon="'.e((string)$fieldGroup['icon']).'"><h3 class="w-section-title">'.e((string)$fieldGroup['title']).'</h3><div class="w-small w-muted">'.e((string)$fieldGroup['description']).'</div></div>';
    if ((string)$fieldGroup['key'] === 'master' && !$id) {
        require __DIR__.'/uid-fields.php';
    }
    foreach ($fieldGroup['fields'] as $name=>$label) {
        if ($name === 'street') { echo '<div class="uk-width-1-1"><h3 class="w-section-title">Hauptadresse &amp; Kontakt</h3></div>'; }
        // TL-Matchcode nur lesend, nur bei bestehenden Unternehmen; befüllt vom Translogica-Abgleich (Nutzerauftrag 19.11.2026, Migration 525).
        if ($name === 'tl_match_code') {
            if ($id) echo '<div class="uk-width-1-2@m"><label for="customerTlMatchCode">'.e($label).'</label><input class="uk-input" id="customerTlMatchCode" value="'.e((string)($customer['tl_match_code'] ?? '')).'" readonly placeholder="Noch kein Matchcode" aria-describedby="customerTlMatchCodeHelp"><div class="w-small w-muted" id="customerTlMatchCodeHelp">aus Translogica</div></div>';
            continue;
        }
        $value=str_starts_with($name,'system_')?($numbers[substr($name,7)] ?? ''):($customer[$name] ?? '');
        // Translogica-Sperre (Nutzerentscheidung 20.11.2026): bei verknüpften Unternehmen deaktiviert, Hinweis wie beim TL-Matchcode.
        $tlFieldLocked = $id && !empty($tlLock['linked']) && in_array($name, \App\Services\TranslogicaFieldLock::CUSTOMER_FIELDS, true);
        $tlLockHint = $tlFieldLocked ? '<div class="w-small w-muted" id="customerTlLockHint_'.e($name).'">'.e(\App\Services\TranslogicaFieldLock::HINT).'</div>' : '';
        echo '<div class="'.($name === 'customer_type_code' ? 'uk-width-1-1' : 'uk-width-1-2@m').'"><label'.($id && $name === 'main_customer_number' ? ' for="customerMainNumber"' : '').'>'.e($label).'</label>';
        if ($id && $name === 'main_customer_number') {
            echo '<input class="uk-input" id="customerMainNumber" value="'.e((string)$value).'" readonly placeholder="Noch keine Kundennummer">';
        } elseif($name==='customer_type_code'){
            echo '<select class="uk-select" name="customer_type_code" aria-label="Kundenart" required'.(empty($customerTypeInstalled) ? ' disabled' : '').'><option value="">Bitte auswählen</option>';
            foreach (($customerTypeOptions ?? []) as $code => $typeLabel) {
                echo '<option value="'.e($code).'"'.selected($value, $code).'>'.e($typeLabel).'</option>';
            }
            echo '</select>';
            if (empty($customerTypeInstalled)) { echo '<div class="wc-field__help">Kundenarten benötigen Datenbankmigration 363.</div>'; }
        } elseif($name==='country_code'){
            echo $countrySelectHtml.$tlLockHint;
        } elseif($name==='region_id'){
            echo $regionSelectHtml;
            // Kennzeichen „Hauptadresse ist Rechnungsadresse“ volle Breite nach Land/Bundesland (freigegeben 19.11.2026).
            if (!empty($billingInstalled)) {
                echo '</div><div class="uk-width-1-1"><input type="hidden" name="is_billing_form" value="1"><label><input class="uk-checkbox" type="checkbox" name="is_billing" value="1" id="customerIsBilling"'.checked(!empty($customer['is_billing'])).'> Hauptadresse ist Rechnungsadresse</label>';
            }
        } else {
            $required = in_array($name, ['name', 'legal_name'], true) ? 'required' : '';
            $placeholder = (!$id && $name==='main_customer_number') ? 'placeholder="Automatisch, wenn leer"' : '';
            echo '<input class="uk-input" name="'.e($name).'" value="'.e((string)$value).'" '.($tlFieldLocked ? 'disabled aria-describedby="customerTlLockHint_'.e($name).'"' : $required).' '.$placeholder.'>'.$tlLockHint;
            if(!$id && $name==='main_customer_number'){ echo '<div class="w-small w-muted">Wird bei leerem Feld automatisch aus dem Nummernkreis vergeben. Vorschau: <code>'.e($customerNumberPreview).'</code></div>'; }
        }
        echo '</div>';
    }
    if (!$id) { require __DIR__.'/address-duplicates.php'; }
}
require __DIR__.'/finance.php';
echo '<script defer src="/assets/admin/customer-payment-terms.js?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/customer-payment-terms.js'),0,16).'"></script>';
echo \App\Views\CountryRegionRenderer::script();

$parentCompanyId = (int)($customer['parent_customer_id'] ?? 0);
$parentCompanyDisplay = $parentCompany ? trim((string)$parentCompany['name'].(\App\Views\CustomerHierarchyRenderer::meta($parentCompany) !== '' ? ' · '.\App\Views\CustomerHierarchyRenderer::meta($parentCompany) : '')) : '';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" id="customer-company-hierarchy" data-section-key="relationships" data-section-title="Unternehmensstruktur" data-section-description="Muttergesellschaft und daraus abgeleitete Konzernbeziehungen." data-section-icon="git-branch"><h3 class="w-section-title">Unternehmensstruktur</h3><div class="w-small w-muted">Nur die direkte Muttergesellschaft wird gespeichert. Tochter-, Schwester- und weitere Konzernbeziehungen werden automatisch daraus ermittelt.</div></div>';
echo '<div class="uk-width-1-1"><label for="customerParentCompanySearch">Übergeordnete Gesellschaft / Muttergesellschaft</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="icon: search"></span><input class="uk-input" id="customerParentCompanySearch" type="search" autocomplete="off" placeholder="Unternehmen, Kundennummer oder Ort suchen" value="'.e($parentCompanyDisplay).'"><input type="hidden" name="parent_customer_id" id="customerParentCompanyId" value="'.($parentCompanyId > 0 ? $parentCompanyId : '').'"><button class="uk-form-icon uk-form-icon-flip" type="button" id="customerParentCompanyClear" uk-icon="icon: close" aria-label="Zuordnung entfernen" title="Zuordnung entfernen"></button></div><div id="customerParentCompanyResults" hidden></div><div id="customerParentCompanyHint" class="w-small w-muted uk-margin-small-top">'.($parentCompany ? 'Aktuell zugeordnet: <a href="/system/customers/show?id='.(int)$parentCompany['id'].'">'.e((string)$parentCompany['name']).'</a>' : 'Keine Muttergesellschaft zugeordnet. Das Unternehmen ist damit eigenständig oder eine Konzernobergesellschaft.').'</div></div>';
echo '<script id="w-customer-company-hierarchy-v1332">
(function(){
  var input=document.getElementById("customerParentCompanySearch"), hidden=document.getElementById("customerParentCompanyId"), results=document.getElementById("customerParentCompanyResults"), clear=document.getElementById("customerParentCompanyClear"), hint=document.getElementById("customerParentCompanyHint");
  if(!input||!hidden||!results){return;}
  results.hidden=true; clear.hidden=true;
  input.parentElement.querySelector(".uk-form-icon:not(button)")?.remove();
  WenzelCompanyPicker.mount({input:input,value:hidden,label:"Übergeordnete Gesellschaft / Muttergesellschaft",
    search:async function(q,signal){const response=await fetch("/system/customers/search?q="+encodeURIComponent(q)+"&exclude_id='.(int)$id.'",{signal:signal,headers:{Accept:"application/json"}});if(!response.ok)throw Error();const data=await response.json();return data.items||[];},
    onSelect:function(){hint.textContent="Muttergesellschaft ausgewählt.";},
    onClear:function(){hint.textContent="Keine Muttergesellschaft zugeordnet.";}
  });
})();
</script>';

    echo '<script id="wenzel-zvr-search-v1347">
(function(){
  var btn=document.getElementById("customerZvrSearchBtn");
  if(!btn){return;}
  function field(name){return document.getElementsByName(name)[0]||null;}
  function value(name){var el=field(name);return el?String(el.value||"").trim():"";}
  function copyText(text){
if(!text){return;}
if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(text).catch(function(){});}
else {
  var ta=document.createElement("textarea");
  ta.value=text;ta.style.position="fixed";ta.style.left="-9999px";
  document.body.appendChild(ta);ta.focus();ta.select();
  try{document.execCommand("copy");}catch(e){}
  document.body.removeChild(ta);
}
  }
  btn.addEventListener("click",function(){
var searchText=[value("name"), value("city")].filter(Boolean).join(" ");
copyText(searchText);
if(window.UIkit&&UIkit.notification){UIkit.notification({message:"Vereinsname/Ort in die Zwischenablage kopiert.",status:"primary",timeout:2200});}
window.open(btn.getAttribute("data-zvr-url"),"_blank","noopener");
  });
})();
</script>';

    echo '<script id="wenzel-uid-syntax-check-v1433">
(function(){
  var uid=document.getElementById("customerUidNumber");
  var hint=document.getElementById("customerUidSyntaxHint");
  var form=uid?uid.closest("form"):null;
  function countryField(){return document.getElementsByName("country_code")[0]||null;}
  function normalize(value,fallbackCountry){
var raw=String(value||"").toUpperCase().replace(/[^A-Z0-9]/g,"");
var country=raw.slice(0,2), number=raw.slice(2);
if(!/^[A-Z]{2}$/.test(country)){country=String(fallbackCountry||"").toUpperCase().replace(/[^A-Z]/g,"").slice(0,2);number=raw;}
if(country==="GR"){country="EL";} if(country==="UK"){country="GB";}
return {country:country, number:number, display:(country||"")+number};
  }
  function sumDigits(n){return Math.floor(n/10)+(n%10);}
  function check(value,fallbackCountry){
if(!String(value||"").trim()){return {valid:true, empty:true, message:""};}
var n=normalize(value,fallbackCountry), c=n.country, v=n.number;
if(!/^[A-Z]{2}$/.test(c)||!v){return {valid:false, display:n.display, message:"UID-Nummer enthält kein gültiges Länderkennzeichen."};}
var patterns={AT:/^U\d{8}$/,BE:/^0?\d{9}$/,BG:/^\d{9,10}$/,CY:/^\d{8}[A-Z]$/,CZ:/^\d{8,10}$/,DE:/^\d{9}$/,DK:/^\d{8}$/,EE:/^\d{9}$/,ES:/^[A-Z0-9]\d{7}[A-Z0-9]$/,FI:/^\d{8}$/,FR:/^[A-Z0-9]{2}\d{9}$/,EL:/^\d{9}$/,HR:/^\d{11}$/,HU:/^\d{8}$/,IE:/^[A-Z0-9]{7,9}$/,IT:/^\d{11}$/,LT:/^(?:\d{9}|\d{12})$/,LU:/^\d{8}$/,LV:/^\d{11}$/,MT:/^\d{8}$/,NL:/^\d{9}B\d{2}$/,PL:/^\d{10}$/,PT:/^\d{9}$/,RO:/^\d{2,10}$/,SE:/^\d{12}$/,SI:/^\d{8}$/,SK:/^\d{10}$/,GB:/^(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})$/,XI:/^(?:\d{9}|\d{12})$/,CH:/^E\d{9}(?:MWST|TVA|IVA)?$/};
if(patterns[c]&&!patterns[c].test(v)){return {valid:false, display:n.display, message:"UID-Nummer entspricht nicht dem erwarteten Format für "+c+"."};}
var ok=null, m, d, i, s;
if(c==="AT"&&(m=v.match(/^U(\d{8})$/))){
  d=m[1].split("").map(Number); s=0; for(i=0;i<7;i++){s+=sumDigits(d[i]*(i%2===1?2:1));} ok=((10-((s+4)%10))%10)===d[7];
} else if(c==="DE"&&/^\d{9}$/.test(v)){
  d=v.split("").map(Number); var product=10; for(i=0;i<8;i++){s=(d[i]+product)%10;if(s===0){s=10;}product=(2*s)%11;} ok=((11-product)%10)===d[8];
} else if(c==="NL"&&(m=v.match(/^(\d{9})B\d{2}$/))){
  d=m[1].split("").map(Number); s=0; for(i=0;i<8;i++){s+=d[i]*(9-i);} var chk=s%11; ok=chk<10&&chk===d[8];
}
if(ok===false){return {valid:false, display:n.display, message:"UID-Nummer kann formal nicht stimmen: Prüfziffer ist ungültig."};}
return {valid:true, display:n.display, message:ok===true?"UID-Nummer ist formal plausibel.":"UID-Format ist plausibel."};
  }
  function render(){
if(!uid||!hint||uid.matches(":disabled")){return {valid:true};}
var c=countryField(), result=check(uid.value,c?c.value:"");
uid.classList.toggle("uk-form-danger", result.valid===false);
if(!String(uid.value||"").trim()){hint.className="w-small w-muted uk-margin-small-top";hint.textContent="";return result;}
hint.className="w-small uk-margin-small-top "+(result.valid?"uk-text-success":"uk-text-danger");
hint.textContent=result.message;
return result;
  }
  if(uid){uid.addEventListener("input",render);uid.addEventListener("change",render);}
  var country=countryField(); if(country){country.addEventListener("change",render);}
  if(form){form.addEventListener("submit",function(ev){var r=render();if(r.valid===false&&!window.confirm(r.message+" Trotzdem speichern?")){ev.preventDefault();uid.focus();}});}
  render();
})();
</script>';

    echo '<script id="wenzel-vies-check-v1325">
window.wenzelCustomerVatCheck = function(){
  if (window.wenzelCustomerVatCheckRunning) { return false; }
  if (document.getElementById("customerUidNumber")?.matches(":disabled")) { return false; }
  window.wenzelCustomerVatCheckRunning = true;
  var btn = document.getElementById("customerVatCheckBtn");
  var uid = document.getElementById("customerUidNumber");
  var result = document.getElementById("customerVatCheckResult");
  if(!btn || !uid || !result){
alert("UID-Prüfung nicht initialisiert: Formularfelder nicht gefunden.");
window.wenzelCustomerVatCheckRunning = false;
return false;
  }

  function esc(value){
return String(value || "").replace(/[&<>"]/g, function(c){
  return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c] || c;
});
  }
  function field(name){ return document.getElementsByName(name)[0] || null; }
  function setField(name, value, overwrite){
var el = field(name);
if(!el){ return; }
var v = String(value || "").trim();
if(v === ""){ return; }
if(overwrite || String(el.value || "").trim() === ""){
  el.value = v;
  el.dispatchEvent(new Event("input", {bubbles:true}));
  el.dispatchEvent(new Event("change", {bubbles:true}));
}
  }

  var countryEl = field("country_code");
  var country = countryEl ? countryEl.value : "";
  var body = new URLSearchParams();
  body.set("_csrf", "'.e(csrf_token()).'");
  body.set("uid_number", uid.value || "");
  body.set("country_code", country || "");
  body.set("customer_id", "'.(int)$id.'");
  ["name","legal_name","street","zip","city"].forEach(function(fieldName){
var el = field(fieldName);
body.set(fieldName, el ? el.value : "");
if(fieldName === "name"){ body.set("customer_name", el ? el.value : ""); }
  });

  result.className = "w-small uk-margin-small-top";
  result.innerHTML = "<div class=\"uk-alert-primary\" uk-alert>Firmendaten werden über VIES übernommen …</div>";
  btn.disabled = true;

  fetch("/system/customers/check-vat", {
method: "POST",
credentials: "same-origin",
headers: {"Content-Type":"application/x-www-form-urlencoded; charset=UTF-8", "Accept":"application/json", "X-Requested-With":"XMLHttpRequest"},
body: body.toString()
  })
  .then(function(response){
return response.text().then(function(text){
  try { return JSON.parse(text); }
  catch(e) { throw new Error("Endpoint liefert keine JSON-Antwort. HTTP " + response.status + ": " + text.substring(0, 220)); }
});
  })
  .then(function(data){
window.wenzelCustomerVatCheckRunning = false;
btn.disabled = uid.matches(":disabled");
if (uid.matches(":disabled")) { return; }
if(data.duplicate && data.duplicate_customer){
  var dc = data.duplicate_customer || {};
  var duplicateUid = data.uid || dc.uid_normalized || uid.value;
  var dupHtml = "<div class=\"uk-alert-danger\" uk-alert><strong>UID bereits vorhanden.</strong>";
  dupHtml += "<p>Die UID <code>" + esc(duplicateUid) + "</code> ist bereits beim Kunden <strong>" + esc(dc.name || (dc.id ? ("ID " + dc.id) : "bestehender Kunde")) + "</strong> gespeichert.";
  if(dc.main_customer_number){ dupHtml += " <span class=\"w-small w-muted\">(" + esc(dc.main_customer_number) + ")</span>"; }
  dupHtml += "</p><p>Firmendaten wurden nicht übernommen, damit kein Dubletten-Kunde entsteht.</p>";
  if(dc.url){ dupHtml += "<p><a class=\"uk-button uk-button-default uk-button-small\" href=\"" + esc(dc.url) + "\"><span uk-icon=\"link\"></span> Bestehenden Kunden öffnen</a></p>"; }
  dupHtml += "</div>";
  result.innerHTML = dupHtml;
  if(window.UIkit && UIkit.notification){ UIkit.notification({message:"UID bereits vorhanden. Bestehenden Kunden öffnen statt neu anlegen.", status:"danger"}); }
  return;
}

if(!(data.ok && data.valid)){
  var cls = data.ok ? "uk-alert-danger" : "uk-alert-warning";
  result.innerHTML = "<div class=\"" + cls + "\" uk-alert><strong>" + esc(data.message || "Keine gültigen Firmendaten gefunden.") + "</strong></div>";
  return;
}

var parsed = data.parsed_address || {};
var nameAvailable = data.name_available === true && String(data.name || "").trim() !== "";
var addressAvailable = data.address_available === true && String(data.address || "").trim() !== "";
var companyDataAvailable = nameAvailable || addressAvailable;

setField("uid_number", data.uid || data.normalized && data.normalized.display || uid.value, true);
setField("country_code", data.country_code || parsed.country_code || "", true);
if(nameAvailable){
  setField("name", data.name || "", true);
  setField("legal_name", data.name || "", false);
}
if(addressAvailable){
  setField("street", parsed.street || "", true);
  setField("zip", parsed.zip || "", true);
  setField("city", parsed.city || "", true);
}

var headline = companyDataAvailable
  ? "UID gültig – verfügbare Firmendaten übernommen."
  : "UID laut VIES gültig.";
var html = "<div class=\"uk-alert-success\" uk-alert><strong>" + esc(headline) + "</strong>";
if(data.uid){ html += "<br>UID: <code>" + esc(data.uid) + "</code>"; }
html += nameAvailable ? "<br>Name: " + esc(data.name) : "<br>Name: <span class=\"w-muted\">nicht von VIES bereitgestellt</span>";
html += addressAvailable ? "<br>Adresse: " + esc(String(data.address).replace(/\n/g, ", ")) : "<br>Adresse: <span class=\"w-muted\">nicht von VIES bereitgestellt</span>";
if(addressAvailable && (parsed.street || parsed.zip || parsed.city)){
  html += "<br><span class=\"w-small\">Übernommen: " + esc([parsed.street, [parsed.zip, parsed.city].filter(Boolean).join(" "), data.country_code || parsed.country_code].filter(Boolean).join(", ")) + "</span>";
}
if(!companyDataAvailable){
  html += "<br><span class=\"w-small\">Die vorhandenen Kundenfelder wurden nicht verändert. Firmendaten bitte manuell erfassen.</span>";
}
if(data.request_date_display || data.request_date){ html += "<br>Prüfdatum: " + esc(data.request_date_display || data.request_date); }
html += "</div>";
result.innerHTML = html;
if(window.UIkit && UIkit.notification){
  UIkit.notification({message: companyDataAvailable ? "UID geprüft und verfügbare Firmendaten übernommen." : "UID gültig; VIES stellt keine Firmenstammdaten bereit.", status: companyDataAvailable ? "success" : "warning"});
}
  })
  .catch(function(error){
window.wenzelCustomerVatCheckRunning = false;
btn.disabled = uid.matches(":disabled");
if (uid.matches(":disabled")) { return; }
result.innerHTML = "<div class=\"uk-alert-danger\" uk-alert>Firmendaten konnten nicht geladen werden.<br><span class=\"w-small\">" + esc(error && error.message ? error.message : "Unbekannter Fehler") + "</span></div>";
  });

  return false;
};

(function(){
  function init(){
var btn = document.getElementById("customerVatCheckBtn");
var result = document.getElementById("customerVatCheckResult");
if(btn){
  btn.addEventListener("click", function(ev){
    ev.preventDefault();
    window.wenzelCustomerVatCheck();
  });
}
if(result && result.textContent.indexOf("VIES") !== -1){
  result.textContent = "UID eingeben und Firmendaten aus EU-VIES übernehmen.";
}
  }
  if(document.readyState === "loading"){ document.addEventListener("DOMContentLoaded", init); }
  else { init(); }
})();
</script>';
$logoPreview = (!empty($customer['customer_logo_path']) && $id) ? '<div class="uk-margin-small-top"><img src="'.e(\App\Services\StoredAssetService::customerLogoUrl($id)).'" alt="Kundenlogo" width="220" class="uk-object-contain"></div><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="remove_customer_logo" value="1"> Kundenlogo entfernen</label>' : '<div class="w-small w-muted">Noch kein Kundenlogo hinterlegt.</div>';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="offers" data-section-title="Angebote & Darstellung" data-section-description="Kundenlogo und Standard-Zuständigkeiten für neue Angebote." data-section-icon="file-text"><h3 class="w-section-title">Angebote & Darstellung</h3><div class="w-small w-muted">Kundenlogo und Standard-Zuständigkeiten für neue Angebote.</div></div>';
require __DIR__.'/offer-delivery-preference.php';
echo '<div class="uk-width-1-1"><label>Kundenlogo für Deckseite</label><input class="uk-input" type="file" name="customer_logo_file" accept=".jpg,.jpeg,.png,.webp,.svg,image/*"><div class="w-small w-muted">Wird auf der Angebots-Deckseite rechts ausgerichtet ca. 10 cm von oben platziert. Erlaubt: JPG, PNG, WEBP, SVG; maximal 5 MB.</div>'.$logoPreview.'</div>';
echo '<div class="uk-width-1-1"><h4 class="w-section-title uk-margin-remove-bottom">Standard-Zuständigkeit für Angebote</h4><div class="w-small w-muted uk-margin-small-bottom">Diese Ansprechpartner werden bei neuen Angeboten dieses Kunden automatisch als Innendienst und Kundenbetreuer vorbelegt.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Innendienst Standard</label><select class="uk-select" name="default_processor_contact_id"><option value="0">Kein Standard-Innendienst</option>';
foreach (\App\Services\PersonNameService::forList($customerDefaultProcessorOptions) as $wc) { echo '<option data-email="'.e((string)($wc['email'] ?? '')).'" data-phone="'.e((string)($wc['phone'] ?? '')).'" value="'.(int)$wc['id'].'"'.selected((int)($customer['default_processor_contact_id'] ?? 0), (int)$wc['id']).'>'.e(\App\Services\OfferContactRoleService::optionLabel($wc)).'</option>'; }
echo '</select></div>';
$salesSelection = ($customer['default_sales_contact_id'] ?? null) === null ? '0' : (string)$customer['default_sales_contact_id'];
echo '<div class="uk-width-1-2@m"><label for="customerDefaultSales">Kundenbetreuer Standard'.(!$id ? ' *' : '').'</label><select class="uk-select" id="customerDefaultSales" name="default_sales_contact_id"'.(!$canManageSales?' disabled':'').(!$id?' required':'').'>';
if (!$id) { echo '<option value=""'.selected($salesSelection, '').'>Bitte wählen</option>'; }
echo '<option value="0"'.selected($salesSelection, '0').'>Kein Standard-Kundenbetreuer</option>';
foreach (\App\Services\PersonNameService::forList($customerDefaultSalesOptions) as $wc) { echo '<option data-email="'.e((string)($wc['email'] ?? '')).'" data-phone="'.e((string)($wc['phone'] ?? '')).'" value="'.(int)$wc['id'].'"'.selected((int)($customer['default_sales_contact_id'] ?? 0), (int)$wc['id']).'>'.e(\App\Services\OfferContactRoleService::optionLabel($wc)).'</option>'; }
echo '</select>'.(!$canManageSales && $id>0 ? '<div class="uk-margin-small-top"><a class="uk-button uk-button-text uk-button-small" href="/system/sales-assignment-requests/create?entity_type=customer&amp;entity_id='.(int)$id.'">Änderung anfordern</a></div>' : '').'</div>';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="logistics" data-section-title="Logistik" data-section-description="Logistikportale, Lieferausstattung, Ladezeiten und Ladungssicherung." data-section-icon="list"><h3 class="w-section-title">Logistik</h3></div>';
foreach (['lvs_prohibited_customer'=>'LVS', 'svs_prohibited_customer'=>'SVS'] as $insuranceField=>$insuranceLabel) {
    echo '<div class="uk-width-1-2@m"><label for="customer-'.e($insuranceField).'">Ist '.e($insuranceLabel).'-Verbotskunde</label><select class="uk-select" id="customer-'.e($insuranceField).'" name="'.e($insuranceField).'"><option value="0"'.selected((int)($customer[$insuranceField] ?? 0),0).'>Nein</option><option value="1"'.selected((int)($customer[$insuranceField] ?? 0),1).'>Ja</option></select></div>';
}
echo '<div class="uk-width-1-2@m"><label>SN-Kundennummer</label><input class="uk-input" name="shippingnet_customer_number" value="'.e((string)($shippingnetMain['source_customer_number'] ?? '')).'" placeholder="Shipping.net-Kundennummer der Hauptadresse"><div class="w-small w-muted">Eindeutiger Umsatzschlüssel; darf nur bei einer Adresse aktiv sein.</div></div>';
echo '<input type="hidden" name="shippingnet_address_number" value="'.e((string)($shippingnetMain['external_address_id'] ?? '')).'">';
if (!empty($tlTenantNumbersEnabled)) {
    // TL-Kundennummer je Mandant: immer alle Mandanten, je ein Feld im Zwei-Spalten-Raster (Nutzerentscheidung 19.11.2026).
    // Änderbar nur der eigene Mandant bzw. für aktive Sysadmins alle; andere Mandanten nur lesend.
    foreach ($tlTenants as $tlTenantId => $tlTenantName) {
        $tlEditable = in_array((int)$tlTenantId, $tlEditableTenants ?? [], true);
        $tlFieldId = 'customerTlNumber'.(int)$tlTenantId;
        echo '<div class="uk-width-1-2@m"><label for="'.e($tlFieldId).'">TL-Kundennummer '.e($tlTenantName).'</label><input class="uk-input" id="'.e($tlFieldId).'"'.($tlEditable ? ' name="tl_numbers['.(int)$tlTenantId.']"' : ' readonly').' value="'.e((string)($tlTenantValues[$tlTenantId] ?? '')).'" placeholder="Translogica-Kundennummer der Hauptadresse"><div class="w-small w-muted">'.($tlEditable ? 'Eindeutiger Umsatzschlüssel je Mandant.' : 'Nur im Mandanten '.e($tlTenantName).' änderbar.').'</div></div>';
    }
} else {
    echo '<div class="uk-width-1-2@m"><label>TL-Kundennummer</label><input class="uk-input" name="system_TL" value="'.e((string)($numbers['TL'] ?? '')).'" placeholder="Translogica-Kundennummer der Hauptadresse"><div class="w-small w-muted">Eindeutiger Umsatzschlüssel; darf nur bei einer Adresse aktiv sein.</div></div>';
}
echo '<input type="hidden" name="translogica_address_number" value="'.e((string)($translogicaMain['external_address_id'] ?? '')).'">';
echo '<div class="uk-width-1-2@m"><label for="customerMainAddressDefaultDeliveryEquipment">Ausstattung Lieferung – Voreinstellung</label><select class="uk-select" id="customerMainAddressDefaultDeliveryEquipment" name="default_delivery_equipment">';
foreach ([''=>'Keine Voreinstellung'] + \App\Services\PublicRequestFormatter::equipmentOptions() as $equipmentCode=>$equipmentLabel) {
    echo '<option value="'.e((string)$equipmentCode).'"'.selected((string)($customer['default_delivery_equipment'] ?? ''),(string)$equipmentCode).'>'.e((string)$equipmentLabel).'</option>';
}
echo '</select><div class="w-small w-muted uk-margin-small-top">Voreinstellung für Lieferungen an die Hauptadresse.</div></div>';
require __DIR__.'/time-slot-booking.php';
echo '<div class="uk-width-1-1"><label>Ladezeiten je Werktag – Hauptadresse</label><div class="w-small w-muted uk-margin-small-bottom">Pro Werktag können mehrere Zeitfenster hinterlegt werden. Diese werden im Bestellformular passend zum gewählten Datum angeboten.</div>'.\App\Views\LoadingScheduleRenderer::editor((string)($customer['default_loading_schedule_json'] ?? ''),(string)($customer['default_loading_time_from'] ?? ''),(string)($customer['default_loading_time_to'] ?? '')).'<input type="hidden" name="default_loading_time_from" value="'.e((string)($customer['default_loading_time_from'] ?? '')).'"><input type="hidden" name="default_loading_time_to" value="'.e((string)($customer['default_loading_time_to'] ?? '')).'"></div>';
echo '<div class="uk-width-1-1"><label for="default-loading-note">Ladezeiten – ergänzende Hinweise</label><textarea class="uk-textarea" id="default-loading-note" name="default_loading_note" rows="3" placeholder="z. B. Freitags nur nach Voranmeldung">'.e((string)($customer['default_loading_note'] ?? '')).'</textarea><div class="w-small w-muted">Wird bei der Angebotserstellung zur gewählten Adresse angezeigt.</div></div>';
$loadSecuringText = (string)($loadSecuringProfile['text'] ?? '');
$loadSecuringImages = (array)($loadSecuringProfile['images'] ?? []);
echo '<div class="uk-width-1-1" id="customer-load-securing"><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted">Diese Vorgabe kann in Angebote übernommen und bei Preisanfragen als Snapshot an die Disposition weitergegeben werden.</div></div>';
echo '<div class="uk-width-1-1"><label>Anforderungen an die Ladungssicherung</label><textarea class="uk-textarea" data-editorjs="off" name="load_securing_requirements" rows="7" placeholder="Erforderliche Zurrmittel, Kantenschutz, Antirutschmatten, Sperrbalken, besondere Abläufe …">'.e($loadSecuringText).'</textarea></div>';
echo '<div class="uk-width-1-1"><label>Bilder zur Ladungssicherung</label><input class="uk-input" type="file" name="load_securing_images[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple><div class="w-small w-muted uk-margin-small-top">Mehrfachauswahl möglich. JPG, PNG oder WEBP, maximal 8 MB je Bild.</div>';
if ($loadSecuringImages) {
    echo '<div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-3@m uk-margin-small-top" uk-grid>';
    foreach ($loadSecuringImages as $loadSecuringImage) {
        $loadSecuringImageId = (int)($loadSecuringImage['id'] ?? 0);
        echo '<div><div class="wc-stack wc-stack--vertical"><a href="/system/load-securing/image?id='.$loadSecuringImageId.'" target="_blank" rel="noopener"><img src="/system/load-securing/image?id='.$loadSecuringImageId.'" alt="'.e((string)($loadSecuringImage['original_name'] ?? 'Ladungssicherung')).'" class="uk-width-1-1 uk-object-contain"></a><div class="w-small uk-margin-small-top uk-text-break">'.e((string)($loadSecuringImage['original_name'] ?? 'Bild')).'</div><label class="w-small uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="remove_load_securing_image_ids[]" value="'.$loadSecuringImageId.'"> Bild beim Speichern entfernen</label></div></div>';
    }
    echo '</div>';
}
echo '</div>';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="status" data-section-title="Status & Notizen" data-section-description="Kundenstatus sowie interne und aus CAS übernommene Hinweise." data-section-icon="comment"><h3 class="w-section-title">Status & Notizen</h3><div class="w-small w-muted">Kundenstatus sowie interne und aus CAS übernommene Hinweise.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Status</label><select class="uk-select" name="status"><option value="active"'.selected($customer['status'],'active').'>aktiv</option><option value="inactive"'.selected($customer['status'],'inactive').'>inaktiv</option><option value="blocked"'.selected($customer['status'],'blocked').'>gesperrt</option><option value="archived"'.selected($customer['status'],'archived').'>archiviert</option></select></div><div class="uk-width-1-1"><label>Interne Notiz</label><textarea class="uk-textarea" name="internal_note" rows="5">'.e($customer['internal_note'] ?? '').'</textarea></div><div class="uk-width-1-1"><label>Notizen CAS</label><textarea class="uk-textarea" name="cas_notes" rows="5">'.e(\App\Services\CustomerProfileService::casNotes($customer['cas_notes'] ?? '')).'</textarea><div class="w-small w-muted uk-margin-small-top">Wird aus ADDRESS0 <code>NOTES2</code> befüllt und getrennt von internen WeConnect-Notizen geführt.</div></div></div></form>';
// Anfrage- und Bestellzugang bilden einen eigenen Bearbeitungsbereich wie die Stammdatenbereiche.
if ($id > 0) {
    $accessSectionOpen = isset($_GET['document_access_result']) || isset($_GET['access_generated']) || isset($_GET['access_saved']) || isset($_GET['access_error']) || isset($_GET['price_list_generated']) || isset($_GET['price_list_activated']) || isset($_GET['price_list_error']) || isset($_GET['price_list_access_saved']);
    echo '<section id="customer-edit-access" class="wc-section uk-margin-top" data-customer-edit-section="access" data-tab-title="Zugänge" data-tab-icon="unlock" data-initial-active="'.($accessSectionOpen ? '1' : '0').'"><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="unlock"></span><div class="wc-section__heading"><h2 class="wc-section__title">Zugänge</h2><p class="wc-section__subtitle">Öffentliche Anfrage- und Bestellformulare mit eigenen Zugangscodes verwalten.</p></div></header><div class="wc-section__body">';
    $requestAccessCode = trim((string)($customerRequestAccess['code'] ?? ''));
    $requestAccessExpiryDate = !empty($customerRequestAccess['expires_at']) ? date('Y-m-d', strtotime((string)$customerRequestAccess['expires_at'])) : '';
    $activeCustomerPriceLists = array_values(array_filter($customerPriceLists, static fn(array $row): bool => (string)($row['status'] ?? '') === 'active'));
    $renderPriceListFields = static function(array $lists, string $mode, int $selected): void {
        echo '<div class="wc-field"><label>Empfänger-Erfassung</label><select class="uk-select" name="delivery_input_mode"><option value="time_window"'.selected($mode,'time_window').'>Zeitfenster von/bis</option><option value="price_list"'.selected($mode,'price_list').'>Leistungen aus Preisliste</option><option value="both"'.selected($mode,'both').'>Zeitfenster und Leistungen</option></select></div><div class="wc-field"><label>Kundenspezifische Preisliste</label><select class="uk-select" name="price_list_id"><option value="">Keine Preisliste</option>';
        foreach ($lists as $row) { echo '<option value="'.(int)$row['id'].'"'.selected($selected,(int)$row['id']).'>'.e((string)$row['name']).' · '.(int)$row['item_count'].' Position(en)</option>'; }
        echo '</select><div class="w-small w-muted uk-margin-small-top">Nur explizit aktivierte Versionen sind auswählbar.</div></div>';
    };
    $requestDeliveryMode = (string)($customerRequestAccess['delivery_input_mode'] ?? 'time_window');
    $requestPriceListId = (int)($customerRequestAccess['price_list_id'] ?? 0);
    if ($customerPriceListError !== '') { echo '<div class="uk-alert-danger uk-margin-top" uk-alert>'.e($customerPriceListError).'</div>'; }
    if (isset($_GET['price_list_generated'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Preislistenversion wurde als Entwurf erzeugt. Bitte nach Prüfung ausdrücklich aktivieren.</div>'; }
    if (isset($_GET['price_list_activated'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Preislistenversion wurde aktiviert.</div>'; }
    // Price lists and access areas follow in a later package; for further tenants shown disabled (user decision 2026-11-02).
    $customerAccessClosed = !\App\Http\TenantAreaBoundary::opens('/system/customers/price-lists/generate');
    if ($customerAccessClosed) echo '<fieldset class="uk-fieldset" disabled title="Im aktuellen Mandanten noch nicht freigegeben">';
    echo '<section id="customer-price-lists" class="uk-margin-top"><h2 class="w-card-title uk-margin-remove">Kundenspezifische Preislisten</h2><p class="w-card-subtitle uk-margin-small-top">Preise werden als Version aus einem Angebot kopiert. Spätere Änderungen am Angebot verändern aktivierte Formularpreise nicht.</p>';
    if ($customerPriceListOfferOptions) {
        echo '<form method="post" action="/system/customers/price-lists/generate" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="wc-form-grid"><div class="wc-field wc-form-grid__wide"><label>Quellangebot</label><select class="uk-select" name="offer_id" required><option value="">Bitte Angebot wählen</option>';
        foreach ($customerPriceListOfferOptions as $offerRow) { echo '<option value="'.(int)$offerRow['id'].'">'.e((string)$offerRow['offer_number'].' · '.(string)$offerRow['title'].' · '.(string)$offerRow['status']).'</option>'; }
        echo '</select></div><div class="wc-field wc-form-grid__third"><span aria-hidden="true"></span><button class="uk-button w-primary"><span uk-icon="copy"></span> Neue Version erzeugen</button></div></div></form>';
    }
    if ($customerPriceLists) {
        echo '<div class="uk-overflow-auto uk-margin-top"><table class="wc-table wc-table--responsive"><thead><tr><th scope="col">Version / Quellangebot</th><th scope="col">Positionen</th><th scope="col">Status / Aktion</th></tr></thead><tbody>';
        foreach ($customerPriceLists as $listRow) { $status=(string)$listRow['status']; echo '<tr><td data-label="Version / Quellangebot"><strong>'.e((string)$listRow['name']).'</strong><div class="uk-margin-small-top"><a href="/system/offers/show?id='.(int)$listRow['source_offer_id'].'">'.e((string)$listRow['offer_number']).'</a></div></td><td data-label="Positionen"><details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" aria-hidden="true" uk-icon="list"></span><span class="wc-accordion__title">'.(int)$listRow['item_count'].' Position(en) prüfen</span><span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body">'; foreach((array)($listRow['items']??[]) as $priceItem){echo '<div class="uk-padding-small uk-background-muted uk-margin-small-bottom"><strong>'.e((string)$priceItem['title']).'</strong><span class="uk-display-block">'.e(number_format((float)$priceItem['unit_price'],2,',','.').' '.(string)$priceItem['currency']).'</span><div class="w-small w-muted">'.nl2br(e((string)($priceItem['description']??''))).($priceItem['unit_label']?' · '.e((string)$priceItem['unit_label']):'').'</div></div>';} echo '</div></details></td><td data-label="Status / Aktion">'.e($status==='draft'?'Entwurf':($status==='active'?'Aktiv':'Archiviert')).'<div class="uk-margin-small-top">'; if ($status==='draft') { echo '<form method="post" action="/system/customers/price-lists/activate" onsubmit="return confirm(&quot;Diese Version aktivieren und die bisher aktive Version archivieren?&quot;);">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="price_list_id" value="'.(int)$listRow['id'].'"><button class="uk-button uk-button-small uk-button-default">Aktivieren</button></form>'; } echo '</div></td></tr>'; }
        echo '</tbody></table></div>';
    } else {
        echo '<p class="w-muted">Noch keine kundenspezifische Preisliste vorhanden.</p>';
    }
    if ($customerRequestAccess || $customerOrderAccess) {
        if (isset($_GET['price_list_access_saved'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Formular-Einstellung wurde gespeichert.</div>'; }
        echo '<h3 class="uk-margin-medium-top">Zuordnung zu Anfrage und Bestellung</h3><div class="wc-form-grid">';
        foreach (['request'=>'Anfrageformular','order'=>'Bestellformular'] as $accessType=>$label) {
            $accessRow=$accessType==='request'?$customerRequestAccess:$customerOrderAccess;
            if(!$accessRow){continue;}
            $mode=(string)($accessRow['delivery_input_mode']??'time_window');$selectedList=(int)($accessRow['price_list_id']??0);
            echo '<form method="post" action="/system/customers/price-lists/configure-access"><div class="wc-stack wc-stack--vertical">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="'.e($accessType).'"><h4>'.e($label).'</h4><label>Empfänger-Erfassung</label><select class="uk-select" name="delivery_input_mode"><option value="time_window"'.selected($mode,'time_window').'>Zeitfenster von/bis</option><option value="price_list"'.selected($mode,'price_list').'>Leistungen aus Preisliste</option><option value="both"'.selected($mode,'both').'>Zeitfenster und Leistungen</option></select><label class="uk-margin-small-top">Aktive Preisliste</label><select class="uk-select" name="price_list_id"><option value="">Keine Preisliste</option>';
            foreach($activeCustomerPriceLists as $listRow){echo '<option value="'.(int)$listRow['id'].'"'.selected($selectedList,(int)$listRow['id']).'>'.e((string)$listRow['name']).'</option>';}
            echo '</select><button class="uk-button uk-button-default uk-margin-top">Zuordnung speichern</button></div></form>';
        }
        echo '</div>';
    }
    echo '</section>';
    if (isset($_GET['access_generated'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Neuer Kundencode wurde generiert. Der bisherige Code ist ungültig.</div>'; }
    if (isset($_GET['access_saved'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Anfragezugang wurde gespeichert.</div>'; }
    if (($_GET['access_error'] ?? '') === 'generate') { echo '<div class="uk-alert-danger uk-margin-top" uk-alert><strong>Kundencode konnte nicht generiert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
    if (($_GET['access_error'] ?? '') === 'update') { echo '<div class="uk-alert-danger uk-margin-top" uk-alert><strong>Anfragezugang konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
    echo '<section id="customer-request-access" class="uk-margin-top"><div class="wc-stack uk-flex-between"><div><h2 class="w-card-title uk-margin-remove">Anfragezugang</h2><p class="w-card-subtitle uk-margin-small-top">Unternehmensdaten und Ansprechpartner im öffentlichen Anfrageformular ohne Anmeldung laden.</p></div>';
    if ($customerRequestAccess) { echo '<span class="uk-label '.(!empty($customerRequestAccess['is_active'])?'uk-label-success':'w-badge-inactive').'">'.(!empty($customerRequestAccess['is_active'])?'Aktiv':'Deaktiviert').'</span>'; }
    echo '</div>';
    if ($requestAccessCode !== '') {
        echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field"><label>Zugriffscode</label><div class="wc-stack"><input class="uk-input" id="customerRequestAccessCode" value="'.e($requestAccessCode).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerRequestAccessCode" aria-label="Code kopieren" title="Code kopieren"><span uk-icon="copy"></span></button></div></div><div class="wc-field"><label>Direkter Link</label><div class="wc-stack"><input class="uk-input" id="customerRequestAccessUrl" value="'.e($requestAccessUrl).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerRequestAccessUrl" aria-label="Link kopieren" title="Link kopieren"><span uk-icon="copy"></span></button><a class="uk-button uk-button-default" href="'.e($requestAccessUrl).'" target="_blank" rel="noopener" aria-label="Anfrageformular öffnen" title="Anfrageformular öffnen"><span uk-icon="forward"></span></a></div></div></div>';
        echo '<form method="post" action="/system/customers/request-access/update" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="wc-form-grid"><div class="wc-field wc-form-grid__third"><label>Gültig bis</label><input class="uk-input" type="date" name="expires_at" value="'.e($requestAccessExpiryDate).'"><div class="w-small w-muted uk-margin-small-top">Leer bedeutet unbefristet.</div></div><div class="wc-field wc-form-grid__third"><label>Status</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="is_active" value="1"'.checked(!empty($customerRequestAccess['is_active'])).'> Zugang aktiv</label></div><div class="wc-field wc-form-grid__third"><label>Nutzung</label><div class="uk-margin-small-top"><strong>'.(int)($customerRequestAccess['use_count'] ?? 0).' Aufruf'.((int)($customerRequestAccess['use_count'] ?? 0)===1?'':'e').'</strong><div class="w-small w-muted">Zuletzt: '.(!empty($customerRequestAccess['last_used_at'])?e(date('d.m.Y H:i',strtotime((string)$customerRequestAccess['last_used_at']))):'noch nie').'</div></div></div><div class="wc-form-grid__full"><button class="uk-button w-primary"><span uk-icon="check"></span> Anfragezugang speichern</button></div></div></form>';
        echo '<form method="post" action="/system/customers/request-access/generate" class="uk-margin-top" onsubmit="return confirm(&quot;Der bisherige Kundencode wird sofort ungültig. Neuen Code erzeugen?&quot;);">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="expires_at" value="'.e($requestAccessExpiryDate).'"><button class="uk-button uk-button-danger" type="submit"><span uk-icon="refresh"></span> Neuen Code generieren</button></form>';
    } else {
        echo '<div class="uk-alert-primary uk-margin-top" uk-alert>Für dieses Unternehmen wurde noch kein Kundencode angelegt.</div>';
        echo '<form method="post" action="/system/customers/request-access/generate">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="wc-form-grid"><div class="wc-field wc-form-grid__third"><label>Optional gültig bis</label><input class="uk-input" type="date" name="expires_at"></div><div class="wc-form-grid__full"><button class="uk-button w-primary"><span uk-icon="plus-circle"></span> Kundencode generieren</button></div></div></form>';
    }
    echo '<div class="w-small w-muted uk-margin-top">Der Code erlaubt ausschließlich das Vorausfüllen des öffentlichen Anfrageformulars. Angebote, Leads und interne Kundendaten sind damit nicht zugänglich.</div>';

    $orderAccessCode = trim((string)($customerOrderAccess['code'] ?? ''));
    $orderAccessExpiryDate = !empty($customerOrderAccess['expires_at']) ? date('Y-m-d', strtotime((string)$customerOrderAccess['expires_at'])) : '';
    $orderPickupAddressId = $customerOrderAccess ? (int)($customerOrderAccess['pickup_address_id'] ?? 0) : -1;
    $orderDeliveryAddressId = $customerOrderAccess ? (int)($customerOrderAccess['delivery_address_id'] ?? 0) : -1;
    $renderOrderAddressOptions = static function(array $addresses, int $selectedAddressId): void {
        echo '<option value="-1"'.selected($selectedAddressId,-1).'>Bitte Adresse auswählen</option>';
        foreach ($addresses as $addressRow) {
            $addressId = (int)($addressRow['id'] ?? 0);
            $place = trim((string)($addressRow['zip'] ?? '').' '.(string)($addressRow['city'] ?? ''));
            $label = trim((string)($addressRow['label'] ?? 'Adresse')).' · '.trim(implode(', ', array_filter([(string)($addressRow['street'] ?? ''),$place,\App\Services\CountryDisplayService::name((string)($addressRow['country_code'] ?? ''))])));
            echo '<option value="'.$addressId.'"'.selected($selectedAddressId,$addressId).'>'.e(trim($label,' ·')).'</option>';
        }
    };
    $orderServiceOptions = \App\Services\PublicRequestFormatter::serviceOptions();
    $orderAllowedServiceTypes = \App\Services\CustomerOrderAccessPolicy::allowed($customerOrderAccess['allowed_service_types'] ?? null,$orderServiceOptions);
    $orderAllowedPackageTypes = \App\Services\CustomerOrderAccessPolicy::allowed($customerOrderAccess['allowed_package_types'] ?? null,$orderPackageOptions);
    $orderAllowDangerousGoods = !$customerOrderAccess || (int)($customerOrderAccess['allow_dangerous_goods'] ?? 1) === 1;
    $orderDefaultStackable = \App\Services\CustomerOrderAccessPolicy::stackable($customerOrderAccess['default_stackable'] ?? null);
    $orderDeliveryMode = (string)($customerOrderAccess['delivery_input_mode'] ?? 'time_window');
    $orderPriceListId = (int)($customerOrderAccess['price_list_id'] ?? 0);
    $renderOrderAvailability = static function(array $serviceOptions,array $packageOptions,array $allowedServices,array $allowedPackages,bool $allowDangerousGoods,?string $defaultStackable): void {
        echo '<div class="wc-form-grid__full"><h4 class="uk-margin-small-bottom">Verfügbare Eingaben</h4><div class="w-small w-muted">Festlegen, welche Auswahlmöglichkeiten diese Bestellvorlage anbietet.</div></div>';
        echo '<div class="wc-field"><label>Leistungen</label><div class="wc-stack wc-stack--vertical">';
        foreach ($serviceOptions as $code=>$label) { echo '<label><input class="uk-checkbox" type="checkbox" name="allowed_service_types[]" value="'.e((string)$code).'"'.checked(in_array((string)$code,$allowedServices,true)).'> '.e((string)$label).'</label>'; }
        echo '</div></div><div class="wc-field"><label>Lademittel</label><div class="wc-stack wc-stack--vertical">';
        foreach ($packageOptions as $code=>$label) { echo '<label><input class="uk-checkbox" type="checkbox" name="allowed_package_types[]" value="'.e((string)$code).'"'.checked(in_array((string)$code,$allowedPackages,true)).'> '.e((string)$label).'</label>'; }
        echo '</div></div><div class="wc-field"><label class="wc-switch"><input class="wc-switch__control" type="checkbox" name="allow_dangerous_goods" value="1"'.checked($allowDangerousGoods).'><span>Gefahrgut im Bestellformular verfügbar</span></label></div>';
        echo '<div class="wc-field"><label for="orderDefaultStackable">Stapelbar – Voreinstellung</label><select class="uk-select" id="orderDefaultStackable" name="default_stackable"><option value=""'.selected($defaultStackable,'').'>Keine Voreinstellung</option><option value="yes"'.selected($defaultStackable,'yes').'>Ja</option><option value="no"'.selected($defaultStackable,'no').'>Nein</option></select><div class="w-small w-muted uk-margin-small-top">Ohne Voreinstellung muss der Kunde die Auswahl treffen.</div></div>';
    };
    echo '</section><section id="customer-order-access" class="uk-margin-top"><div class="wc-stack uk-flex-between"><div><h3 class="w-section-title uk-margin-remove">Bestellformular</h3><div class="w-small w-muted uk-margin-small-top">Eigener Code mit festem Absender und Empfänger. Termine und Lieferdetails erfasst der Kunde schrittweise im Bestellformular.</div></div>';
    if ($customerOrderAccess) { echo '<span class="uk-label '.(!empty($customerOrderAccess['is_active'])?'uk-label-success':'w-badge-inactive').'">'.(!empty($customerOrderAccess['is_active'])?'Aktiv':'Deaktiviert').'</span>'; }
    echo '</div>';
    if ($orderAccessCode !== '') {
        if (\App\Services\TransportOrderService::enabled()) {
            $documentOrderUrl = rtrim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_base_url', 'https://weconnect.wenzel-logistics.com'), '/') . '/transportauftrag?code=' . rawurlencode($orderAccessCode);
            echo '<div class="uk-margin-top"><label for="customerDocumentOrderUrl">Transportauftrag mit Dokumenten</label><div class="wc-stack"><input class="uk-input" id="customerDocumentOrderUrl" value="'.e($documentOrderUrl).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerDocumentOrderUrl" aria-label="Link kopieren" title="Link kopieren"><span uk-icon="copy"></span></button><a class="uk-button uk-button-default" href="'.e($documentOrderUrl).'" target="_blank" rel="noopener" aria-label="Transportauftrag öffnen" title="Transportauftrag öffnen"><span uk-icon="forward"></span></a></div></div>';
        }

        echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field"><label>Bestellcode</label><div class="wc-stack"><input class="uk-input" id="customerOrderAccessCode" value="'.e($orderAccessCode).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerOrderAccessCode" aria-label="Code kopieren" title="Code kopieren"><span uk-icon="copy"></span></button></div></div><div class="wc-field"><label>Direkter Link</label><div class="wc-stack"><input class="uk-input" id="customerOrderAccessUrl" value="'.e($orderAccessUrl).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerOrderAccessUrl" aria-label="Link kopieren" title="Link kopieren"><span uk-icon="copy"></span></button><a class="uk-button uk-button-default" href="'.e($orderAccessUrl).'" target="_blank" rel="noopener" aria-label="Bestellformular öffnen" title="Bestellformular öffnen"><span uk-icon="forward"></span></a></div></div></div>';
        echo '<form method="post" action="/system/customers/request-access/update" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="order"><div class="wc-form-grid"><div class="wc-field"><label>Absenderadresse</label><select class="uk-select" name="pickup_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,$orderPickupAddressId);
        echo '</select></div><div class="wc-field"><label>Empfängeradresse</label><select class="uk-select" name="delivery_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,$orderDeliveryAddressId);
        echo '</select></div>';
        $renderOrderAvailability($orderServiceOptions,$orderPackageOptions,$orderAllowedServiceTypes,$orderAllowedPackageTypes,$orderAllowDangerousGoods,$orderDefaultStackable);
        $renderPriceListFields($activeCustomerPriceLists,$orderDeliveryMode,$orderPriceListId);
        echo '<div class="wc-field wc-form-grid__third"><label>Gültig bis</label><input class="uk-input" type="date" name="expires_at" value="'.e($orderAccessExpiryDate).'"></div><div class="wc-field wc-form-grid__third"><label>Status</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="is_active" value="1"'.checked(!empty($customerOrderAccess['is_active'])).'> Zugang aktiv</label></div><div class="wc-field wc-form-grid__third"><label>Nutzung</label><div class="uk-margin-small-top"><strong>'.(int)($customerOrderAccess['use_count'] ?? 0).' Aufruf'.((int)($customerOrderAccess['use_count'] ?? 0)===1?'':'e').'</strong><div class="w-small w-muted">Zuletzt: '.(!empty($customerOrderAccess['last_used_at'])?e(date('d.m.Y H:i',strtotime((string)$customerOrderAccess['last_used_at']))):'noch nie').'</div></div></div><div class="wc-form-grid__full"><button class="uk-button w-primary"><span uk-icon="check"></span> Bestellzugang speichern</button></div></div></form>';
        echo '<form method="post" action="/system/customers/request-access/generate" class="uk-margin-top" onsubmit="return confirm(&quot;Der bisherige Bestellcode wird sofort ungültig. Neuen Code erzeugen?&quot;);">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="order"><input type="hidden" name="pickup_address_id" value="'.$orderPickupAddressId.'"><input type="hidden" name="delivery_address_id" value="'.$orderDeliveryAddressId.'"><input type="hidden" name="expires_at" value="'.e($orderAccessExpiryDate).'">';
        foreach ($orderAllowedServiceTypes as $code) { echo '<input type="hidden" name="allowed_service_types[]" value="'.e($code).'">'; }
        foreach ($orderAllowedPackageTypes as $code) { echo '<input type="hidden" name="allowed_package_types[]" value="'.e($code).'">'; }
        if ($orderAllowDangerousGoods) { echo '<input type="hidden" name="allow_dangerous_goods" value="1">'; }
        if ($orderDefaultStackable !== null) { echo '<input type="hidden" name="default_stackable" value="'.e($orderDefaultStackable).'">'; }
        echo '<input type="hidden" name="delivery_input_mode" value="'.e($orderDeliveryMode).'"><input type="hidden" name="price_list_id" value="'.($orderPriceListId ?: '').'">';
        echo '<button class="uk-button uk-button-danger" type="submit"><span uk-icon="refresh"></span> Neuen Bestellcode generieren</button></form>';
    } else {
        echo '<div class="uk-alert-primary uk-margin-top" uk-alert>Für dieses Unternehmen wurde noch kein Bestellcode angelegt.</div><form method="post" action="/system/customers/request-access/generate">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="order"><div class="wc-form-grid"><div class="wc-field"><label>Absenderadresse</label><select class="uk-select" name="pickup_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,-1);
        echo '</select></div><div class="wc-field"><label>Empfängeradresse</label><select class="uk-select" name="delivery_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,-1);
        echo '</select></div>';
        $renderOrderAvailability($orderServiceOptions,$orderPackageOptions,array_keys($orderServiceOptions),array_keys($orderPackageOptions),true,null);
        $renderPriceListFields($activeCustomerPriceLists,'time_window',0);
        echo '<div class="wc-field wc-form-grid__third"><label>Optional gültig bis</label><input class="uk-input" type="date" name="expires_at"></div><div class="wc-form-grid__full"><button class="uk-button w-primary"><span uk-icon="plus-circle"></span> Bestellcode generieren</button></div></div></form>';
    }
    echo '</section>';
    if ($customerAccessClosed) echo '</fieldset>';
    if (empty($tenantContext) && \App\Services\TransportOrderAccessManagement::available()) require __DIR__.'/document-order-access.php';
    echo '<script>(function(){document.addEventListener("click",function(ev){var btn=ev.target.closest("[data-copy-target]");if(!btn)return;var input=document.getElementById(btn.getAttribute("data-copy-target"));if(!input)return;var text=input.value||"";if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(text);}else{input.focus();input.select();document.execCommand("copy");}if(window.UIkit&&UIkit.notification){UIkit.notification({message:"In Zwischenablage kopiert.",status:"success",timeout:1800});}});})();</script>';
    echo '</div></section>';
}
echo '<div class="wc-actionbar uk-margin-top"><div class="wc-actions">'.\App\Admin\Ui::button('Änderungen speichern', '', 'primary', 'check', ['type'=>'submit', 'form'=>'customerEditForm']).'</div></div>';
echo <<<'HTML'
<script>
(function(){
  document.querySelectorAll('#customerEditForm label:not([for]),#customer-edit-access label:not([for])').forEach(function(label,index){
    if(label.querySelector('input,select,textarea')){return;}
    var control=label.nextElementSibling;
    if(!control){return;}
    if(!control.matches('input:not([type=hidden]),select,textarea')){control=control.querySelector('input:not([type=hidden]),select,textarea');}
    if(!control){return;}
    if(!control.id){control.id='customer-form-field-'+index;}
    label.htmlFor=control.id;
  });
})();
</script>
HTML;
$customerTabsVersion = substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-form-tabs.js'), 0, 12);
echo '<script src="/assets/admin/customer-form-tabs.js?v='.e($customerTabsVersion).'" defer></script>';
echo '<script src="/assets/admin/customer-time-slot-booking.js?v='.substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/customer-time-slot-booking.js'),0,16).'" defer></script>';
page_end();
