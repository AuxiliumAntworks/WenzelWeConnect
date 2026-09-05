<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use SplPriorityQueue;
use Throwable;

final class IntermodalRenderer
{
    public static function addressLine(array $row): string {
        $parts = [];
        if (trim((string)($row['street'] ?? '')) !== '') { $parts[] = trim((string)$row['street']); }
        $place = trim(trim((string)($row['zip'] ?? '')).' '.trim((string)($row['city'] ?? '')));
        if ($place !== '') { $parts[] = $place; }
        $country = \App\Views\OfferDestinationRenderer::countryLabel((string)($row['country'] ?? ''));
        if ($country !== '') { $parts[] = $country; }
        return implode(', ', $parts);
    }
    
    public static function formHtml(array $data): string {
        $data = IntermodalOfferService::effectiveData($data);
        $countries = IntermodalOfferService::countryOptions();
        $renderStation = static function(string $prefix, string $type, array $row, string $headline) use ($countries): string {
            $html = '<div class="uk-card uk-card-default uk-card-body w-card"><h4 class="uk-margin-small-bottom">'.e($headline).'</h4><div class="uk-grid-small" uk-grid>';
            $html .= '<div class="uk-width-1-1"><label>Adress-/Bahnhofssuche</label><div class="uk-grid-small" uk-grid><div class="uk-width-expand"><input class="uk-input" data-intermodal-search-input="'.$prefix.'" value="" placeholder="Adresse, Bahnhof, Terminal oder Ort suchen"></div><div class="uk-width-auto"><button type="button" class="uk-button uk-button-default" data-intermodal-place-search="'.$prefix.'"><span uk-icon="search"></span> Suchen</button></div></div><div class="w-small w-muted uk-margin-xsmall-top">Die Suche läuft kontrolliert über den Backend-Proxy und befüllt Adresse sowie Koordinaten nach Auswahl.</div><div class="w-intermodal-search-results" data-intermodal-search-results="'.$prefix.'"></div></div>';
            $html .= '<div class="uk-width-1-1"><label>Bezeichnung / Firma</label><input class="uk-input" name="'.$prefix.'_name" value="'.e((string)($row['name'] ?? '')).'" placeholder="z.B. Ladestelle Kunde"></div>';
            $html .= '<div class="uk-width-1-2@m"><label>Straße</label><input class="uk-input" name="'.$prefix.'_street" value="'.e((string)($row['street'] ?? '')).'"></div>';
            $html .= '<div class="uk-width-1-6@m"><label>PLZ</label><input class="uk-input" name="'.$prefix.'_zip" value="'.e((string)($row['zip'] ?? '')).'"></div>';
            $html .= '<div class="uk-width-1-3@m"><label>Ort</label><input class="uk-input" name="'.$prefix.'_city" value="'.e((string)($row['city'] ?? '')).'"></div>';
            $html .= '<div class="uk-width-1-3@m"><label>Land</label><select class="uk-select" name="'.$prefix.'_country">';
            foreach ($countries as $code=>$label) { $html .= '<option value="'.e($code).'"'.selected((string)($row['country'] ?? ''), $code).'>'.e($label).'</option>'; }
            $html .= '</select></div>';
            $html .= '<div class="uk-width-1-3@m"><label>Latitude</label><input class="uk-input" name="'.$prefix.'_latitude" value="'.e((string)($row['latitude'] ?? '')).'" placeholder="optional"></div>';
            $html .= '<div class="uk-width-1-3@m"><label>Longitude</label><input class="uk-input" name="'.$prefix.'_longitude" value="'.e((string)($row['longitude'] ?? '')).'" placeholder="optional"></div>';
            $html .= '<div class="uk-width-1-3@m uk-flex uk-flex-bottom"><button type="button" class="uk-button uk-button-default uk-width-1-1" data-intermodal-geocode="'.$prefix.'"><span uk-icon="location"></span> Koordinaten ermitteln</button></div>';
            $html .= '<div class="uk-width-1-1"><label>Hinweis</label><input class="uk-input" name="'.$prefix.'_notes" value="'.e((string)($row['notes'] ?? '')).'" placeholder="optional"></div>';
            $html .= '</div></div>';
            return $html;
        };
        $renderTerminal = static function(string $type, string $field, string $headline, array $row): string {
            $options = IntermodalOfferService::terminalOptions($type);
            $html = '<div class="uk-card uk-card-default uk-card-body w-card"><h4 class="uk-margin-small-bottom">'.e($headline).'</h4><label>Umschlagplatz aus Einstellungen</label><select class="uk-select" name="'.$field.'"><option value="0">Bitte Umschlagplatz wählen …</option>';
            foreach ($options as $terminal) {
                $label = trim((string)($terminal['name'] ?? ''));
                $place = trim((string)($terminal['zip'] ?? '').' '.(string)($terminal['city'] ?? ''));
                if ($place !== '') { $label .= ' · '.$place; }
                if (trim((string)($terminal['country_code'] ?? '')) !== '') { $label .= ' · '.strtoupper((string)$terminal['country_code']); }
                $html .= '<option value="'.(int)$terminal['id'].'"'.selected((int)($row['terminal_id'] ?? 0), (int)$terminal['id']).'>'.e($label).'</option>';
            }
            $html .= '</select><div class="w-small w-muted uk-margin-small-top">Umschlagplätze werden zentral unter Einstellungen → Intermodal-Umschlagplätze gepflegt. Für eine korrekte Karte müssen dort Koordinaten hinterlegt sein.</div>';
            $addr = IntermodalRenderer::addressLine($row);
            if (trim((string)($row['name'] ?? '')) !== '' || $addr !== '') {
                $html .= '<div class="w-soft uk-padding-small uk-margin-small-top"><strong>'.e((string)($row['name'] ?? '')).'</strong><div class="w-small w-muted">'.e($addr ?: 'Adresse noch nicht übernommen. Nach dem Speichern wird der ausgewählte Umschlagplatz als Angebotskopie gespeichert.').'</div>';
                if (trim((string)($row['latitude'] ?? '')) !== '' && trim((string)($row['longitude'] ?? '')) !== '') { $html .= '<div class="w-small w-muted">Koordinaten: '.e((string)$row['latitude']).', '.e((string)$row['longitude']).'</div>'; }
                $html .= '</div>';
            }
            $html .= '<label class="uk-margin-small-top">Hinweis für diese Station</label><input class="uk-input" name="intermodal_'.$type.'_notes" value="'.e((string)($row['notes'] ?? '')).'" placeholder="optional"></div>';
            return $html;
        };
        $html = '<input type="hidden" name="intermodal_form_present" value="1">';
        $html .= '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Intermodale Zustellung</strong><br>Die Ladestelle und der Abladeort werden im Angebot erfasst. Umschlagplätze LKW/Schiene werden zentral in den Einstellungen gepflegt und hier ausgewählt.</div></div>';
        $html .= '<div class="uk-width-1-2@m"><label>Titel</label><input class="uk-input" name="intermodal_title" value="'.e((string)($data['title'] ?? 'Intermodale Zustellung')).'"></div>';
        $html .= '<div class="uk-width-1-2@m"><label>Kurzbeschreibung</label><input class="uk-input" name="intermodal_description" value="'.e((string)($data['description'] ?? '')).'" placeholder="z.B. Intermodale Zustellung AT → PL"></div>';
        $html .= '<div class="uk-width-1-2@m">'.$renderStation('intermodal_pickup','pickup',$data['stops']['pickup'],'1. Ladestelle').'</div>';
        $html .= '<div class="uk-width-1-2@m">'.$renderTerminal('road_to_rail','intermodal_road_to_rail_terminal_id','2. Verladung LKW → Schiene',$data['stops']['road_to_rail']).'</div>';
        $html .= '<div class="uk-width-1-2@m">'.$renderTerminal('rail_to_road','intermodal_rail_to_road_terminal_id','3. Verladung Schiene → LKW',$data['stops']['rail_to_road']).'</div>';
        $html .= '<div class="uk-width-1-2@m">'.$renderStation('intermodal_delivery','delivery',$data['stops']['delivery'],'4. Abladeort').'</div>';
        $html .= '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title uk-margin-remove">Kartenvorschau</h3><p class="w-card-subtitle uk-margin-small-top">Leaflet/OpenStreetMap zeigt die Karte. Straßenabschnitte werden über OSRM als echte Fahrroute berechnet, der Schienenabschnitt wird dunkel gestrichelt als Verbindung der Umschlagplätze angezeigt.</p>'.IntermodalRenderer::leafletPreviewHtml($data).'</div></div>';
        $html .= '<script>(function(){if(window.__wIntermodalToolsBound)return;window.__wIntermodalToolsBound=true;function n(prefix,field){return document.querySelector("[name=\\""+prefix+"_"+field+"\\"]");}function notify(msg,status){if(window.UIkit&&UIkit.notification){UIkit.notification({message:msg,status:status||"primary",timeout:5500});}else{alert(msg);}}function fill(prefix,item){var map={name:"name",street:"street",zip:"zip",city:"city",country:"country",lat:"latitude",lng:"longitude"};Object.keys(map).forEach(function(k){var el=n(prefix,map[k]);if(el&&item[k])el.value=item[k];});}document.addEventListener("click",function(ev){var btn=ev.target.closest("[data-intermodal-place-search]");if(!btn)return;var prefix=btn.getAttribute("data-intermodal-place-search");var input=document.querySelector("[data-intermodal-search-input=\\""+prefix+"\\"]");var results=document.querySelector("[data-intermodal-search-results=\\""+prefix+"\\"]");var country=n(prefix,"country");var q=input&&input.value?input.value.trim():"";if(q.length<3){notify("Bitte mindestens 3 Zeichen suchen.","warning");return;}var old=btn.innerHTML;btn.disabled=true;btn.innerHTML="Suche …";if(results)results.innerHTML="";fetch("/admin/intermodal/place-search?"+new URLSearchParams({q:q,country:country?country.value:""}),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(res){if(!res.ok)throw new Error(res.message||"Keine Ergebnisse.");var list=res.results||[];if(!list.length){if(results)results.innerHTML="<div class=\\"w-small w-muted uk-margin-small-top\\">Keine Treffer gefunden.</div>";return;}if(results){results.innerHTML=list.map(function(item,i){return "<button type=\\"button\\" class=\\"uk-button uk-button-default uk-button-small uk-margin-small-top uk-margin-small-right\\" data-intermodal-pick=\\""+i+"\\">"+(item.name||item.city||"Treffer")+"<br><span class=\\"w-small w-muted\\">"+item.label.replace(/[<>&]/g,function(c){return {"<":"&lt;",">":"&gt;","&":"&amp;"}[c];})+"</span></button>";}).join("");results.__items=list;}}).catch(function(e){notify(e.message,"danger");}).finally(function(){btn.disabled=false;btn.innerHTML=old;});});document.addEventListener("click",function(ev){var pick=ev.target.closest("[data-intermodal-pick]");if(!pick)return;var box=pick.closest("[data-intermodal-search-results]");if(!box||!box.__items)return;var prefix=box.getAttribute("data-intermodal-search-results");var item=box.__items[Number(pick.getAttribute("data-intermodal-pick"))];if(item){fill(prefix,item);box.innerHTML="<div class=\\"uk-alert-success uk-margin-small-top\\">Adresse und Koordinaten wurden übernommen. Bitte Baustein speichern, damit die Karte aktualisiert wird.</div>";}});document.addEventListener("click",function(ev){var btn=ev.target.closest("[data-intermodal-geocode]");if(!btn)return;var prefix=btn.getAttribute("data-intermodal-geocode");var parts=[];["name","street","zip","city"].forEach(function(f){var el=n(prefix,f);if(el&&el.value.trim())parts.push(el.value.trim());});var country=n(prefix,"country");var cc=country?country.value:"";if(cc)parts.push(cc);var address=parts.join(", ");if(!address){notify("Bitte zuerst Adresse erfassen.","warning");return;}var old=btn.innerHTML;btn.disabled=true;btn.innerHTML="Koordinaten werden ermittelt …";fetch("/admin/intermodal/geocode?"+new URLSearchParams({q:address,country:cc}),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(res){if(!res.ok){throw new Error(res.message||"Keine Koordinaten gefunden.");}var lat=n(prefix,"latitude"), lng=n(prefix,"longitude");if(lat)lat.value=res.lat;if(lng)lng.value=res.lng;notify("Koordinaten eingetragen. Bitte Baustein speichern, damit die Kartenvorschau aktualisiert wird.","success");}).catch(function(e){notify(e.message,"danger");}).finally(function(){btn.disabled=false;btn.innerHTML=old;});});})();</script>';
        $html .= '<style>.w-intermodal-search-results .uk-button{white-space:normal;text-align:left;line-height:1.25;max-width:100%;}</style>';
        return $html;
    }
    
    
    public static function leafletPreviewHtml(array $rawData): string {
        // v1164: Die Kartenvorschau darf keine literalen \\n-Sequenzen im Inline-JavaScript ausgeben.
        // Diese Sequenzen brechen den Browser-JavaScript-Parser und verhindern Leaflet komplett.
        $points = IntermodalMapService::mapPoints($rawData);
        $valid = array_values(array_filter($points, static fn($p) => !empty($p['has_coords'])));
        $id = 'intermodal-map-'.bin2hex(random_bytes(4));
        $json = json_encode($points, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT);
        $missing = IntermodalMapService::missingCoordinateLabels($rawData);
        $tileUrl = IntermodalRoutingService::osmTileUrl();
        $svgFallback = IntermodalRenderer::svg($rawData, false);
        $html = '<div class="w-intermodal-map-wrap">';
        if ($missing) {
            $html .= '<div class="uk-alert-warning" uk-alert><strong>Kartenvorschau unvollständig.</strong><br>Für folgende Stationen fehlen Latitude/Longitude: '.e(implode(', ', $missing)).'. Die Karte bleibt sichtbar; Routen werden nur für Stationen mit Koordinaten berechnet.</div>';
        }
        $html .= '<div id="'.e($id).'" class="w-intermodal-map" style="height:460px;border:1px solid #d9dee7;border-radius:14px;overflow:hidden;background:#eef2f6;"></div>';
        $html .= '<div id="'.e($id).'-fallback" style="display:none;margin-top:8px;">'.$svgFallback.'</div>';
        $html .= '<div id="'.e($id).'-routes" class="w-intermodal-route-info uk-margin-small-top"></div>';
        $html .= '<div class="w-small w-muted uk-margin-small-top"><span style="display:inline-block;width:26px;height:5px;background:#82BC21;border-radius:3px;vertical-align:middle;margin-right:6px;"></span>Straße / OSRM-Route <span style="display:inline-block;width:26px;height:0;border-top:5px dashed #111429;vertical-align:middle;margin:0 6px 0 18px;"></span>Schiene / direkte Verbindung</div>';
        $html .= '<script>(function(){'
            .'var points='.$json.';'
            .'var id='.json_encode($id).';'
            .'var tileUrl='.json_encode($tileUrl).';'
            .'function fmtDistance(m){m=Number(m)||0;return m>=1000?(m/1000).toLocaleString("de-AT",{maximumFractionDigits:1})+" km":Math.round(m)+" m";}'
            .'function fmtDuration(s){s=Number(s)||0;var min=Math.round(s/60);if(min<60)return min+" min";var h=Math.floor(min/60), r=min%60;return h+" h"+(r?" "+r+" min":"");}'
            .'function showFallback(msg){var fb=document.getElementById(id+"-fallback");if(fb){fb.style.display="block";}var info=document.getElementById(id+"-routes");if(info&&msg){info.innerHTML+="<div class=\\"uk-alert-warning uk-margin-small-top\\">"+msg+"</div>";}}'
            .'function init(){'
            .' var el=document.getElementById(id); if(!el || !window.L || el.dataset.ready){return;} el.dataset.ready="1";'
            .' var valid=points.filter(function(p){return p.has_coords && p.lat!==null && p.lng!==null;});'
            .' var center=valid.length? [valid[0].lat, valid[0].lng] : [50.2, 14.4];'
            .' var map=L.map(el,{scrollWheelZoom:false, attributionControl:true}).setView(center, valid.length>1?6:5);'
            .' L.tileLayer(tileUrl,{maxZoom:18,attribution:"&copy; <a href=\\"https://www.openstreetmap.org/copyright\\" target=\\"_blank\\" rel=\\"noopener\\">OpenStreetMap</a> contributors",referrerPolicy:"strict-origin-when-cross-origin"}).addTo(map);'
            .' var bounds=[];'
            .' valid.forEach(function(p){'
            .'   bounds.push([p.lat,p.lng]);'
            .'   var icon=L.divIcon({className:"w-intermodal-marker", html:"<span>"+p.idx+"</span>", iconSize:[30,30], iconAnchor:[15,15]});'
            .'   var title=(p.idx+". "+p.label+(p.name?"<br><strong>"+p.name+"</strong>":"")+(p.address?"<br>"+p.address:""));'
            .'   L.marker([p.lat,p.lng],{icon:icon}).addTo(map).bindPopup(title);'
            .' });'
            .' function straight(a,b,isRail){var ll=[[a.lat,a.lng],[b.lat,b.lng]];L.polyline(ll,{color:isRail?"#111429":"#82BC21",weight:isRail?5:4,opacity:.9,dashArray:isRail?"12 8":"6 8"}).addTo(map);bounds.push(ll[0],ll[1]);}'
            .' function addInfo(html){var info=document.getElementById(id+"-routes");if(info){info.innerHTML+=html;}}'
            .' function roadRoute(a,b,label){'
            .'   var params=new URLSearchParams({from_lat:a.lat,from_lng:a.lng,to_lat:b.lat,to_lng:b.lng});'
            .'   fetch("/admin/intermodal/road-route?"+params.toString(),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(res){'
            .'     if(!res.ok||!res.coords||!res.coords.length) throw new Error(res.message||"Route nicht verfügbar");'
            .'     L.polyline(res.coords,{color:"#82BC21",weight:6,opacity:.95}).addTo(map);'
            .'     res.coords.forEach(function(c){bounds.push(c);});'
            .'     addInfo("<div class=\\"w-soft uk-padding-small uk-margin-small-top\\"><strong>"+label+"</strong>: "+fmtDistance(res.distance_m)+" · "+fmtDuration(res.duration_s)+"</div>");'
            .'     if(bounds.length>1){map.fitBounds(bounds,{padding:[32,32]});}'
            .'   }).catch(function(){straight(a,b,false);addInfo("<div class=\\"w-soft uk-padding-small uk-margin-small-top\\"><strong>"+label+"</strong>: Route nicht berechnet, direkte Verbindung angezeigt.</div>");});'
            .' }'
            .' for(var i=0;i<points.length-1;i++){'
            .'   var a=points[i], b=points[i+1]; if(!a.has_coords || !b.has_coords){continue;}'
            .'   var isRail=(a.mode_after==="rail");'
            .'   if(isRail){straight(a,b,true);addInfo("<div class=\\"w-soft uk-padding-small uk-margin-small-top\\"><strong>Schiene</strong>: direkte Verbindung zwischen Umschlagplätzen dargestellt.</div>");}'
            .'   else{roadRoute(a,b,(a.idx===1?"Straße Ladestelle → Umschlag":"Straße Umschlag → Abladeort"));}'
            .' }'
            .' if(bounds.length>1){ map.fitBounds(bounds,{padding:[32,32]}); }'
            .' setTimeout(function(){map.invalidateSize(); if(bounds.length>1){map.fitBounds(bounds,{padding:[32,32]});}},350);'
            .'}'
            .'function waitLeaflet(tries){if(window.L){init();return;}if(tries<=0){showFallback("Leaflet konnte nicht geladen werden. Schematische Kartenfallback-Anzeige wird verwendet.");return;}setTimeout(function(){waitLeaflet(tries-1);},250);}'
            .'function load(){'
            .' if(window.L){init();return;}'
            .' if(!document.querySelector("link[data-w-intermodal-leaflet]")){var l=document.createElement("link");l.rel="stylesheet";l.href="/vendor/leaflet/leaflet.css?v=1";l.setAttribute("data-w-intermodal-leaflet","1");document.head.appendChild(l);}'
            .' var existing=document.querySelector("script[data-w-intermodal-leaflet]");'
            .' if(!existing){var s=document.createElement("script");s.src="/vendor/leaflet/leaflet.js?v=1";s.setAttribute("data-w-intermodal-leaflet","1");s.onload=function(){waitLeaflet(20);};s.onerror=function(){showFallback("Leaflet konnte nicht geladen werden. Schematische Kartenfallback-Anzeige wird verwendet.");};document.body.appendChild(s);}else{waitLeaflet(30);}'
            .'}'
            .'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",load);}else{load();}'
            .'})();</script>';
        $html .= '<style>.w-intermodal-marker span{display:flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:50%;background:#111429;color:#fff;border:3px solid #fff;box-shadow:0 2px 8px rgba(17,20,41,.25);font-weight:800;font-family:Montserrat,Arial;font-size:14px;}.w-intermodal-route-info .w-soft{border-radius:10px;background:#f5f7fa;color:#2d3340;font-size:13px;}</style>';
        $html .= '</div>';
        return $html;
    }
    
    
    
    public static function pdfMapCell(string $content = '', string $style = ''): string {
        return '<td style="height:18mm;border:0.2mm solid #dfe5ec;background:#f5f7fa;text-align:center;vertical-align:middle;'.$style.'">'.$content.'</td>';
    }
    
    public static function pdfMapMarker(int $idx, string $label, string $name): string {
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeName = htmlspecialchars($name !== '' ? $name : '—', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<table style="margin:0 auto;border-collapse:collapse;"><tr><td style="width:8mm;height:8mm;border-radius:8mm;background:#111429;color:#ffffff;text-align:center;vertical-align:middle;font-size:8pt;font-weight:bold;border:0.7mm solid #ffffff;">'.(int)$idx.'</td></tr></table>'
            . '<div style="font-size:6.8pt;line-height:1.05;font-weight:bold;color:#111429;margin-top:1mm;">'.$safeLabel.'</div>'
            . '<div style="font-size:6.4pt;line-height:1.05;color:#555b66;margin-top:0.5mm;">'.$safeName.'</div>';
    }
    
    public static function pdfMapBar(string $mode = 'road'): string {
        if ($mode === 'rail') {
            return '<table style="width:100%;border-collapse:collapse;margin:0 auto;"><tr>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:8%;"></td>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:8%;"></td>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:8%;"></td>'
                . '<td style="height:1.4mm;background:#111429;width:16%;"></td><td style="height:1.4mm;width:12%;"></td>'
                . '</tr></table><div style="font-size:6.3pt;color:#111429;margin-top:1mm;">Schiene</div>';
        }
        return '<div style="height:1.8mm;background:#82BC21;width:100%;margin:0 auto;border-radius:1mm;"></div><div style="font-size:6.3pt;color:#2d4d17;margin-top:1mm;">Straße</div>';
    }
    
    public static function pdfStaticMapHtml(array $rawData): string {
        $data = IntermodalOfferService::effectiveData($rawData);
        $stops = $data['stops'] ?? [];
        $names = [];
        foreach (['pickup','road_to_rail','rail_to_road','delivery'] as $key) {
            $names[$key] = trim((string)($stops[$key]['name'] ?? ''));
        }
        $html = '<div style="page-break-inside:avoid;margin:6px 0 6px 0;border:0.3mm solid #d9dee7;background:#f5f7fa;padding:3mm;">';
        $html .= '<div style="font-size:8.2pt;font-weight:bold;color:#111429;margin-bottom:2mm;">Intermodale Route · PDF-Karte</div>';
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;background:#f5f7fa;">';
        $html .= '<tr>';
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('rail'), 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(3, 'Schiene → LKW', $names['rail_to_road'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'height:9mm;background:#eef2f6;');
        $html .= '</tr><tr>';
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(2, 'LKW → Schiene', $names['road_to_rail'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('rail'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('road'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= '</tr><tr>';
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(1, 'Ladestelle', $names['pickup'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('road'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell('', 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapBar('road'), 'background:#eef2f6;');
        $html .= IntermodalRenderer::pdfMapCell(IntermodalRenderer::pdfMapMarker(4, 'Abladeort', $names['delivery'] ?? ''), 'height:24mm;background:#ffffff;');
        $html .= '</tr>';
        $html .= '</table>';
        $html .= '<div style="font-size:7.2pt;color:#555b66;margin-top:2mm;">Grün = Straße · Dunkel gestrichelt = Schiene. Die PDF-Karte ist bewusst ohne JavaScript/Leaflet aufgebaut, damit sie im PDF-Renderer zuverlässig sichtbar ist.</div>';
        $html .= '</div>';
        return $html;
    }
    
    public static function pdfMapFileSrc(array $rawData): ?string {
        $png = IntermodalMapService::pdfMapPngBinary($rawData);
        if ($png === null || strlen($png) < 500) { return null; }
        $dir = sys_get_temp_dir() . '/wenzel_intermodal_pdf_maps';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        if (!is_dir($dir) || !is_writable($dir)) { return null; }
        $file = $dir . '/intermodal-map-' . substr(sha1($png), 0, 24) . '.png';
        if (!is_file($file) || filesize($file) < 500) { @file_put_contents($file, $png); }
        if (!is_file($file) || filesize($file) < 500) { return null; }
        return 'file://' . $file;
    }
    
    public static function pdfMapHtml(array $rawData): string {
        /*
         * v1168: Die Karte darf nicht mehr ausschließlich als Bild/SVG eingebettet
         * werden. Auf der Live-Installation wurde weder Data-URI noch lokaler PNG-Pfad
         * zuverlässig von mPDF ausgegeben. Deshalb bleibt die reine HTML-/Tabellen-Karte
         * als garantiert renderbarer Fallback erhalten, falls das Kartenbild nicht
         * eingebettet werden kann (z.B. kein GD oder Kachelserver nicht erreichbar).
         */
        $realSvg = IntermodalMapService::pdfRealMapSvg($rawData);
        if ($realSvg !== null) {
            $html = '<div style="page-break-inside:avoid;margin:6px 0 6px 0;border:0.3mm solid #d9dee7;background:#f5f7fa;padding:3mm;">';
            $html .= '<div style="font-size:8.2pt;font-weight:bold;color:#111429;margin-bottom:2mm;">Intermodale Route · Kartenansicht</div>';
            $html .= '<div style="width:100%;page-break-inside:avoid;border:1px solid #d9dee7;">' . $realSvg . '</div>';
            $html .= '<div style="font-size:6.6pt;color:#8a93a3;margin-top:1.5mm;">Kartendaten &copy; OpenStreetMap-Mitwirkende (openstreetmap.org/copyright) · Grün = Straße · Dunkel gestrichelt = Schiene.</div>';
            $html .= '</div>';
        } else {
            $html = IntermodalRenderer::pdfStaticMapHtml($rawData);
            $fileSrc = IntermodalRenderer::pdfMapFileSrc($rawData);
            if ($fileSrc !== null) {
                $html .= '<div style="width:100%;margin:4px 0 2px 0;page-break-inside:avoid;">';
                $html .= '<img src="'.htmlspecialchars($fileSrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="display:block;width:100%;max-width:100%;height:auto;border:1px solid #d9dee7;" alt="Intermodale Route">';
                $html .= '</div>';
            }
        }
    
        $html .= IntermodalRenderer::pdfMapFallbackHtml($rawData);
        return $html;
    }
    
    public static function svg(array $rawData, bool $forPdf = false): string {
        $points = IntermodalMapService::mapPoints($rawData);
        $valid = array_values(array_filter($points, static fn($p) => !empty($p['has_coords'])));
        $w = 800; $h = 430; $pad = 52;
        if (count($valid) < 2) {
            $missing = IntermodalMapService::missingCoordinateLabels($rawData);
            $msg = 'Karte nicht darstellbar: Latitude/Longitude fehlen'.($missing ? ' bei '.implode(', ', $missing) : '.');
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="430" viewBox="0 0 '.$w.' '.$h.'" style="width:100%;height:430px;border:1px solid #d9dee7;border-radius:12px;background:#f5f7fa;">';
            $svg .= '<rect x="0" y="0" width="'.$w.'" height="'.$h.'" fill="#f5f7fa"/>';
            $svg .= '<text x="'.($w/2).'" y="'.($h/2).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="18" fill="#555b66" font-weight="700">'.e($msg).'</text>';
            $svg .= '</svg>';
            return $forPdf ? '<div class="intermodal-pdf-map" style="width:100%;margin-top:6px;">'.$svg.'</div>'.IntermodalRenderer::pdfMapFallbackHtml($rawData) : $svg;
        }
        $lats = array_map(static fn($p) => (float)$p['lat'], $valid);
        $lngs = array_map(static fn($p) => (float)$p['lng'], $valid);
        $minLat = min($lats); $maxLat = max($lats); $minLon = min($lngs); $maxLon = max($lngs);
        $latSpan = max(0.2, $maxLat - $minLat); $lonSpan = max(0.2, $maxLon - $minLon);
        $minLat -= $latSpan * 0.18; $maxLat += $latSpan * 0.18; $minLon -= $lonSpan * 0.18; $maxLon += $lonSpan * 0.18;
        $project = static function(float $lat, float $lon) use ($w,$h,$pad,$minLon,$maxLon,$minLat,$maxLat): array {
            $x = $pad + (($lon - $minLon) / max(0.1, ($maxLon - $minLon))) * ($w - 2*$pad);
            $y = $pad + (($maxLat - $lat) / max(0.1, ($maxLat - $minLat))) * ($h - 2*$pad);
            return [max($pad, min($w-$pad, $x)), max($pad, min($h-$pad, $y))];
        };
        foreach ($points as &$p) {
            if (!empty($p['has_coords'])) { [$p['x'],$p['y']] = $project((float)$p['lat'], (float)$p['lng']); }
        }
        unset($p);
        $line = static function(array $a, array $b, string $color, string $dash = ''): string {
            return '<line x1="'.round((float)$a['x'],1).'" y1="'.round((float)$a['y'],1).'" x2="'.round((float)$b['x'],1).'" y2="'.round((float)$b['y'],1).'" stroke="'.$color.'" stroke-width="6" stroke-linecap="round"'.($dash!==''?' stroke-dasharray="'.$dash.'"':'').' />';
        };
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="430" viewBox="0 0 '.$w.' '.$h.'" style="width:100%;height:430px;border:1px solid #d9dee7;border-radius:12px;background:#f5f7fa;">';
        $svg .= '<rect x="0" y="0" width="'.$w.'" height="'.$h.'" fill="#f5f7fa"/>';
        for ($gx=80; $gx<$w; $gx+=80) { $svg .= '<line x1="'.$gx.'" y1="38" x2="'.$gx.'" y2="360" stroke="#e1e6ee" stroke-width="1"/>'; }
        for ($gy=70; $gy<360; $gy+=70) { $svg .= '<line x1="42" y1="'.$gy.'" x2="758" y2="'.$gy.'" stroke="#e1e6ee" stroke-width="1"/>'; }
        for ($i=0; $i<count($points)-1; $i++) {
            $a=$points[$i]; $b=$points[$i+1];
            if (empty($a['has_coords']) || empty($b['has_coords'])) { continue; }
            $svg .= $line($a, $b, ((string)$a['mode_after'] === 'rail') ? '#111429' : '#82BC21', ((string)$a['mode_after'] === 'rail') ? '13 9' : '');
        }
        foreach ($points as $p) {
            if (empty($p['has_coords'])) { continue; }
            $svg .= '<circle cx="'.round((float)$p['x'],1).'" cy="'.round((float)$p['y'],1).'" r="17" fill="#111429" stroke="#ffffff" stroke-width="4"/>';
            $svg .= '<text x="'.round((float)$p['x'],1).'" y="'.(round((float)$p['y'],1)+6).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="16" fill="#ffffff" font-weight="700">'.(int)$p['idx'].'</text>';
            $tx = min($w-80, max(80, (float)$p['x'])); $ty = max(24, (float)$p['y']-25);
            $svg .= '<text x="'.round($tx,1).'" y="'.round($ty,1).'" text-anchor="middle" font-family="Montserrat,Arial" font-size="13" fill="#111429" font-weight="700">'.e((string)$p['label']).'</text>';
        }
        $svg .= '<rect x="42" y="382" width="16" height="5" rx="2" fill="#82BC21"/><text x="66" y="389" font-family="Montserrat,Arial" font-size="12" fill="#111429">Straße</text>';
        $svg .= '<line x1="134" y1="385" x2="154" y2="385" stroke="#111429" stroke-width="5" stroke-dasharray="8 5"/><text x="164" y="389" font-family="Montserrat,Arial" font-size="12" fill="#111429">Schiene</text>';
        $missing = IntermodalMapService::missingCoordinateLabels($rawData);
        if ($missing) { $svg .= '<text x="758" y="389" text-anchor="end" font-family="Montserrat,Arial" font-size="11" fill="#b45309">Fehlende Koordinaten: '.e(implode(', ', $missing)).'</text>'; }
        $svg .= '</svg>';
        if ($forPdf) {
            return '<div class="intermodal-pdf-map" style="width:100%;margin-top:6px;">'.$svg.'</div>'.IntermodalRenderer::pdfMapFallbackHtml($rawData);
        }
        return $svg;
    }
    
    
    public static function pdfMapFallbackHtml(array $rawData): string {
        $points = IntermodalMapService::mapPoints($rawData);
        $validCount = 0;
        foreach ($points as $p) { if (!empty($p['has_coords'])) { $validCount++; } }
        $html = '<table class="intermodal-pdf-route-fallback" style="width:100%;border-collapse:collapse;margin-top:6px;font-size:7.6pt;color:#2d3340;">';
        $html .= '<tr>';
        foreach ($points as $p) {
            $name = trim((string)($p['name'] ?? ''));
            $addr = trim((string)($p['address'] ?? ''));
            $html .= '<td style="width:25%;vertical-align:top;border:1px solid #e2e7ef;padding:5px;background:#ffffff;">';
            $html .= '<div style="font-weight:bold;color:#111429;">'.(int)($p['idx'] ?? 0).'. '.e((string)($p['label'] ?? '')).'</div>';
            $html .= '<div style="font-weight:bold;margin-top:2px;">'.e($name !== '' ? $name : '—').'</div>';
            if ($addr !== '') { $html .= '<div style="color:#555b66;margin-top:1px;line-height:1.2;">'.e($addr).'</div>'; }
            if (!empty($p['has_coords'])) { $html .= '<div style="color:#8a93a3;margin-top:2px;font-size:7pt;">'.e((string)$p['lat']).', '.e((string)$p['lng']).'</div>'; }
            $html .= '</td>';
        }
        $html .= '</tr><tr>';
        $segments = [
            ['Straße', '#82BC21', 'Ladestelle → Umschlag LKW/Schiene'],
            ['Schiene', '#111429', 'Umschlag LKW/Schiene → Umschlag Schiene/LKW'],
            ['Straße', '#82BC21', 'Umschlag Schiene/LKW → Abladeort'],
        ];
        foreach ($segments as $seg) {
            $html .= '<td colspan="'.($seg[0] === 'Schiene' ? '2' : '1').'" style="border:1px solid #e2e7ef;padding:4px 6px;background:#f5f7fa;">';
            $html .= '<span style="display:inline-block;width:26px;height:4px;background:'.e($seg[1]).';vertical-align:middle;margin-right:5px;"></span>';
            $html .= '<strong>'.e($seg[0]).'</strong> · '.e($seg[2]);
            $html .= '</td>';
        }
        $html .= '</tr></table>';
        if ($validCount < 2) {
            $html .= '<div style="font-size:7.3pt;color:#b45309;margin-top:4px;">Hinweis: Für eine grafische Kartendarstellung sind mindestens zwei Stationen mit Latitude/Longitude erforderlich.</div>';
        }
        return $html;
    }
    
    public static function pdfHtml(array $rawData): string {
        $data = IntermodalOfferService::effectiveData($rawData);
        $rows = [
            ['1','Ladestelle',$data['stops']['pickup']],
            ['2','Verladung LKW → Schiene',$data['stops']['road_to_rail']],
            ['3','Verladung Schiene → LKW',$data['stops']['rail_to_road']],
            ['4','Abladeort',$data['stops']['delivery']],
        ];
        $html = '<div style="page-break-inside:avoid;margin-bottom:8px;">';
        if (trim((string)$data['description']) !== '') { $html .= '<p style="margin:0 0 6px 0;color:#2d3340;">'.e((string)$data['description']).'</p>'; }
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:8px;"><tr>';
        foreach ($rows as $r) {
            $s = $r[2];
            $html .= '<td style="width:25%;vertical-align:top;padding:6px;border:1px solid #e2e7ef;">';
            $html .= '<div style="font-size:7.4pt;text-transform:uppercase;letter-spacing:.04em;color:#555b66;font-weight:bold;">'.$r[0].' · '.e($r[1]).'</div>';
            $html .= '<div style="font-size:9pt;font-weight:bold;color:#111429;margin-top:3px;">'.e((string)($s['name'] ?: '—')).'</div>';
            $addr = IntermodalRenderer::addressLine($s);
            if ($addr !== '') { $html .= '<div style="font-size:8pt;line-height:1.25;color:#2d3340;margin-top:2px;">'.e($addr).'</div>'; }
            if (trim((string)($s['notes'] ?? '')) !== '') { $html .= '<div style="font-size:7.5pt;color:#555b66;margin-top:2px;">'.e((string)$s['notes']).'</div>'; }
            $html .= '</td>';
        }
        $html .= '</tr></table>';
        $html .= IntermodalRenderer::pdfMapHtml($data);
        $html .= '</div>';
        return $html;
    }
    
    public static function plain(array $rawData): string {
        $data = IntermodalOfferService::effectiveData($rawData);
        $lines = [$data['title']];
        foreach ([['Ladestelle','pickup'],['Verladung LKW → Schiene','road_to_rail'],['Verladung Schiene → LKW','rail_to_road'],['Abladeort','delivery']] as [$label,$key]) {
            $s = $data['stops'][$key] ?? [];
            $lines[] = $label.': '.trim((string)($s['name'] ?? '')).' · '.IntermodalRenderer::addressLine($s);
        }
        return implode("\n", array_filter($lines));
    }
}

