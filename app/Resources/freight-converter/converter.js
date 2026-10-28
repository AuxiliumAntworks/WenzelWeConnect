
import * as pdfjsLib from '/vendor/freight-converter/pdf-4.10.38.min.mjs';
const XLSX = window.XLSX;
const root = document.querySelector('[data-freight-converter]');
if (!root || !root.dataset.serverContext) throw new Error('Konverter-Kontext fehlt.');
pdfjsLib.GlobalWorkerOptions.workerSrc = '/vendor/freight-converter/pdf.worker-4.10.38.min.mjs';
const signedContext=JSON.parse(root.dataset.serverContext);
const owner=Number(root.dataset.owner);
const endpoint='/system/tools/freight-converter/';
let databaseValues=Object.create(null), databaseRevision=0, databaseReady=false, databaseInitials='';
let saveQueue=Promise.resolve(), saveTimer=null, pendingRequest=null, databaseError=false, exporting=false;
// Memory is used only for the open page. Persistence is exclusively server-side.
const scopedStorage = {
  getItem(key) { return databaseValues[key] ?? null; },
  setItem(key,value) { databaseValues[key]=String(value); scheduleSave(); },
  removeItem(key) { delete databaseValues[key]; scheduleSave(); }
};
async function api(path,options={}) {
  const response=await fetch(endpoint+path+(path.includes('?')?'&':'?')+'owner='+owner,{
    credentials:'same-origin',cache:'no-store',redirect:'error',...options,
    headers:{'X-CSRF-Token':root.dataset.csrf,...options.headers}
  });
  const result=await response.json();
  if(!response.ok) { const error=new Error(result.error||'Datenbankspeicherung fehlgeschlagen.'); error.status=response.status; throw error; }
  return result;
}
function persistenceStatus(text,failed=false) {
  const node=document.getElementById('persistence-status');
  node.textContent=text;node.hidden=!text;node.setAttribute('role',failed?'alert':'status');
  document.getElementById('persistence-retry').hidden=!failed;
}
function scheduleSave() {
  if(!databaseReady || databaseError) return;
  clearTimeout(saveTimer);
  persistenceStatus('Änderungen werden gespeichert …');
  saveTimer=setTimeout(()=>saveDatabase().catch(()=>{}),350);
}
function saveDatabase(exportData=null,extraValues={}) {
  clearTimeout(saveTimer);saveTimer=null;
  const work=async()=>{
    if(!databaseReady) throw new Error('Datenbank noch nicht verfügbar.');
    const send=async(request)=>{
      const result=await api('state',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(request)});
      databaseRevision=result.revision;databaseInitials=result.initials;
      if((databaseValues.reviews??'{}')===(request.values.reviews??'{}')) databaseValues.reviews=result.reviews;
      if(request.export)databaseValues[EXP_KEY]=request.values[EXP_KEY];
      pendingRequest=null;databaseError=false;
      return result;
    };
    try {
      if(pendingRequest) await send(pendingRequest);
      const request={signed:signedContext,requestId:crypto.randomUUID().replaceAll('-',''),revision:databaseRevision,values:{...databaseValues,...extraValues}};
      if(exportData) request.export=exportData;
      pendingRequest=request;
      const result=await send(request);
      Object.assign(databaseValues,extraValues);
      persistenceStatus('In der Datenbank gespeichert.');return result;
    } catch(error) {
      databaseError=true;
      if(error.status && error.status<500) pendingRequest=null;
      persistenceStatus(error.message+' Noch nicht gespeicherte Eingaben sind nur in dieser geöffneten Seite vorhanden.',true);
      throw error;
    }
  };
  saveQueue=saveQueue.catch(()=>{}).then(work);return saveQueue;
}
function reviewKey(record) {
  const edits=Object.entries(OVERRIDES).filter(([key])=>key.startsWith(record.__key+'|')).map(([key,value])=>[key.split('|').pop(),value]).sort();
  const content=JSON.stringify([FKEYS.map(key=>record[key]??''),edits,gpFuer(record)?.nr||'']);
  return (record.__sourceHash||'')+'|'+record.__tpl+'|'+record.__key.split('#').pop()+'|'+hashBytes(new TextEncoder().encode(content).buffer);
}
function reviewsFromDatabase() {
  const saved=JSON.parse(databaseValues.reviews||'{}');GEPRUEFT={};
  RECORDS.forEach(r=>{const review=saved[reviewKey(r)];if(review)GEPRUEFT[r.__key]=review;});
}
async function saveOriginal(file) {
  if(file.serverStored) return;
  if(file.size>MAX_FILE_BYTES) throw new Error('Datei überschreitet 25 MB.');
  await api('files',{method:'POST',headers:{'Content-Type':'application/octet-stream','X-File-Name':encodeURIComponent(file.name),'X-Converter-Context':JSON.stringify(signedContext)},body:file});
}
async function showArchive(kind,before=0,append=false) {
  const box=document.getElementById('server-archive');box.hidden=false;
  try {
    const items=await api(kind+(before?'?before='+before:''));
    if(!append)box.replaceChildren();
    for(const item of items) {
      const row=document.createElement('p');
      const displayTime=String(item.created_at).replace(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}).*$/,'$3.$2.$1 $4');
      row.append(document.createTextNode(kind==='files'?item.original_name+' · '+displayTime+' ':displayTime+' · '+item.initials+' '));
      const link=document.createElement('a');link.className='uk-button uk-button-text';
      link.href=endpoint+'download?owner='+owner+'&id='+item.id+(kind==='events'?'&kind=protocol':'');
      link.textContent=kind==='files'?'Herunterladen':'Protokoll herunterladen';row.append(link);
      const action=document.createElement(kind==='files'?'button':'a');action.className='uk-button uk-button-text';
      action.textContent=kind==='files'?' In Konverter laden':' CSV herunterladen';
      if(kind==='files')action.onclick=async()=>{
        try {
          const response=await fetch(link.href,{credentials:'same-origin',cache:'no-store',redirect:'error'});
          if(!response.ok)throw new Error('Originaldatei nicht verfügbar.');
          const file=new File([await response.blob()],item.original_name);file.serverStored=true;await addFiles([file]);
        } catch(e){persistenceStatus(e.message,true);}
      };
      else action.href=endpoint+'download?owner='+owner+'&id='+item.id+'&kind=csv';
      row.append(document.createTextNode(' · '),action);box.append(row);
    }
    if(!items.length&&!append)box.textContent='Noch keine Einträge vorhanden.';
    if(items.length===50){const more=document.createElement('button');more.className='uk-button uk-button-default';more.textContent='Ältere Einträge';more.onclick=()=>{more.remove();showArchive(kind,items.at(-1).id,true);};box.append(more);}
  } catch(e){persistenceStatus(e.message,true);}
}
const MAX_FILE_BYTES = 25 * 1024 * 1024;
const MAX_SHEET_CELLS = 250000;
const MAX_PDF_PAGES = 500;
function pdfOptions(data) { return {data, isEvalSupported:false, enableScripting:false, useWorkerFetch:false}; }
function plainObject(value) { return !!value && typeof value === 'object' && !Array.isArray(value); }
function safeEntries(value, kind) {
  if (!plainObject(value) || Object.keys(value).length > 50000) throw new Error('Ungültiges Exportgedächtnis.');
  const result = Object.create(null);
  for (const [key, entry] of Object.entries(value)) {
    if (['__proto__','constructor','prototype'].includes(key) || key.length > 2000 || !plainObject(entry) || !Number.isFinite(entry.t)) throw new Error('Ungültiger Verlaufseintrag.');
    if (kind === 'gp') {
      if (!/^\d{3,12}$/.test(String(entry.nr)) || typeof entry.name !== 'string') throw new Error('Ungültige GP-Zuordnung.');
      result[key] = {t:entry.t, nr:String(entry.nr), name:entry.name.slice(0,2000)};
    } else {
      if (entry.d != null && typeof entry.d !== 'string') throw new Error('Ungültiger Dateiname im Verlauf.');
      const values = Object.create(null);
      if (entry.v != null) {
        if (!plainObject(entry.v)) throw new Error('Ungültige Verlaufswerte.');
        for (const [field, value] of Object.entries(entry.v)) {
          if (['__proto__','constructor','prototype'].includes(field) || !['string','number','boolean'].includes(typeof value)) throw new Error('Ungültiger Verlaufswert.');
          values[field] = String(value).slice(0,10000);
        }
      }
      result[key] = {t:entry.t, d:entry.d || '', v:values};
    }
  }
  return result;
}
let gpCache = null;
let importQueue = Promise.resolve();
let pendingImports = 0;
let sourceRevision = 0;

/* PDF-Worker und Parser werden lokal ausgeliefert; keine CDN-Aufrufe zur Laufzeit. */

/* ======================= Felder ======================= */
var FIELDS = [
  {key:"ladestelle",          label:"Ladestelle",          head:"Ladestelle",         type:"text"},
  {key:"ladeort",             label:"Ladeort",             head:"Ladeort",            type:"text"},
  {key:"entladestelle",       label:"Entladestelle",       head:"Entladestelle",      type:"text"},
  {key:"entladeort",          label:"Entladeort",          head:"Entladeort",         type:"text"},
  {key:"ladedatum",           label:"Ladedatum",           head:"Ladedatum",          type:"date"},
  {key:"ladezeit",            label:"Ladezeit",            head:"Ladezeit",           type:"text"},
  {key:"entladedatum",        label:"Entladedatum",        head:"Entladedatum",       type:"date"},
  {key:"entladezeit",         label:"Entladezeit",         head:"Entladezeit",        type:"text"},
  {key:"ladenummer",          label:"Absenderreferenz",    head:"Absenderreferenz",   type:"text"},
  {key:"entladenummer",       label:"Empfängerreferenz",   head:"Empfängerreferenz",  type:"text"},
  {key:"abrechnungsreferenz", label:"Frachtzahlerreferenz",head:"Frachtzahlerreferenz",type:"text"},
  {key:"adr",                 label:"ADR",                 head:"ADR",                type:"bool"},
  {key:"palettentausch",      label:"Palettentausch",      head:"Palettentausch",     type:"bool"},
  {key:"anzahlpaletten",      label:"Anzahl Paletten",     head:"Anzahl Paletten",    type:"int"},
  {key:"preis",               label:"Preis",               head:"Preis",              type:"num"},
  {key:"gewicht",             label:"Gesamtgewicht",       head:"Gesamtgewicht (kg)", type:"int"},
  {key:"auftraggeber",        label:"Auftraggeber",        head:"Auftraggeber",       type:"text"},
  {key:"absender",            label:"Absender",            head:"Absender",           type:"text"},
  {key:"absenderort",         label:"Absenderadresse",     head:"Absenderadresse",    type:"text"},
  {key:"empfaenger",          label:"Empfänger",           head:"Empfänger",          type:"text"},
  {key:"empfaengerort",       label:"Empfängeradresse",    head:"Empfängeradresse",   type:"text"},
  {key:"fixtermin",           label:"Fixtermin",           head:"Fixtermin",          type:"bool"}
];
var FKEYS = FIELDS.map(function(f){return f.key;});

var MUSTER = {
  datum:  /\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[.\/-]\d{1,2}[.\/-]\d{2,4}/,
  betrag: /-?\d{1,3}(?:\.\d{3})*,\d{1,2}|-?\d{1,3}(?:\s\d{3})+(?:,\d{1,2})?|-?\d+(?:[.,]\d+)?/,
  zahl:   /-?\d+/,
  zeit:   /\d{1,2}:\d{2}\s*[-\u2013]\s*\d{1,2}:\d{2}|\d{1,2}:\d{2}/,
  // nur für die allgemeine Vorlage:
  zeitfenster: /\d{1,2}:\d{2}(?:\s*(?:Uhr|h))?\s*(?:-|\u2013|bis|und|and|to|till)\s*\d{1,2}:\d{2}|\d{1,2}:\d{2}/i,
  referenz: /(?=[A-Z0-9\-\/.]*\d)[A-Z0-9][A-Z0-9\-\/.]{2,}/i
};


/* ============ Ausgabeschicht: 18 Spalten für die Sendungserfassung ============ */
/* Adresse in Straße und PLZ/Ort trennen. Zuerst eine Postleitzahl mit
   Länderkürzel (BE-3960), sonst die erste 4-5-stellige Zahl, der ein Ort folgt.
   Die Reihenfolge ist wichtig: "Kanaal-Zuid 3613 BE-3960 Bree" hat eine
   vierstellige Hausnummer, die sonst als Postleitzahl gelesen würde. */
var RE_PLZ_LAND = /\b[A-Z]{1,3}\s*-\s*(?:\d{4}-\d{3}|\d{4,6}|\d{2}-\d{3}|\d{3}\s\d{2})\b/;
var RE_PLZ_NL = /\b\d{4}\s?[A-Z]{2}\b(?=\s+\D)/;   // "7575AR Oldenzaal"
var RE_PLZ_GB = /\b(?:GB|UK)\s*-\s*[A-Z]{1,2}\d[A-Z\d]?\s*\d[A-Z]{2}\b/i;   // "GB-SW1A 1AA London"
var RE_PLZ_BLOSS = /\b(?:\d{4,5}|\d{2}-\d{3})\b(?=\s*[,\s]\s*\D)/;
function teileAdresse(s){
  s=String(s==null?"":s).trim();
  if(!s) return {strasse:"", plz:""};
  var m=s.match(RE_PLZ_LAND);
  if(!m) m=s.match(RE_PLZ_GB);
  if(!m) m=s.match(RE_PLZ_BLOSS);
  if(!m) m=s.match(RE_PLZ_NL);
  if(!m || m.index===0) return {strasse:s, plz:""};
  var strasse=s.slice(0,m.index).replace(/[\s,]+$/,"").trim();
  var plz=s.slice(m.index).replace(/^[\s,]+/,"").trim();
  // "Am Hafen 2, DE 47137 Duisburg": abgetrenntes Länderkürzel vor der PLZ gehört zu PLZ/Ort
  var lk=strasse.match(/,\s*([A-Z]{2,3})$/);
  if(lk && landCode(lk[1]) && /^\d/.test(plz)){ strasse=strasse.slice(0,lk.index).trim(); plz=lk[1]+" "+plz; }
  return {strasse:strasse, plz:plz};
}
/* Zeitfenster in von/bis zerlegen; ohne Angabe gilt 08:00-16:00 */
function hhmm(t){
  var m=String(t).match(/(\d{1,2}):(\d{2})/);
  return m ? pad(+m[1])+":"+m[2] : "";
}
function teileZeit(s){
  s=String(s==null?"":s).trim();
  if(!s) return {von:"08:00", bis:"16:00"};
  // auch "07:00 Uhr bis 14:00", "07:00 Uhr und 13:30", "08:00 h and 16:00"
  var m=s.match(/(\d{1,2}:\d{2})\s*(?:Uhr|h)?\s*(?:-|–|bis|und|and|till|to)\s*(\d{1,2}:\d{2})/i);
  if(m) return {von:hhmm(m[1]), bis:hhmm(m[2])};
  var e=s.match(/\d{1,2}:\d{2}/);
  if(e) return {von:hhmm(e[0]), bis:hhmm(e[0])};
  return {von:"08:00", bis:"16:00"};
}
var AUSGABE = [
  {h:"Absender Firma",            num:false, f:function(r){ return parteien(r).af; }},
  {h:"Absender Adresse",          num:false, f:function(r){ return teileAdresse(parteien(r).ao).strasse; }},
  {h:"Absender PLZ/Ort",          num:false, f:function(r){ return normPlzOrt(teileAdresse(parteien(r).ao).plz).text; }},
  {h:"Ladestelle Firma",          num:false, f:function(r){ return r.ladestelle; }},
  {h:"Ladestelle Adresse",        num:false, f:function(r){ return teileAdresse(r.ladeort).strasse; }},
  {h:"Ladestelle PLZ/Ort",        num:false, f:function(r){ return normPlzOrt(teileAdresse(r.ladeort).plz).text; }},
  {h:"Empfänger Firma",           num:false, f:function(r){ return parteien(r).ef; }},
  {h:"Empfänger Adresse",         num:false, f:function(r){ return teileAdresse(parteien(r).eo).strasse; }},
  {h:"Empfänger PLZ/Ort",         num:false, f:function(r){ return normPlzOrt(teileAdresse(parteien(r).eo).plz).text; }},
  {h:"Entladestelle Firma",       num:false, f:function(r){ return r.entladestelle; }},
  {h:"Entladestelle Adresse",     num:false, f:function(r){ return teileAdresse(r.entladeort).strasse; }},
  {h:"Entladestelle PLZ/Ort",     num:false, f:function(r){ return normPlzOrt(teileAdresse(r.entladeort).plz).text; }},
  {h:"Auftraggeber (Frachtzahler)",num:false,f:function(r){ var g=gpFuer(r); return g ? g.nr : r.auftraggeber; }},
  {h:"Ladedatum",                 num:false, f:function(r){ return r.ladedatum; }},
  {h:"Ladezeit von",              num:false, f:function(r){ return teileZeitTag(zeitQuelle(r,"lade").text,r.ladedatum).von; }},
  {h:"Ladezeit bis",              num:false, f:function(r){ return teileZeitTag(zeitQuelle(r,"lade").text,r.ladedatum).bis; }},
  {h:"Zustelldatum",              num:false, f:function(r){ return r.entladedatum; }},
  {h:"Zustellzeit von",           num:false, f:function(r){ return teileZeitTag(zeitQuelle(r,"entlade").text,r.entladedatum).von; }},
  {h:"Zustellzeit bis",           num:false, f:function(r){ return teileZeitTag(zeitQuelle(r,"entlade").text,r.entladedatum).bis; }},
  {h:"Fixtermin",                 num:false, f:function(r){ return r.fixtermin; }},
  {h:"Bruttogewicht",             num:true,  f:function(r){ return r.gewicht; }},
  {h:"Absenderreferenz",          num:false, f:function(r){ return r.ladenummer; }},
  {h:"Empfängerreferenz",         num:false, f:function(r){ return r.entladenummer; }},
  {h:"Frachtzahlerreferenz",      num:false, f:function(r){ return r.abrechnungsreferenz; }},
  {h:"ADR",                       num:false, f:function(r){ return r.adr; }},
  {h:"Bemerkung",                 num:false, f:function(r){ return bemerkung(r); }}
];
function ausgabeZeile(rec){
  var z=[];
  AUSGABE.forEach(function(c,i){
    var ov=OVERRIDES[rec.__key+"|a"+i];
    z.push({wert: ov!==undefined ? ov : String(c.f(rec)==null?"":c.f(rec)), ed: ov!==undefined, num:c.num});
  });
  return z;
}

/* ============ Geschäftspartner-Nummern (shipping.NET nimmt beim Frachtzahler nur die GP-Nr.) ============
   Name des Auftraggebers, wie ihn die Vorlage liefert -> GP-Nummer. Pflege: an Claude schicken.
   Manuelle Nummern werden benutzerbezogen in der Datenbank gespeichert (GP_KEY). */
var GP_NUMMERN={
  // Kunden und Pläne
  "ALTESSE":"303417", "CAMPINE RECYCLING BEERSE":"400040", "Umicore NV":"400056",          // Umicore Brüssel
  "Zellstoff Pöls AG":"300035", "Laakirchen Papier AG":"304242", "Imerys":"300264",        // Imerys Talc Austria
  "Pengg Austria GmbH":"300094",
  // Speditionen
  "VCL Road Transport BV":"400059", "JERICH Austria GmbH":"302575", "FERNFRACHT Logistics GmbH":"300137",
  "Zugvogel Speditions GmbH":"302850", "SHP Speditions Ges.m.b.H.":"301344", "Togo Logistik GmbH":"304378",
  "TRANSDANUBIA Speditionsgesellschaft m.b.H.":"300358", "Sirl Interaktive Logistik GmbH":"333131",
  "Unterer GmbH":"302175", "Timotrans International GmbH & Co. KG":"338607",
  // Transporeon: Verlader
  "voestalpine Wire Austria GmbH":"302507", "Lenzing Group":"302204",                      // Lenzing Fibers Heiligenkreuz
  "Novelis AG":"341815",                                                                   // Novelis Deutschland Göttingen
  "MM Service GmbH":"300024",                                                              // MM Frohnleiten (Standard)
  "Mayr-Melnhof Holz Leoben GmbH":"301975"
  // ohne GP-Nummer (bewusst): Transportex, Hamofa, IKEA Supply AG, Intersnack Deutschland SE -> von Hand
};
/* Sonderfälle: gleicher Auftraggeber, je nach Auftrag eine andere GP-Nummer */
var GP_REGELN=[
  {name:"MM Service GmbH", text:/Mayr[\s-]*Melnhof[\s-]+Holz/i, nr:"301975", grund:"Mayr-Melnhof Holz im Auftrag"}
];
function gpRegel(name,text){
  for(var i=0;i<GP_REGELN.length;i++){ var g=GP_REGELN[i]; if(norm(g.name)===norm(name) && g.text.test(String(text||""))) return {nr:g.nr, grund:g.grund}; }
  return null;
}
function gpFuer(rec){
  var template=tplById(rec.__gpTemplate||rec.__tpl), name=String(rec.auftraggeber||'');
  var templateValue=template && Object.prototype.hasOwnProperty.call(template,'auftraggeberGp') && !template._legacyGpLookup;
  if(templateValue && RE_GP.test(template.auftraggeberGp)) {
    if(RE_GP.test(name.trim()))return null; // Explicit payer numbers and preview edits remain authoritative.
    var personal=gpLokal()[norm(name)];
    if(personal)return {nr:personal.nr,quelle:'pc',name:name,t:personal.t};
    return {nr:template.auftraggeberGp,quelle:'vorlage',name:name};
  }
  if(rec.__gp) return {nr:rec.__gp.nr, quelle:"stamm", name:name, grund:rec.__gp.grund};
  // A cleared fixed-payer template has no hidden default; dynamic templates keep their source lookup.
  if(templateValue && (Object.prototype.hasOwnProperty.call(template.fest||{},'auftraggeber') || template.regeln?.auftraggeber?.typ==='fest')) {
    if(RE_GP.test(name.trim()))return null;
    var personal=gpLokal()[norm(name)];
    return personal ? {nr:personal.nr,quelle:'pc',name:name,t:personal.t} : null;
  }
  return gpNummer(rec.auftraggeber);
}
var GP_KEY="wenzelKonverterGP", RE_GP=/^\d{3,12}$/;
function gpLokal(){ if(gpCache) return gpCache; try{ var s=scopedStorage.getItem(GP_KEY); return gpCache=safeEntries(s?JSON.parse(s):{}, "gp"); }catch(e){ return gpCache=Object.create(null); } }
function gpMerken(name,nr){ try{ var l=gpLokal(); l[norm(name)]={nr:nr, name:String(name), t:Date.now()}; scopedStorage.setItem(GP_KEY,JSON.stringify(l)); gpCache=l; return true; }catch(e){ return false; } }
function gpNummer(name){
  var n=norm(name); if(!n || RE_GP.test(String(name).trim())) return null;
  var l=gpLokal()[n]; if(l) return {nr:l.nr, quelle:"pc", name:String(name), t:l.t};
  for(var k in GP_NUMMERN) if(norm(k)===n) return {nr:GP_NUMMERN[k], quelle:"stamm", name:String(name)};
  return null;
}

/* ============ CSV-Formate ============
   "import": genau wie die Testdatei, die beim shipping.NET-Import durchgelaufen ist (18 Spalten).
             Absender = Ladestelle, Empfänger = Entladestelle.
   "voll":   alle 26 Spalten der Vorschau. */
var CSV_IMPORT=[["Absender Firma","Ladestelle Firma"],["Absender Adresse","Ladestelle Adresse"],["Absender PLZ/Ort","Ladestelle PLZ/Ort"],
  ["Empfänger Firma","Entladestelle Firma"],["Empfänger Adresse","Entladestelle Adresse"],["Empfänger PLZ/Ort","Entladestelle PLZ/Ort"],
  ["Auftraggeber (Frachtzahler)","Auftraggeber (Frachtzahler)"],["Ladedatum","Ladedatum"],["Ladezeit von","Ladezeit von"],["Ladezeit bis","Ladezeit bis"],
  ["Zustelldatum","Zustelldatum"],["Zustellzeit von","Zustellzeit von"],["Zustellzeit bis","Zustellzeit bis"],["Bruttogewicht","Bruttogewicht"],
  ["Ladereferenz","Absenderreferenz"],["Entladereferenz","Empfängerreferenz"],["Abrechnungsreferenz","Frachtzahlerreferenz"],["ADR","ADR"]];
var CSV_FORMAT_KEY="wenzelKonverterCsvFormat";
function csvFormat(){ var el=$("csvformat"); return (el && el.value) || "import"; }
function csvSpalten(){ return csvFormat()==="voll" ? AUSGABE.map(function(c){ return [c.h,c.h]; }) : CSV_IMPORT; }

/* ======================= Vorlagen ======================= */
// DEFAULT_TEMPLATES is supplied by the protected script controller from templates.json.
/* ============ Allgemeine Vorlage (unbekannte Kunden) ============
   Sucht typische Begriffe (Ladestelle, Delivery, Ladedatum, Gewicht …).
   Wird NIE automatisch gewählt, nur von Hand. Jede Zeile daraus ist als
   ungeprüft markiert, bis ein Disponent sie mit dem PDF verglichen hat. */
var AL={
  LADE:["Beladestelle","Ladestelle","Ladeadresse","Beladeadresse","Ladeort","Beladeort","Abholadresse","Abholort","Abholstelle",
        "Loading place","Loading address","Place of loading","Pick-up address","Pickup address","Collection address","Ship from",
        "Absender","Versender","Shipper","Sender","Abholung","Loading","Pick-up","Pickup","Collect"],
  ENTL:["Entladestelle","Entladeadresse","Entladeort","Lieferadresse","Lieferanschrift","Lieferort","Anlieferadresse","Anlieferstelle",
        "Zustelladresse","Warenempfänger","Tatsächlicher WE","Empfänger","Unloading place","Unloading address","Place of delivery",
        "Delivery address","Ship to","Consignee","Receiver","Entladung","Delivery","Unloading"],
  LD:["Ladedatum","Ladetermin","Beladedatum","Beladetermin","Ladetag","Abholdatum","Abholtermin","Loading date","Pick-up date",
      "Pickup date","Collection date","Date of loading","Beladung","Abholung","Loading","Collect"],
  ED:["Entladedatum","Entladetermin","Liefertermin","Lieferdatum","Zustelldatum","Zustelltermin","Anliefertermin","Anlieferung",
      "Ankunftsdatum","Ankunft","Unloading date","Delivery date","Date of delivery","Entladung","Delivery","Unloading"],
  LZ:["Ladezeit","Ladezeiten","Ladefenster","Loading time","Ladedatum","Ladetermin","Beladedatum","Beladetermin","Abholdatum",
      "Abholtermin","Loading date","Pick-up date","Pickup date","Collection date","Loading","Collect"],
  EZ:["Entladezeit","Abladezeit","Anlieferzeit","Lieferzeit","Zustellzeit","Zeitfenster","Delivery time","Unloading time","Entladedatum",
      "Entladetermin","Liefertermin","Lieferdatum","Zustelldatum","Anliefertermin","Anlieferung","Ankunftsdatum","Unloading date",
      "Delivery date","Delivery","Unloading"],
  AG:["Auftraggeber","Frachtzahler","Rechnungsempfänger","Rechnungsadresse","Invoice to","Invoice address","Bill to"],
  GEW:["Bruttogewicht","Gesamtbruttogewicht","Gesamtgewicht","Gross weight","Total weight","Gewicht","Weight","Brutto"],
  LREF:["Ladenummer","Ladereferenz","Beladereferenz","Ladenr","Lade-Nr","Abholnummer","Abholreferenz","Loading reference","Loading ref",
        "Loading number","Pick-up reference","Pickup reference","Collect reference","Collection reference"],
  EREF:["Entladenummer","Entladereferenz","Entlade-Nr","Lieferreferenz","Anlieferreferenz","Delivery reference","Unloading reference","Delivery number"],
  AREF:["Auftragsnummer","Auftrags-Nr","Auftragsnr","Auftrag Nr","Auftrag-Nr","Transportauftragsnummer","Transportnummer","Transportnr",
        "Transport-Nr","Tournummer","Tour-Nr","Tour Nr","Frachtauftrag","Order number","Order no","Transport order","Unsere Referenz",
        "Our reference","Transportauftrag","Tour","Referenz","Reference","Order"]
};
/* Label steht am Zellanfang und ist danach zu Ende (":", Zahl, Klammer, Zellende):
   "Ladestelle:" ja, "Ladestellen und …" nein, "Absender/Rechnungsadresse" nein */
function alLabelRe(label){ return new RegExp("^\\s*"+reEsc(label)+"\\.?\\s*(?::|\\(|$|(?=\\d))","i"); }
function alIstLabel(t){
  if(/:\s*$/.test(t) || /^[A-Za-zÄÖÜäöüß][A-Za-zÄÖÜäöüß .\/()-]{1,30}:\s/.test(t)) return true;
  if(!AL.alleRe) AL.alleRe=AL.LADE.concat(AL.ENTL,AL.LD,AL.ED,AL.LZ,AL.EZ,AL.AG,AL.GEW,AL.LREF,AL.EREF).map(alLabelRe);
  for(var i=0;i<AL.alleRe.length;i++) if(AL.alleRe[i].test(t)) return true;
  return false;
}
function istPlzZeile(s){
  return /^(?:[A-Z]{1,3}\s*-\s*)?(?:\d{4,5}|\d{2}-\d{3})\s+\S/.test(s)
      || /\S\s+(?:[A-Z]{1,3}\s*-\s*)?\d{4,5}\s+[A-ZÄÖÜ]/.test(s);
}
var RE_LAND=/^(?:Deutschland|Germany|Österreich|Oesterreich|Austria|Niederlande|Netherlands|Nederland|Belgien|Belgium|Polen|Poland|Polska|Slowenien|Slovenia|Serbien|Serbia|Italien|Italy|Frankreich|France|Tschechien|Czech Republic|Ungarn|Hungary|Kroatien|Croatia|Schweiz|Switzerland|Slowakei|Slovakia|D|DE|A|AT|NL|BE|PL|SI|RS|IT|FR|CZ|HU|HR|CH|SK)$/i;
var RE_DATUMZEILE=/^\s*(?:\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4})/;
function alBlock(pg,i,j,re){
  var c=pg.lines[i].cells[j], m=c.t.match(re);
  var rest=m ? c.t.slice(m[0].length).trim() : "";
  var out=[], vx=null, tol=35, datum="";
  if(rest && !alIstLabel(rest)){ out.push(rest); vx=c.x; tol=120; }
  var nb=pg.lines[i].cells[j+1];
  if(!out.length && nb && !alIstLabel(nb.t) && !RE_DATUMZEILE.test(nb.t) && !/^[\d\s.,:\-\/]+$/.test(nb.t) && (nb.x-c.x)<260){ out.push(nb.t); vx=nb.x; }
  if(vx===null) vx=c.x;
  var lastY=pg.lines[i].y, miss=0;
  for(var k=i+1;k<pg.lines.length && out.length<8;k++){
    var L=pg.lines[k];
    if(Math.abs(lastY-L.y)>30) break;
    var best=null, bd=1e9;
    L.cells.forEach(function(cc){ var d=Math.abs(cc.x-vx); if(d<=tol && d<bd){ best=cc; bd=d; } });
    if(pg.excel && L.cells.some(function(cc){ return cc.x < vx-tol && alIstLabel(cc.t); })) break;   // Excel-Formular: neues Feld links
    if(!best){ if(out.length) break; if(++miss>2) break; lastY=L.y; continue; }
    if(RE_DATUMZEILE.test(best.t)){ datum=best.t; break; }
    if(alIstLabel(best.t)) break;
    out.push(best.t); lastY=L.y;
  }
  // "Eisenhammerstraße 15, A-" + "8670 Krieglach" zusammenführen, Zeilen an Kommas teilen
  var z=[];
  out.forEach(function(t){
    t=String(t).trim();
    if(z.length && /\b[A-Z]{1,3}\s*-\s*$/.test(z[z.length-1])) z[z.length-1]=z[z.length-1].replace(/\s*$/,"")+t;
    else z.push(t);
  });
  var teile=[];
  z.forEach(function(t){ t.split(/\s*,\s*/).forEach(function(x){ x=x.trim(); if(x) teile.push(x); }); });
  return {z:rechtsformAnhaengen(teile), datum:datum};
}
function alTeil(b,teil){
  var z=b.z, p=-1;
  if(teil==="datum") return b.datum;
  for(var q=z.length-1;q>=0;q--){ if(istPlzZeile(z[q])){ p=q; break; } }
  if(p<0) return teil==="name" ? (z[0]||"") : z.slice(1).join(", ");
  var ende=p+1; if(z[p+1] && RE_LAND.test(String(z[p+1]).trim())) ende=p+2;
  if(p>=2) return teil==="name" ? z.slice(0,p-1).join(", ") : z.slice(p-1,ende).join(", ");
  if(p===1) return teil==="name" ? z[0] : z.slice(1,ende).join(", ");
  return teil==="name" ? "" : z.slice(0,ende).join(", ");
}
/* Alle Fundstellen aller Labels prüfen, den Block mit Postleitzahl bevorzugen */
function ruleAllgemeinAdresse(pg,r){
  var bester=null, bs=-1;
  (r.labels||[]).forEach(function(label,li){
    var re=alLabelRe(label);
    for(var i=0;i<pg.lines.length;i++){
      var cs=pg.lines[i].cells;
      for(var j=0;j<cs.length;j++){
        if(!re.test(cs[j].t)) continue;
        var b=alBlock(pg,i,j,re); if(!b.z.length) continue;
        var plz=-1; b.z.forEach(function(x,q){ if(istPlzZeile(x)) plz=q; });
        var sc=(plz>=0?4:0)+(plz>=1?2:0)+(b.datum?1:0)-li*0.01;
        if(sc>bs){ bs=sc; bester=b; }
      }
    }
  });
  return bester ? alTeil(bester,r.teil) : "";
}
/* Wert neben oder unter einem Label: erst dieselbe Zeile (bis zum nächsten Label), dann darunter */
function ruleAllgemeinWert(pg,r){
  var mus=MUSTER[r.muster];
  var labels=r.labels||[];
  for(var a=0;a<labels.length;a++){
    var re=alLabelRe(labels[a]);
    for(var i=0;i<pg.lines.length;i++){
      var cs=pg.lines[i].cells;
      for(var j=0;j<cs.length;j++){
        var m=cs[j].t.match(re); if(!m) continue;
        var kand=[], rest=cs[j].t.slice(m[0].length).trim();
        if(rest) kand.push(rest);
        var xs=[cs[j].x];
        for(var k=j+1;k<cs.length;k++){ if(alIstLabel(cs[k].t)) break; kand.push(cs[k].t); if(k===j+1) xs.push(cs[k].x); }
        for(var d=1; d<=2 && i+d<pg.lines.length; d++){
          xs.forEach(function(x){
            pg.lines[i+d].cells.forEach(function(cc){ if(Math.abs(cc.x-x)<=35 && !alIstLabel(cc.t)) kand.push(cc.t); });
          });
        }
        if(r.alleZeilen){
          var zt=[]; kand.forEach(function(x){ x=String(x); if(/\d{1,2}[:.]\d{2}|\d{1,2}\s*(?:-|\u2013|bis)\s*\d{1,2}\s*Uhr/i.test(x) && zt.indexOf(x)<0) zt.push(x); });
          if(zt.length) return zt.join(" | ");
          continue;
        }
        for(var q=0;q<kand.length;q++){
          var mm=mus ? String(kand[q]).match(mus) : [kand[q]];
          if(!mm) continue;
          var w=mm[0];
          if(r.einheit){
            var nach=String(kand[q]).slice(mm.index+w.length);
            var n=toNumber(w);
            if(n!==null && /^\s*(?:t|to|tons?|tonnen)\b/i.test(nach)) w=String(Math.round(n*1000));
          }
          return w;
        }
      }
    }
  }
  return "";
}
var TEMPLATES = JSON.parse(JSON.stringify(DEFAULT_TEMPLATES));
var activeTpl = TEMPLATES[0].id;


/* ======================= Werkzeuge ======================= */
function $(id){ return root.querySelector("#"+id); }
function esc(s){ return String(s==null?"":s).replace(/[&<>"']/g,function(c){
  return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]; }); }
function pad(n){ return String(n).padStart(2,"0"); }
function norm(s){ return String(s==null?"":s).toLowerCase()
  .replace(/ä/g,"ae").replace(/ö/g,"oe").replace(/ü/g,"ue").replace(/ß/g,"ss").replace(/[^a-z0-9]/g,""); }
function reEsc(s){ return String(s).replace(/[.*+?^${}()|[\]\\]/g,"\\$&"); }
function show(el){ el.classList.remove("hidden"); }
function hide(el){ el.classList.add("hidden"); }
function tpl(){ for(var i=0;i<TEMPLATES.length;i++) if(TEMPLATES[i].id===activeTpl) return TEMPLATES[i]; return TEMPLATES[0]; }

function toNumber(v){
  if(typeof v==="number") return v;
  var s=String(v==null?"":v).trim().replace(/\s/g,"").replace(/[^\d.,\-]/g,"");
  if(!s) return null;
  var hasC=s.indexOf(",")>-1, hasD=s.indexOf(".")>-1;
  if(hasC&&hasD){ s = s.lastIndexOf(",")>s.lastIndexOf(".") ? s.replace(/\./g,"").replace(",",".") : s.replace(/,/g,""); }
  else if(hasC){ s = /^-?\d{1,3}(,\d{3})+$/.test(s) ? s.replace(/,/g,"") : s.replace(",","."); }
  else if(hasD){ if(/^-?\d{1,3}(\.\d{3})+$/.test(s)) s=s.replace(/\./g,""); }
  var n=parseFloat(s); return isNaN(n)?null:n;
}
function calendarDate(year, month, day) {
  const d = new Date(year, month - 1, day);
  return d.getFullYear() === year && d.getMonth() === month - 1 && d.getDate() === day ? d : null;
}
function parseDate(v){
  if(istDatum(v)) return Number.isNaN(v.getTime()) ? null : v;
  if(typeof v==="number" && v>20000 && v<80000) {
    const d = new Date(Math.round((v-25569)*86400000));
    return calendarDate(d.getUTCFullYear(), d.getUTCMonth()+1, d.getUTCDate());
  }
  var s=String(v==null?"":v).trim();
  var m=s.match(/(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/);
  if(m) return calendarDate(+m[1],+m[2],+m[3]);
  m=s.match(/(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{2,4})(?!\d)/);
  if(m){ var y=+m[3]; if(y<100) y+= y<70?2000:1900; return calendarDate(y,+m[2],+m[1]); }
  return null;
}
function fmtDate(v,mode){
  if(mode==="raw") return v==null?"":String(v).trim();
  var d=parseDate(v);
  if(!d||isNaN(d)) return v==null?"":String(v).trim();
  return mode==="iso" ? d.getFullYear()+"-"+pad(d.getMonth()+1)+"-"+pad(d.getDate())
                      : pad(d.getDate())+"."+pad(d.getMonth()+1)+"."+d.getFullYear();
}
function addWorkdays(d,n,cc){
  // Werktage = Mo-Fr ohne landesweite Feiertage im Land cc (Zielland der Zustellung)
  var r=new Date(d.getTime()), left=Math.abs(n), step=n<0?-1:1;
  while(left>0){
    r.setDate(r.getDate()+step); var wd=r.getDay();
    if(wd===0||wd===6) continue;
    var ft=cc ? feiertagAm(cc,r) : null;
    if(ft && !ft.reg) continue;
    left--;
  }
  return r;
}
var YES=["ja","j","x","xx","yes","y","true","wahr","1","tausch","getauscht","erfolgt","mittausch"];
var NO =["nein","n","no","false","falsch","0","kein","keintausch","ohne","ohnetausch","-",""];
function fmtBool(v){
  var t=norm(v);
  if(YES.indexOf(t)>-1) return "Ja";
  if(NO.indexOf(t)>-1) return "Nein";
  var n=toNumber(v); if(n!==null) return n>0?"Ja":"Nein";
  return t?"Ja":"Nein";
}
function fmtVal(raw,f){
  if(f.type==="date") return fmtDate(raw,$("datefmt").value);
  if(f.type==="num"){
    var sep=$("decsep").value;
    if(sep==="raw") return raw==null?"":String(raw).trim();
    var n=toNumber(raw); if(n===null) return raw==null?"":String(raw).trim();
    var t=n.toFixed(2); return sep===","?t.replace(".",","):t;
  }
  if(f.type==="int"){ var i=toNumber(raw); return i===null?(raw==null?"":String(raw).trim()):String(Math.round(i)); }
  if(f.type==="bool") return fmtBool(raw);
  return raw==null?"":String(raw).trim().replace(/\s+/g," ").replace(/\s+,/g,",");
}

/* =============== PDF: Zeilen und Spaltenzellen =============== */
async function readPdf(buf){
  const task = pdfjsLib.getDocument(pdfOptions(new Uint8Array(buf)));
  try {
    const pdf = await task.promise;
    if(pdf.numPages > MAX_PDF_PAGES) throw new Error('PDF überschreitet 500 Seiten. Bitte aufteilen.');
    const pages=[];
    for(let pn=1; pn<=pdf.numPages; pn++) {
      const page=await pdf.getPage(pn);
      try { pages.push(buildPage(await page.getTextContent())); }
      finally { page.cleanup(); }
    }
    return pages;
  } finally { await task.destroy(); }
}
function buildPage(tc){
  var items=[];
  tc.items.forEach(function(i){
    if(i.str && i.str.trim()) items.push({x:i.transform[4], y:i.transform[5], w:i.width||0, s:i.str});
  });
  items.sort(function(a,b){ return (b.y-a.y) || (a.x-b.x); });
  var lines=[];
  items.forEach(function(it){
    var last=lines[lines.length-1];
    if(last && Math.abs(last.y-it.y)<=3){ last.items.push(it); }
    else lines.push({y:it.y, items:[it]});
  });
  lines.forEach(function(L){
    L.items.sort(function(a,b){ return a.x-b.x; });
    var cells=[];
    L.items.forEach(function(it){
      var last=cells[cells.length-1];
      if(last && (it.x-last.x2)<12){ last.t += ((it.x-last.x2)>1?" ":"")+it.s; last.x2=it.x+it.w; }
      else cells.push({x:it.x, x2:it.x+it.w, t:it.s});
    });
    L.cells=[];
    cells.forEach(function(c){ var t=c.t.replace(/\s+/g," ").trim(); if(t) L.cells.push({x:c.x, x2:c.x2, t:t}); });
    L.text=L.cells.map(function(c){return c.t;}).join("   ");
  });
  return {lines:lines.filter(function(l){ return l.cells.length; })};
}
function pageText(pg){ return pg.lines.map(function(l){return l.text;}).join("\n"); }

function findLabel(pg,r){
  var label=r.label||"", nl=norm(label); if(!nl) return null;
  var want=Math.max(1,+r.nr||1), seen=0, genau=!!r.genau;
  for(var i=0;i<pg.lines.length;i++){
    var cs=pg.lines[i].cells;
    for(var j=0;j<cs.length;j++){
      var nt=norm(cs[j].t);
      if(genau ? (nt!==nl) : (r.anfang ? nt.indexOf(nl)!==0 : nt.indexOf(nl)===-1)) continue;
      seen++;
      if(seen<want) continue;
      var m=cs[j].t.match(new RegExp(reEsc(label)+"\\s*:?\\s*","i"));
      var eigen = m ? cs[j].t.slice(m.index+m[0].length).trim() : "";
      var rest=eigen, vx=cs[j].x;
      if((!rest || r.zelleNachLabel) && cs[j+1]){ rest=cs[j+1].t; vx=cs[j+1].x; }
      return {line:i, rest:rest, vx:vx, lx:cs[j].x, lx2:cs[j].x2, eigen:eigen};
    }
  }
  return null;
}
function schneide(s,r){
  if(!r.schneiden||!s) return s;
  try{ return s.replace(new RegExp(r.schneiden,"i"),"").trim(); }catch(e){ return s; }
}
function applyFaktor(v,r){
  var f=+r.faktor;
  if(!f || f===1 || !v) return v;
  var n=toNumber(v);
  if(n===null) return v;
  var p=n*f;
  return String(Math.round(p*1000)/1000);
}
function colCells(pg,from,vx,tol){
  var out=[];
  for(var i=from;i<pg.lines.length;i++){
    var found="";
    pg.lines[i].cells.forEach(function(c){ if(!found && Math.abs(c.x-vx)<=tol) found=c.t; });
    out.push({t:found, full:pg.lines[i].text});
  }
  return out;
}
function ruleLabel(pg,r){
  var hit=findLabel(pg,r); if(!hit) return "";
  var eigen=!!r.eigeneSpalte;
  var vx = eigen ? hit.lx : hit.vx;
  var look=Math.max(1,+r.zeilen||2);
  var parts=[ eigen ? hit.eigen : hit.rest ];
  if(r.rechtsbuendig && hit.lx2!=null){
    // Zahlen stehen rechtsbündig unter der Überschrift: Zelle mit passendem rechten Rand nehmen
    for(var ri=hit.line+1; ri<pg.lines.length && ri<=hit.line+look; ri++){
      var bz=null, bd=1e9;
      pg.lines[ri].cells.forEach(function(c){ if(c.x2==null) return; var d=Math.abs(c.x2-hit.lx2); if(d<=(+r.toleranz||12) && d<bd){ bd=d; bz=c; } });
      if(bz) parts.push(bz.t);
    }
  } else if(!r.nurZeile){
    var folge=colCells(pg,hit.line+1,vx,+r.toleranz||35).slice(0,look*3);
    for(var fi=0;fi<folge.length;fi++){
      if(r.stoppLeer && !folge[fi].t) break;
      parts.push(folge[fi].t);
    }
  }
  var mus=MUSTER[r.muster], out="";
  if(mus){
    for(var i=0;i<parts.length;i++){
      if(!parts[i]) continue;
      var m=schneide(parts[i],r).match(mus);
      if(m){ out=m[0]; break; }
    }
  } else {
    for(var k=0;k<parts.length;k++){
      var kand=schneide(parts[k],r);
      if(kand && !/:\s*$/.test(kand)){ out=kand; break; }
    }
  }
  return applyFaktor(out,r);
}
function ruleBlock(pg,r){
  var hit=findLabel(pg,r); if(!hit) return "";
  var von=Math.max(1,+r.von||1), anz=Math.max(1,+r.zeilen||5);
  var eigen=!!r.eigeneSpalte;
  var vx = eigen ? hit.lx : hit.vx;
  var kopf = eigen ? hit.eigen : hit.rest;
  var stop=null, stopZ=null, start=null;
  if(r.stop){ try{ stop=new RegExp(r.stop,"i"); }catch(e){} }
  if(r.stopZelle){ try{ stopZ=new RegExp(r.stopZelle,"i"); }catch(e){} }
  if(r.startMuster){ try{ start=new RegExp(r.startMuster,"i"); }catch(e){} }
  var trenner=(r.trenner!=null && r.trenner!=="") ? r.trenner : ", ";
  kopf=r.kopfIgnorieren ? "" : schneide(kopf,r);
  var all=kopf?[kopf]:[], miss=0, cap=von+anz+10;
  var cells=colCells(pg,hit.line+1,vx,+r.toleranz||35);
  for(var i=0;i<cells.length;i++){
    if(stop && stop.test(cells[i].full)) break;
    if(!cells[i].t){ miss++; if(miss>4) break; continue; }
    var zt=schneide(cells[i].t,r);
    if(!zt){ miss++; if(miss>4) break; continue; }
    if(stopZ && stopZ.test(zt)) break;
    miss=0; all.push(zt);
    if(all.length>=cap) break;
  }
  if(r.rechtsform) all=rechtsformAnhaengen(all);
  if(start){
    var k=-1;
    for(var j=0;j<all.length;j++){ if(start.test(all[j])){ k=j; break; } }
    all=(k>=0)?all.slice(k):[];
    return all.slice(0,anz).join(trenner);
  }
  return all.slice(von-1, von-1+anz).join(trenner);
}
/* Firmenname über zwei Zeilen ("GSD Verpackungen Gerhard Schürholz" / "GmbH"):
   eine Zeile, die nur aus der Rechtsform besteht, gehört zum Namen davor.
   Nur aktiv bei Regeln mit  rechtsform:true. */
var RE_RECHTSFORM=/^(?:&\s*)?(?:GmbH(?:\s*&\s*Co\.?\s*KG)?|AG(?:\s*&\s*Co\.?\s*KG)?|Co\.?\s*KG|KG|OG|SE|e\.\s?U\.|B\.\s?V\.?|BV|N\.\s?V\.?|NV|S\.\s?A\.?|S\.?p\.?A\.?|S\.?r\.?l\.?|s\.\s?r\.\s?o\.?|Sp\.\s?z\s?o\.\s?o\.?|Ltd\.?|Limited|Inc\.?|LLC|d\.\s?o\.\s?o\.?|Kft\.?|a\.\s?s\.?)\.?$/i;
function rechtsformAnhaengen(all){
  var out=[];
  all.forEach(function(z){
    if(out.length && RE_RECHTSFORM.test(String(z).trim())) out[out.length-1]+=" "+String(z).trim();
    else out.push(z);
  });
  return out;
}
function ruleRegex(text,r){
  if(!r.regex) return "";
  try{
    var re=new RegExp(r.regex,"im");
    var m=text.match(re);
    if(!m) return "";
    // format:"$1 - $2" setzt mehrere Gruppen zusammen (z. B. Auftragsnummer und PIN)
    if(r.format) return applyFaktor(String(r.format).replace(/\$(\d)/g,function(_,n){ return m[+n]||""; }).trim(),r);
    return applyFaktor(String(m[1]!==undefined?m[1]:m[0]).trim(),r);
  }catch(e){ return ""; }
}
/* Zwei Adressen nebeneinander ("001 Absender: …   Empfänger: …"):
   Die Zeilen ab dem Label bis zur Endzeile werden an der x-Position des
   rechten Labels geteilt. teil:"name" liefert die Namenszeilen,
   teil:"ort" Straße und PLZ/Ort. */
function ruleAdressspalte(pg,r){
  var nl=norm(r.label||""), nr=norm(r.rechtsLabel||"");
  if(!nl || !nr) return "";
  var ende=null; if(r.ende){ try{ ende=new RegExp(r.ende,"i"); }catch(e){} }
  var start=-1, xr=null;
  for(var i=0;i<pg.lines.length && start<0;i++){
    var cs=pg.lines[i].cells, hatL=false, xx=null;
    cs.forEach(function(c){
      var t=norm(c.t);
      if(t.indexOf(nl)>-1) hatL=true;
      if(xx===null && t.indexOf(nr)>-1) xx=c.x;
    });
    if(hatL && xx!==null){ start=i; xr=xx; }
  }
  if(start<0) return "";
  var reL=new RegExp("^\\s*\\d*\\s*"+reEsc(r.label)+"\\s*:?\\s*","i");
  var reR=new RegExp("^\\s*"+reEsc(r.rechtsLabel)+"\\s*:?\\s*","i");
  var zeilen=[];
  for(var k=start;k<pg.lines.length && zeilen.length<8;k++){
    if(k>start && ende && ende.test(pg.lines[k].text)) break;
    var li=[], re=[];
    pg.lines[k].cells.forEach(function(c){ (c.x < xr-5 ? li : re).push(c.t); });
    var z = r.seite==="rechts" ? re.join(" ").replace(reR,"") : li.join(" ").replace(reL,"");
    z=z.trim(); if(z) zeilen.push(z);
  }
  var p=-1;
  for(var q=zeilen.length-1;q>=0;q--){ if(/^(?:[A-Z]{1,3}\s*-\s*)?\d{4,5}\b/.test(zeilen[q])){ p=q; break; } }
  if(p<1) return r.teil==="name" ? zeilen.join(", ") : "";
  if(r.teil==="name") return zeilen.slice(0,Math.max(1,p-1)).join(", ");
  return zeilen.slice(Math.max(1,p-1),p+1).join(", ");
}


/* =============== Lieferplan (Kalenderraster) =============== */
function istDatum(v){
  return !!v && typeof v==="object" && typeof v.getTime==="function" && !isNaN(v.getTime());
}
function lpZeit(v){
  if(istDatum(v)) return pad(v.getHours())+":"+pad(v.getMinutes());
  return String(v==null?"":v).replace(/\s+/g," ").trim();
}
function lpDatum(v){
  return (istDatum(v) && v.getFullYear()>2000) ? v : null;
}
function lpBloecke(G){
  var out=[], kopf=[], zeilen={};
  for(var r=0;r<G.length;r++){
    var row=G[r]||[];
    for(var c=0;c<row.length;c++) if(String(row[c]==null?"":row[c]).trim()==="Montag"){ kopf.push([r,c]); zeilen[r]=1; }
  }
  var liste=Object.keys(zeilen).map(Number).sort(function(a,b){ return a-b; });
  kopf.forEach(function(k){
    var r=k[0], c=k[1], typ=null;
    for(var b=1;b<=4 && r-b>=0;b++){
      var j=(G[r-b]||[]).join(" ");
      if(j.indexOf("Ankommend")>-1){ typ="an"; break; }
      if(j.indexOf("Abgehend")>-1){ typ="ab"; break; }
    }
    if(!typ) return;
    var dates=[]; for(var d=0;d<7;d++) dates.push(lpDatum((G[r+1]||[])[c+d]));
    var naechste=liste.filter(function(z){ return z>r; });
    out.push({typ:typ, zeitSpalte:c-1, tag0:c, von:r+2,
              bis:(naechste.length?naechste[0]-1:G.length), dates:dates});
  });
  return out;
}
/* Kalenderwoche aus dem Containernamen dem richtigen Jahr zuordnen
   (KW 1 im Dezember-Plan = KW 1 des Folgejahres) */
function kwMontag(y,kw){ var j4=new Date(y,0,4), wd=(j4.getDay()+6)%7; var m=new Date(y,0,4-wd); m.setDate(m.getDate()+(kw-1)*7); return m; }
function wochenJahr(kw,datum){
  var d=parseDate(datum); if(!d||isNaN(d)||!kw) return 0;
  var best=0, bd=1e15;
  [d.getFullYear()-1,d.getFullYear(),d.getFullYear()+1].forEach(function(y){ var x=Math.abs(kwMontag(y,kw)-d); if(x<bd){ bd=x; best=y; } });
  return best;
}
function lpSammeln(t,f){
  var ab={}, an={}, treffer=0;
  var aliase=(t.aliase)||{};
  (f.sheets||[]).forEach(function(s){
    lpBloecke(s.grid).forEach(function(b){
      for(var r=b.von;r<b.bis;r++){
        var zeile=s.grid[r]||[];
        var zeit=lpZeit(zeile[b.zeitSpalte]);
        for(var d=0;d<7;d++){
          var roh=zeile[b.tag0+d];
          if(roh==null||roh==="") continue;
          String(roh).split("\n").forEach(function(ln){
            ln=ln.replace(/\s+/g," ").trim();
            // 24hCO = 24h-Tauschcontainer, CO = Container, D-CO = direkt geladen
            var m=ln.match(/(?:^|[^A-Za-z0-9-])(24hCO|D-CO|CO)\s+WE\s+(\S+)\s+(\d+)\s+KW\s*(\d+)/i);
            if(!m) return;
            treffer++;
            var art=/^24h/i.test(m[1]) ? "24hCO" : m[1].toUpperCase();
            var ziel=aliase[m[2].toUpperCase()]||m[2].toUpperCase();
            var jahr=wochenJahr(+m[4], b.dates[d]);
            var key=art+" WE "+ziel+" "+m[3]+" KW "+m[4]+(jahr?" /"+jahr:"");
            var topf=(b.typ==="ab")?ab:an;
            (topf[key]=topf[key]||[]).push({datum:b.dates[d], zeit:zeit, ziel:ziel, art:art, id:ziel+" "+m[3]+" KW "+m[4]+(jahr?" /"+jahr:""),
              blatt:s.name, r:r, c:b.tag0+d});
          });
        }
      }
    });
  });
  return {ab:ab, an:an, treffer:treffer};
}
function lpRecords(t,f){
  var E=lpSammeln(t,f), out=[], gesehen={}, namen=[];
  Object.keys(E.ab).forEach(function(n){ if(!gesehen[n]){ gesehen[n]=1; namen.push(n); } });
  Object.keys(E.an).forEach(function(n){ if(!gesehen[n]){ gesehen[n]=1; namen.push(n); } });
  namen.sort();
  // gleicher Container (Ziel, Nr., KW), aber im Plan einmal 24hCO und einmal D-CO/CO:
  // nur Abfahrt unter dem einen und nur Ankunft unter dem anderen Namen -> zusammenführen
  var proId={}, zusammen={};
  namen.forEach(function(n){ var e=(E.ab[n]||E.an[n]||[])[0]; if(e) (proId[e.id]=proId[e.id]||[]).push(n); });
  Object.keys(proId).forEach(function(id){
    var l=proId[id]; if(l.length!==2) return;
    var nurAb=l.filter(function(n){ return E.ab[n]&&!E.an[n]; }), nurAn=l.filter(function(n){ return E.an[n]&&!E.ab[n]; });
    if(nurAb.length===1 && nurAn.length===1){ E.an[nurAb[0]]=E.an[nurAn[0]]; zusammen[nurAb[0]]=nurAn[0]; }
  });
  namen=namen.filter(function(n){ for(var k in zusammen) if(zusammen[k]===n) return false; return true; });
  function frueh(liste){
    var m=null;
    (liste||[]).forEach(function(e){ if(e.datum && (!m || e.datum<m.datum)) m=e; });
    return m || (liste||[])[0] || null;
  }
  function spaet(liste){
    var m=null;
    (liste||[]).forEach(function(e){ if(e.datum && (!m || e.datum>m.datum)) m=e; });
    return m || (liste||[])[0] || null;
  }
  namen.forEach(function(n){
    var abL=E.ab[n]||[], anL=E.an[n]||[];
    var a=(t.ladedatumAus==="letzte") ? spaet(abL) : frueh(abL);
    var k=frueh(anL);
    var ziel=(a&&a.ziel)||(k&&k.ziel)||"";
    var z=(t.ziele&&t.ziele[ziel])||{stelle:"",ort:""};
    var fest=t.fest||{};
    var raw={
      ladestelle:fest.ladestelle||"", ladeort:fest.ladeort||"",
      entladestelle:z.stelle, entladeort:z.ort,
      ladedatum:a?a.datum:"", ladezeit:a?a.zeit:"",
      entladedatum:k?k.datum:"", entladezeit:k?k.zeit:"",
      ladenummer:(fest.ladenummer!==undefined?fest.ladenummer:n),
      entladenummer:(fest.entladenummer!==undefined?fest.entladenummer:""),
      abrechnungsreferenz:(fest.abrechnungsreferenz!==undefined?fest.abrechnungsreferenz:n),
      adr:(fest.adr||""),
      palettentausch:fest.palettentausch||"", anzahlpaletten:"",
      preis:"", gewicht:fest.gewicht||"", auftraggeber:fest.auftraggeber||""
    };
    var rec={};
    FIELDS.forEach(function(fd){ rec[fd.key]=fmtVal(raw[fd.key],fd); });
    rec.__src=f.name;
    rec.__extra=n;
    rec.__zellen=[a,k].filter(function(e){ return e && e.blatt; }).map(function(e){ return {blatt:e.blatt, r:e.r, c:e.c}; });
    var art=(a&&a.art)||(k&&k.art)||"";
    rec.__bemerkung=[ art==="24hCO" ? "24h-Tauschcontainer" : art==="D-CO" ? "Direktladung (D-CO)" : art==="CO" ? "Container (CO)" : "" ];
    if(zusammen[n]) rec.__hinweise=[{feld:"Zustelldatum", text:"Im Plan als „"+n.replace(/ \/\d{4}$/,"")+"“ abgefahren, aber als „"+zusammen[n].replace(/ \/\d{4}$/,"")+"“ angekommen \u2013 bitte prüfen"}];
    rec.__sort=sortSchluessel(raw.ladedatum);
    out.push(rec);
  });
  return out;
}


/* =============== PbDispo (Monatsraster Campine) =============== */
function cpMonat(f){
  var i,j,s,v;
  for(i=0;i<(f.sheets||[]).length;i++){
    var G=f.sheets[i].grid;
    for(j=0;j<Math.min(G.length,8);j++){
      var row=G[j]||[];
      for(s=0;s<row.length;s++){
        v=row[s];
        if(istDatum(v) && v.getFullYear()>2000) return {jahr:v.getFullYear(), monat:v.getMonth()};
      }
    }
  }
  // Ersatz: Name des Tabellenblatts ("PbDispo092026") - gehört zum Inhalt der Datei, nicht zum Dateinamen
  for(i=0;i<(f.sheets||[]).length;i++){
    var m=String(f.sheets[i].name||"").match(/(0[1-9]|1[0-2])(20\d{2})/);
    if(m) return {jahr:+m[2], monat:(+m[1])-1};
  }
  return null;
}
function cpRecords(t,f){
  var mm=cpMonat(f); if(!mm) return [];
  var fest=t.fest||{}, out=[];
  (f.sheets||[]).forEach(function(s){
    var G=s.grid, aktiv=null, aktivZeile=-1;
    for(var r=0;r<G.length;r++){
      var row=G[r]||[];
      var b=String(row[1]==null?"":row[1]).trim();
      var m=b.match(/^(\d{1,2})\.$/);
      if(m){
        var tag=+m[1];
        var d=new Date(mm.jahr, mm.monat, tag);
        aktiv=(d.getDate()===tag)?d:null; aktivZeile=r;
      }
      if(!aktiv) continue;
      for(var c=0;c<row.length-1;c++){
        if(String(row[c]==null?"":row[c]).trim().toLowerCase()!=="x") continue;
        var nr=String(row[c+1]==null?"":row[c+1]).trim();
        if(!/^\d{3,7}-\d+$/.test(nr)) continue;
        var zu=addWorkdays(aktiv, +t.laufzeitWerktage||3, normPlzOrt(teileAdresse(fest.entladeort||"").plz).cc);
        var raw={
          ladestelle:fest.ladestelle||"", ladeort:fest.ladeort||"",
          entladestelle:fest.entladestelle||"", entladeort:fest.entladeort||"",
          ladedatum:aktiv, ladezeit:"", entladedatum:zu, entladezeit:"",
          ladenummer:nr, entladenummer:"", abrechnungsreferenz:nr, adr:(fest.adr||""),
          palettentausch:fest.palettentausch||"", anzahlpaletten:"",
          preis:"", gewicht:fest.gewicht||"", auftraggeber:fest.auftraggeber||""
        };
        var rec={};
        FIELDS.forEach(function(fd){ rec[fd.key]=fmtVal(raw[fd.key],fd); });
        rec.__src=f.name;
        rec.__sort=sortSchluessel(raw.ladedatum);
        rec.__zellen=[{blatt:s.name, r:aktivZeile, c:1},{blatt:s.name, r:r, c:c},{blatt:s.name, r:r, c:c+1}];   // für die Original-Ansicht
        out.push(rec);
      }
    }
  });
  return out;
}

/* =============== Bleidisposition (Umicore): Ladedatum und Zustelltag stehen im Plan =============== */
/* "28.09." ohne Jahr: das Jahr, das am nächsten am Planmonat liegt (Dezember-Plan mit "29.11.", Jänner-Plan mit "29.12.") */
function bdDatum(v,mm){
  if(istDatum(v)) return v.getFullYear()>2000 ? new Date(v.getFullYear(),v.getMonth(),v.getDate()) : null;
  var m=String(v==null?"":v).trim().match(/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})?$/); if(!m) return null;
  var tag=+m[1], mon=+m[2]-1, y;
  if(m[3]){ y=+m[3]; if(y<100) y+=2000; }
  else {
    var basis=new Date(mm.jahr,mm.monat,15), best=null;
    [mm.jahr-1,mm.jahr,mm.jahr+1].forEach(function(j){ var d=new Date(j,mon,tag); if(!best || Math.abs(d-basis)<Math.abs(best-basis)) best=d; });
    y=best.getFullYear();
  }
  var d=new Date(y,mon,tag); return (d.getMonth()===mon && d.getDate()===tag) ? d : null;
}
function bdRecords(t,f){
  var mm=cpMonat(f); if(!mm) return [];
  var S=t.spalten||{lade:0, zustell:1}, re=new RegExp(t.nrMuster||"^\\d{2,5}/\\d{1,4}$"), fest=t.fest||{}, out=[];
  (f.sheets||[]).forEach(function(s){
    var G=s.grid, zu=null, zuZeile=-1, lade=null, ladeZeile=-1;
    for(var r=0;r<G.length;r++){
      var row=G[r]||[];
      var m=String(row[S.zustell]==null?"":row[S.zustell]).trim().match(/^(\d{1,2})\.$/);
      if(m){ var tag=+m[1], d=new Date(mm.jahr,mm.monat,tag); zu=(d.getDate()===tag)?d:null; zuZeile=r; lade=null; ladeZeile=-1; }
      var a=row[S.lade];
      if(a!=="" && a!=null){ var ld=bdDatum(a,mm); if(ld){ lade=ld; ladeZeile=r; } }
      if(!zu) continue;
      for(var c=0;c<row.length-1;c++){
        if(String(row[c]==null?"":row[c]).trim().toLowerCase()!=="x") continue;
        var nr=String(row[c+1]==null?"":row[c+1]).trim();
        if(!re.test(nr)) continue;
        var raw={
          ladestelle:fest.ladestelle||"", ladeort:fest.ladeort||"",
          entladestelle:fest.entladestelle||"", entladeort:fest.entladeort||"",
          ladedatum:lade||"", ladezeit:"", entladedatum:zu, entladezeit:"",
          ladenummer:"", entladenummer:"", abrechnungsreferenz:(t.referenzVorsatz||"")+nr, adr:(fest.adr||""),
          palettentausch:fest.palettentausch||"", anzahlpaletten:"", preis:"", gewicht:fest.gewicht||"", auftraggeber:fest.auftraggeber||""
        };
        var rec={};
        FIELDS.forEach(function(fd){ rec[fd.key]=fmtVal(raw[fd.key],fd); });
        rec.__src=f.name;
        rec.__sort=sortSchluessel(raw.ladedatum||raw.entladedatum);
        rec.__zellen=[{blatt:s.name, r:zuZeile, c:S.zustell},{blatt:s.name, r:r, c:c},{blatt:s.name, r:r, c:c+1}]
          .concat(ladeZeile>=0 ? [{blatt:s.name, r:ladeZeile, c:S.lade}] : []);
        out.push(rec);
      }
    }
  });
  return out;
}

/* =============== Datensätze =============== */
function excelCell(row,headers,spec){
  var s=String(spec||"").trim(); if(!s) return "";
  if(/^[A-Za-z]{1,3}$/.test(s)){
    var idx=XLSX.utils.decode_col(s.toUpperCase());
    return row[idx]!==undefined?row[idx]:"";
  }
  var n=norm(s), i=-1, j;
  for(j=0;j<headers.length;j++){ if(norm(headers[j])===n){ i=j; break; } }
  if(i===-1 && n.length>=3){ for(j=0;j<headers.length;j++){ if(norm(headers[j]).indexOf(n)>-1){ i=j; break; } } }
  return i===-1?"":(row[i]!==undefined?row[i]:"");
}
function evalRule(r,ctx){
  // Eine Liste von Regeln: die erste, die etwas findet, gilt
  if(Object.prototype.toString.call(r)==="[object Array]"){
    for(var i=0;i<r.length;i++){ var w=evalRule(r[i],ctx); if(w) return w; }
    return "";
  }
  r=r||{typ:"leer"};
  if(r.typ==="vorlagenfeld") return readDocumentTemplateField(r,ctx);
  if(r.typ==="fest") return r.wert||"";
  if(r.typ==="leer"||r.typ==="werktage") return "";
  if(ctx.kind==="pdf"){
    if(r.typ==="label") return ruleLabel(ctx.pg,r);
    if(r.typ==="block") return ruleBlock(ctx.pg,r);
    if(r.typ==="regex") return ruleRegex(ctx.text,r);
    if(r.typ==="adressspalte") return ruleAdressspalte(ctx.pg,r);
    if(r.typ==="allgemeinAdresse") return ruleAllgemeinAdresse(ctx.pg,r);
    if(r.typ==="allgemeinWert") return ruleAllgemeinWert(ctx.pg,r);
    return "";
  }
  if(r.typ==="spalte") return excelCell(ctx.row,ctx.headers,r.spalte);
  if(r.typ==="regex") return ruleRegex(ctx.row.join(" "),r);
  return "";
}
function buildRecord(t,ctx){
  if(t.ignorieren && ctx.kind==="pdf" && ctx.pg && ctx.pg.lines){
    var reI=new RegExp(t.ignorieren), pgI={}; Object.keys(ctx.pg).forEach(function(k){ pgI[k]=ctx.pg[k]; });
    pgI.lines=ctx.pg.lines.filter(function(l){ return !reI.test(l.text||""); });
    ctx={kind:ctx.kind, pg:pgI, text:pageText(pgI), src:ctx.src};
  }
  var raw={};
  FKEYS.forEach(function(k){
    raw[k]=evalRule((t.regeln&&t.regeln[k])||{typ:"leer"},ctx);
  });
  /* Varianten: abweichende Regeln, wenn ein bereits gelesenes Feld passt
     (z. B. Sirl: Ladestelle in Österreich -> Ladereferenz = Best.-Nr.) */
  (t.varianten||[]).forEach(function(va){
    var re=null; try{ re=new RegExp(va.wenn.muster,"i"); }catch(e){}
    if(!re || !re.test(String(raw[va.wenn.feld]||""))) return;
    Object.keys(va.regeln||{}).forEach(function(k){ raw[k]=evalRule(va.regeln[k],ctx); });
  });
  if(t.nachbearbeitung && NACHBEARBEITUNG[t.nachbearbeitung]) NACHBEARBEITUNG[t.nachbearbeitung](raw,ctx);
  FKEYS.forEach(function(k){
    var r=(t.regeln&&t.regeln[k])||{};
    if(r.typ!=="werktage") return;
    var base=parseDate(raw[r.basis]);
    raw[k]= base ? addWorkdays(base, +r.tage||0, normPlzOrt(teileAdresse(raw.entladeort||"").plz).cc) : "";
  });
  var extra={};
  if(ctx.kind==="pdf"){
    if(!raw.fixtermin){ extra.fix=fixterminAus(ctx.pg.lines||[]); raw.fixtermin = extra.fix ? "Ja" : "Nein"; }
    var ad=adrAus(ctx.text), adrJa=String(raw.adr||"").trim()!=="" && fmtBool(raw.adr)==="Ja";
    raw.adr=(adrJa||ad.ja) ? "Ja" : "Nein";
    extra.adrUN=ad.un; extra.adrOffen=!(adrJa||ad.ja||ad.nein||t.adrFeld||t.adrStandard);
    extra.aend=aenderungAus(ctx.text);
  }
  var rec={};
  FIELDS.forEach(function(f){ rec[f.key]=fmtVal(raw[f.key],f); });
  if(raw.__gpTemplate) rec.__gpTemplate=raw.__gpTemplate;
  if(extra.fix) rec.__fix=extra.fix;
  if(extra.adrUN) rec.__adrUN=extra.adrUN;
  if(extra.adrOffen!==undefined) rec.__adrOffen=extra.adrOffen;
  if(extra.aend) rec.__aend=extra.aend;
  if(ctx.kind==="pdf"){ var gpr=gpRegel(raw.auftraggeber, ctx.text); if(gpr) rec.__gp=gpr; }
  rec.__src=ctx.src||"";
  rec.__sort=sortSchluessel(raw.ladedatum);
  return rec;
}
function sortSchluessel(v){
  var d=parseDate(v);
  return (d && !isNaN(d.getTime())) ? d.getTime() : null;
}

/* =============== Dateien =============== */
var FILES=[];
var drop=$("drop"), fileInput=$("file");
drop.addEventListener("click",function(){ fileInput.click(); });
drop.addEventListener("keydown",function(e){ if(e.key==="Enter"||e.key===" "){ e.preventDefault(); fileInput.click(); } });
["dragenter","dragover"].forEach(function(ev){ drop.addEventListener(ev,function(e){ e.preventDefault(); drop.classList.add("hot"); }); });
["dragleave","drop"].forEach(function(ev){ drop.addEventListener(ev,function(e){ e.preventDefault(); drop.classList.remove("hot"); }); });
drop.addEventListener("drop",function(e){
  if(!e.dataTransfer.files || !e.dataTransfer.files.length){
    $("loaderr").innerHTML=""; err("Es kam keine Datei an. Aus Outlook bitte die E-Mail oder den Anhang direkt auf das Feld ziehen – klappt das nicht, die E-Mail zuerst speichern (Datei → Speichern unter, Format Outlook-Nachricht .msg) und die gespeicherte Datei hineinziehen.");
    return;
  }
  addFiles(e.dataTransfer.files); });
fileInput.addEventListener("change",function(e){ addFiles(e.target.files); e.target.value=""; });

function err(msg){ $("loaderr").insertAdjacentHTML("beforeend",'<div class="warn">'+msg+'</div>'); }

/* Doppelt geladene Aufträge
   1) Datei mit identischem Inhalt (egal wie sie heißt) wird nicht noch einmal übernommen.
   2) Derselbe Auftrag in zwei verschiedenen Dateien (z. B. neu gedruckt, Änderungsversion,
      alter und neuer Lieferplan) wird gemeldet und in der Vorschau markiert. */
var FILE_ID=0, MELDUNGEN=[], DUP_REC={}, DUP_FILE={};
function hashBytes(buf){
  var a=new Uint8Array(buf), h1=0xdeadbeef^a.length, h2=0x41c6ce57^a.length;
  for(var i=0;i<a.length;i++){ var c=a[i]; h1=Math.imul(h1^c,2654435761); h2=Math.imul(h2^c,1597334677); }
  h1=Math.imul(h1^(h1>>>16),2246822507)^Math.imul(h2^(h2>>>13),3266489909);
  h2=Math.imul(h2^(h2>>>16),2246822507)^Math.imul(h1^(h1>>>13),3266489909);
  return (h2>>>0).toString(16)+(h1>>>0).toString(16)+":"+a.length;
}
function auftragsSchluessel(r){
  var refs=[r.abrechnungsreferenz,r.ladenummer,r.entladenummer].map(function(x){ return String(x==null?"":x).trim(); });
  if(refs.join("")) return r.__tpl+"|R|"+refs.join("|");
  if(r.__extra) return r.__tpl+"|X|"+String(r.__extra).trim();   // Container im Lieferplan: Name bleibt, Termin kann sich ändern
  return auftragsSchluesselAlt(r);
}
/* Schlüssel ohne Referenzen bis Stand 14.10.2026 (Termine im Schlüssel) – für ältere Einträge im Exportgedächtnis */
function auftragsSchluesselAlt(r){
  var o=[r.ladedatum,r.entladedatum,r.ladestelle,r.ladeort,r.entladestelle,r.entladeort,r.__extra].map(function(x){ return String(x==null?"":x).trim(); });
  if(!o.join("")) return null;
  return r.__tpl+"|O|"+o.join("|");
}
function auftragsText(r){
  if(r.abrechnungsreferenz) return "Frachtzahlerreferenz "+r.abrechnungsreferenz;
  if(r.ladenummer) return "Absenderreferenz "+r.ladenummer;
  if(r.entladenummer) return "Empfängerreferenz "+r.entladenummer;
  return "Ladung "+(r.ladedatum||"")+" "+(r.ladestelle||"")+" \u2192 "+(r.entladestelle||"");
}
function findeDoppelte(){
  DUP_REC={}; DUP_FILE={};
  var map={};
  RECORDS.forEach(function(r){ var k=auftragsSchluessel(r); if(k!==null) (map[k]=map[k]||[]).push(r); });
  var paare={}, liste=[];
  Object.keys(map).forEach(function(k){
    var g=map[k], ids=[], namen=[];
    g.forEach(function(r){ if(ids.indexOf(r.__fid)<0){ ids.push(r.__fid); namen.push(r.__datei); } });
    if(ids.length<2) return;            // mehrfach in derselben Datei ist kein Doppel
    g.forEach(function(r){ DUP_REC[r.__key]=true; DUP_FILE[r.__fid]=true; });
    var pk=ids.slice().sort().join("|");
    if(!paare[pk]){ paare[pk]={namen:namen, anzahl:0, beispiel:auftragsText(g[0])}; liste.push(paare[pk]); }
    paare[pk].anzahl++;
  });
  return liste;
}
function zeigeDoppelte(liste){
  if(!liste.length){ $("dupwarn").innerHTML=""; return; }
  $("dupwarn").innerHTML='<div class="warn"><b>Doppelte Aufträge</b><br>'+liste.map(function(p){
    var n=p.namen.map(function(x){ return "„"+esc(x)+"“"; });
    var dateien=n.slice(0,-1).join(", ")+" und "+n[n.length-1];
    return p.anzahl===1
      ? dateien+" enthalten denselben Auftrag ("+esc(p.beispiel)+")."
      : dateien+" enthalten "+p.anzahl+" gleiche Aufträge (z. B. "+esc(p.beispiel)+").";
  }).join("<br>")+'<br>Bitte die überholte Datei mit \u2715 entfernen, sonst steht der Auftrag mehrfach im CSV. Betroffene Zeilen sind in der Vorschau rot markiert.</div>';
}

function addFiles(list){
  if(!databaseReady || exporting) return Promise.resolve();
  const arr=Array.from(list);
  pendingImports++;
  $("download").disabled=true;
  root.setAttribute('aria-busy','true');
  importQueue=importQueue.then(async function(){
    $("loaderr").textContent=""; MELDUNGEN=[];
    for(const f of arr) {
      try { await saveOriginal(f); await addOne(f); }
      catch(e) { err("„"+esc(f.name)+"“ konnte nicht gelesen werden: "+esc(e.message)); }
    }
    MELDUNGEN.forEach(err);
    UNGESICHERT=true;
  }).catch(function(e){ err(esc(e.message)); }).finally(function(){
    pendingImports--;
    root.setAttribute('aria-busy', String(pendingImports>0));
    renderFiles(); renderAll();
  });
  return importQueue;
}
function addOne(file){
  if(!/\.(pdf|xlsx|xls|xlsm|csv|tsv|msg|eml)$/i.test(file.name)) return Promise.reject(new Error('Nicht unterstütztes Dateiformat.'));
  if(file.size > MAX_FILE_BYTES) return Promise.reject(new Error('Datei überschreitet 25 MB. Bitte aufteilen.'));
  return file.arrayBuffer().then(function(buf){
    if(buf.byteLength > MAX_FILE_BYTES) throw new Error('Datei überschreitet 25 MB. Bitte aufteilen.');
    var hash=hashBytes(buf);   // vor dem Lesen: pdf.js übernimmt den Puffer
    for(var k=0;k<FILES.length;k++){
      if(FILES[k].hash===hash){
        MELDUNGEN.push("„"+esc(file.name)+"“ ist inhaltlich identisch mit „"+esc(FILES[k].name)
          +"“ und wurde nicht noch einmal übernommen.");
        return;
      }
    }
    var ext=(file.name.split(".").pop()||"").toLowerCase();
    if(ext==="msg"||ext==="eml") return mailEinlesen(file,buf,ext);
    var rec={name:file.name, hash:hash, __id:++FILE_ID};
    if(file.mail) rec.mail=file.mail;
    if(ext==="pdf"){
      if(!pdfjsLib) throw new Error("PDF-Bibliothek nicht geladen");
      rec.kind="pdf";
      rec.bytes=new Uint8Array(buf.slice(0));   // Kopie für die Vorschau (pdf.js übernimmt den Puffer)
      return readPdf(buf).then(function(pages){
        rec.pages=pages;
        rec.text=pages.map(pageText).join("\n");
        rec.tplId=detectTpl(rec); FILES.push(rec);
      });
    }
    if(!window.XLSX) throw new Error("Excel-Bibliothek nicht geladen");
    rec.kind="excel";
    var wb=XLSX.read(new Uint8Array(buf),{type:"array",cellDates:true});
    if(!wb.SheetNames.length) throw new Error('Die Arbeitsmappe enthält keine Tabellenblätter.');
    let cells=0;
    for(const name of wb.SheetNames) {
      const ref=wb.Sheets[name] && wb.Sheets[name]['!ref'];
      if(ref) { const range=XLSX.utils.decode_range(ref); cells+=(range.e.r+1)*(range.e.c+1); }
    }
    if(cells>MAX_SHEET_CELLS) throw new Error('Tabellenraster überschreitet 250.000 Zellen. Bitte aufteilen.');
    rec.sheets=wb.SheetNames.map(function(n){
      // Raster immer ab A1, auch wenn Spalte A oder Zeile 1 leer ist (Spaltennummern bleiben fest)
      var ws=wb.Sheets[n], opt={header:1,raw:true,defval:"",blankrows:true};
      if(ws && ws["!ref"]){ var rg=XLSX.utils.decode_range(ws["!ref"]); rg.s.r=0; rg.s.c=0; opt.range=rg; }
      return {name:n, grid:XLSX.utils.sheet_to_json(ws,opt)};
    });
    rec.sheet=wb.SheetNames[0];
    rec.grid=rec.sheets[0].grid;
    rec.text=rec.sheets.map(function(s){
      return s.grid.slice(0,40).map(function(r){ return (r||[]).join(" "); }).join("\n");
    }).join("\n");
    rec.tplId=detectTpl(rec); FILES.push(rec);
  });
}
function tplKind(t){ return (t.quelle==="lieferplan"||t.quelle==="pbdispo"||t.quelle==="bleidispo"||t.quelle==="ergaenzung"||t.quelle==="allgemeinExcel") ? "excel" : (t.quelle||"pdf"); }
function trialCount(t,f){
  if(t.quelle==="lieferplan"){
    try{ return Math.min(lpSammeln(t,f).treffer, 40); }catch(e){ return 0; }
  }
  if(t.quelle==="pbdispo"){
    try{ return Math.min(cpRecords(t,f).length, 40); }catch(e){ return 0; }
  }
  if(t.quelle==="bleidispo"){
    try{ return Math.min(bdRecords(t,f).length, 40); }catch(e){ return 0; }
  }
  if(t.quelle==="ergaenzung"){
    try{ return Math.min(penggPositionen(f).pos.length*2, 40); }catch(e){ return 0; }
  }
  var ctx;
  if(f.kind==="pdf"){
    var all=[]; f.pages.forEach(function(p){ all=all.concat(p.lines); });
    ctx={kind:"pdf", pg:{lines:all}, text:f.text, src:f.name};
  } else {
    var grid=t.custom?(f.sheets?.[(t.sheetIndex||1)-1]?.grid||[]):f.grid;
    var hr=Math.max(0,(+t.headerrow||1)-1);
    var headers=(grid[hr]||[]).map(function(h){ return String(h==null?"":h).trim(); });
    ctx={kind:"excel", headers:headers, row:(grid[hr+1]||[]), src:f.name};
  }
  var rec, n=0;
  try{ rec=buildRecord(t,ctx); }catch(e){ return 0; }
  FKEYS.forEach(function(k){
    var r=(t.regeln&&t.regeln[k])||{};
    if(r.typ==="fest"||r.typ==="leer"||r.typ==="werktage"||(r.typ==="vorlagenfeld"&&["leer","fest"].includes(r.art))) return;
    if(rec[k] && rec[k]!=="Nein") n++;
  });
  return n;
}
function detectTpl(f){
  var ntext=norm(f.text), best=null, bestScore=-1, bestSig=0;
  TEMPLATES.forEach(function(t){
    if(tplKind(t)!==f.kind) return;
    if(t.allgemein) return;   // nie automatisch
    var sig=0;
    // signaturAlle: ALLE Begriffe müssen vorkommen, sonst kommt die Vorlage nicht in Frage
    if(t.signaturAlle){
      var alle=t.signaturAlle.split(/[,;|]/).map(norm).filter(function(w){ return !!w; });
      for(var a=0;a<alle.length;a++){ if(ntext.indexOf(alle[a])===-1) return; }
      sig+=50*alle.length;
    }
    (t.signatur||"").split(/[,;|]/).forEach(function(w){
      w=norm(w); if(w && ntext.indexOf(w)>-1) sig+=50;
    });
    var s=sig+trialCount(t,f);
    if(s>bestScore){ bestScore=s; best=t; bestSig=sig; }
  });
  f.score=bestScore;
  // Nur wenn der Absender eindeutig erkannt wurde UND die Regeln greifen
  f.auto=(bestSig>0 && bestScore>=bestSig+2);
  return best ? best.id : TEMPLATES[0].id;
}

function tplName(id){
  var n="unbekannt";
  TEMPLATES.forEach(function(t){ if(t.id===id) n=t.name; });
  return n;
}
function renderFiles(){
  var box=$("files");
  if(!FILES.length){ hide(box); box.innerHTML=""; return; }
  show(box);
  box.innerHTML=FILES.map(function(f,i){
    var meta = f.kind==="pdf" ? f.pages.length+" Seite(n)"
             : (f.sheets&&f.sheets.length>1 ? f.sheets.length+" Tabellenblätter"
             : 'Blatt \u201E'+esc(f.sheet)+'\u201C, '+f.grid.length+" Zeilen");
    if(f.mail) meta+=' · aus E-Mail \u201E'+esc(f.mail.length>40?f.mail.slice(0,40)+"…":f.mail)+'\u201C';
    var offen = !f.auto || f.zeigeAuswahl;
    var pick;
    if(offen){
      var offenOhne=!f.auto&&!f.manual;
      var reihe=TEMPLATES.filter(function(t){ return t.allgemein && tplKind(t)===f.kind; })
                 .concat(TEMPLATES.filter(function(t){ return !t.allgemein && !t.test; }));
      var opts=(offenOhne ? '<option value="" selected>\u2014 Vorlage wählen \u2014</option>' : '')
        +reihe.map(function(t){
        return '<option value="'+t.id+'"'+(!offenOhne&&t.id===f.tplId?" selected":"")+'>'+esc(t.name)+'</option>'; }).join("");
      pick='<select aria-label="Kundenvorlage" data-i="'+i+'" class="uk-select ftpl">'+opts+'</select>';
    } else {
      pick='<span class="tplname">'+esc(tplName(f.tplId))+'</span>'
          +'<button class="uk-button uk-button-text linkbtn" data-p="'+i+'">ändern</button>';
    }
    var tA=tplById(f.tplId)||{};
    var tag = (f.manual&&tA.allgemein) ? '<span class="tag allg">allgemein \u2013 prüfen</span>'
            : f.manual ? '<span class="tag sel">selbst gewählt</span>'
            : f.auto  ? '<span class="tag ok">erkannt</span>'
                      : '<span class="tag warn">nicht erkannt \u2014 bitte wählen</span>';
    return '<div class="frow'+(f.auto||f.manual?"":" unknown")+'"><div class="nm">'+esc(f.name)
      +'<em>'+meta+' '+tag+'</em></div>'
      +'<div class="pick">'+pick+'</div>'
      +'<div class="cnt" id="fc_'+i+'"></div>'
      +'<div class="x"><button data-x="'+i+'" title="Entfernen">&#10005;</button></div></div>';
  }).join("");
  Array.prototype.forEach.call(box.querySelectorAll(".ftpl"),function(s){
    s.onchange=function(){
      var f=FILES[+s.getAttribute("data-i")];
      if(!s.value) return;
      f.tplId=s.value; f.manual=true; f.zeigeAuswahl=false;
      renderFiles(); renderAll();
    }; });
  Array.prototype.forEach.call(box.querySelectorAll("[data-p]"),function(b){
    b.onclick=function(){ FILES[+b.getAttribute("data-p")].zeigeAuswahl=true; renderFiles(); }; });
  Array.prototype.forEach.call(box.querySelectorAll("[data-x]"),function(b){
    b.onclick=function(){
      const removed=FILES.splice(+b.getAttribute("data-x"),1)[0];
      if(QUELLE.datei===removed) quelleZu();
      if(removed.__pdfTask) removed.__pdfTask.destroy();
      UNGESICHERT=true;
      renderFiles(); renderAll();
    }; });
}

/* =============== Ausgabe =============== */
var RECORDS=[];
var OVERRIDES={};
function recordsForFile(f){
  // Nicht erkannte Dateien liefern erst Zeilen, wenn eine Vorlage gewählt wurde
  if(!f.auto && !f.manual) return [];
  var t=TEMPLATES[0];
  TEMPLATES.forEach(function(x){ if(x.id===f.tplId) t=x; });
  var out=[];
  if(t.quelle==="lieferplan"){
    out=lpRecords(t,f);
  } else if(t.quelle==="pbdispo"){
    out=cpRecords(t,f);
  } else if(t.quelle==="bleidispo"){
    out=bdRecords(t,f);
  } else if(t.quelle==="allgemeinExcel"){
    out=allgemeinExcelRecords(t,f);
  } else if(t.quelle==="ergaenzung"){
    out=[];   // liefert selbst keine Zeilen, ergänzt nur die zugehörigen PDF-Aufträge
  } else if(f.kind==="pdf"){
    var groups;
    if(t.modus==="seite") groups=f.pages;
    else if(t.modus==="abschnitt") groups=abschnitte(t,f);
    else { var all=[]; f.pages.forEach(function(p){ all=all.concat(p.lines); }); groups=(!t.custom && sammelGruppen(t,f)) || [{lines:all}]; }
    groups.forEach(function(pg,gi){
      var tt=(pg.sammel && pg.tpl) ? pg.tpl : t;
      var rec=buildRecord(tt,{kind:"pdf",pg:pg,text:pageText(pg),src:f.name});
      if(tt!==t) rec.__tplTeil=tt.id;
      rec.__seite = pg.seiten ? pg.seiten[0] : (t.modus==="seite" ? gi : seiteVon(f,pg));
      if(pg.sammel) rec.__sammel={nr:gi+1, von:groups.length};
      if(t.formatAus){ var fm=pageText(pg).match(new RegExp(t.formatAus,"im")); if(fm) rec.__formatTpl=fm[1]; }
      out.push(rec);
    });
    if(t.rundlauf) rundlaufLadedatum(t,out);
  } else {
    var grid=t.custom?(f.sheets?.[(t.sheetIndex||1)-1]?.grid||[]):f.grid;
    var hr=Math.max(0,(+t.headerrow||1)-1);
    var headers=(grid[hr]||[]).map(function(h){ return String(h==null?"":h).trim(); });
    grid.slice(hr+1).forEach(function(row){
      row=row||[];
      var empty=true;
      row.forEach(function(c){ if(String(c==null?"":c).trim()!=="") empty=false; });
      if(empty) return;
      var rec=buildRecord(t,{kind:"excel",headers:headers,row:row,src:f.name});
      var any=false;
      FKEYS.forEach(function(k){ if(k!=="palettentausch" && rec[k]) any=true; });
      if(any) out.push(rec);
    });
  }
  var fid=(f.__id!=null) ? "f"+f.__id : f.name;
  out.forEach(function(rec,i){
    rec.__sourceHash=f.hash; rec.__key=fid+"#"+i; rec.__fid=fid; rec.__tpl=rec.__tplTeil||t.id; rec.__datei=f.name;
    if(rec.__adrOffen===undefined) rec.__adrOffen = !t.adrStandard && !t.adrFeld && rec.adr!=="Ja";
  });
  return out;
}
/* Ein PDF mit mehreren Aufträgen (z. B. Sirl-Rundlauf "001 Absender …", "002 Absender …"):
   jeder Abschnitt wird ein eigener Datensatz; die Kopfzeilen (Tour-Nr. usw.)
   gelten für alle Abschnitte. */
function abschnitte(t,f){
  var all=[]; f.pages.forEach(function(p){ all=all.concat(p.lines); });
  var re; try{ re=new RegExp(t.abschnitt,"i"); }catch(e){ return [{lines:all}]; }
  var kopf=[], teile=[], cur=null;
  all.forEach(function(l){
    if(re.test(l.text)){ cur={lines:t.ohneKopf ? [] : kopf.slice()}; teile.push(cur); }
    if(cur) cur.lines.push(l); else kopf.push(l);
  });
  return teile.length ? teile : [{lines:all}];
}

/* Rundlauf (Sirl): Die Retourladung wird am Tag geladen, an dem der Exportauftrag
   entladen wird. Jeder Abschnitt, der nicht die Export-Bedingung erfüllt, bekommt
   als Ladedatum das Entladedatum des vorhergehenden Exportabschnitts. */
function rundlaufLadedatum(t,recs){
  var re; try{ re=new RegExp(t.rundlauf.export.muster,"i"); }catch(e){ return; }
  var letzterExport=null;
  recs.forEach(function(rec){
    if(re.test(String(rec[t.rundlauf.export.feld]||""))){ letzterExport=rec; return; }
    if(letzterExport && letzterExport.entladedatum){
      rec.ladedatum=letzterExport.entladedatum;
      rec.__sort=sortSchluessel(rec.ladedatum);
    }
  });
}

/* Sammel-PDF: mehrere Aufträge desselben Kunden in einer Datei.
   Jede Seite wird nach der Frachtzahlerreferenz gefragt; wechselt sie, beginnt ein neuer Auftrag.
   Seiten ohne Referenz (z. B. AGB) gehören zum Auftrag davor. */
function seiteVon(f,pg){
  var erste=(pg.lines||[])[0]; if(!erste) return 0;
  for(var i=0;i<f.pages.length;i++) if(f.pages[i].lines.indexOf(erste)>-1) return i;
  return 0;
}
function sammelGruppen(t,f){
  if(t.allgemein || t.test || !f.pages || f.pages.length<2) return null;
  // je Seite: welcher Kunde (Vorlage) und welche Frachtzahlerreferenz?
  var info=f.pages.map(function(p){
    var tt=t;
    if(f.auto && !f.manual){
      var teil={kind:"pdf", pages:[p], text:pageText(p), name:f.name}, id=detectTpl(teil);
      if(teil.auto) TEMPLATES.forEach(function(x){ if(x.id===id) tt=x; });
    }
    var r=tt.regeln && tt.regeln.abrechnungsreferenz, v="";
    if(r && r.typ!=="fest" && r.typ!=="leer"){ try{ v=String(evalRule(r,{kind:"pdf",pg:p,text:pageText(p)})||"").trim(); }catch(e){} }
    var fm=(tt.formate||{}).abrechnungsreferenz, fre=null; try{ if(fm) fre=new RegExp(fm.re); }catch(e){}
    // nur echte Referenzen zählen (Ziffer, Kundenformat) - "Tournummer vermerkt" in AGB-Seiten ist keine
    if(!/\d/.test(v) || (fre && !fre.test(v))) v="";
    return {tpl:tt, ref:v, key:v ? tt.id+"|"+v : ""};
  });
  var keys=info.map(function(x){ return x.key; }).filter(function(k,i,a){ return k && a.indexOf(k)===i; });
  if(keys.length<2) return null;
  var gruppen=[], cur=null;
  f.pages.forEach(function(p,i){
    var k=info[i].key;
    if(!cur || (k && cur.key && k!==cur.key)){ cur={lines:[], sammel:true, seiten:[], key:"", tpl:null}; gruppen.push(cur); }
    if(k && !cur.key){ cur.key=k; cur.tpl=info[i].tpl; }
    cur.lines=cur.lines.concat(p.lines); cur.seiten.push(i);
  });
  return gruppen.length>1 ? gruppen : null;
}

/* ---- Pengg Thörl: Excel-Auftrag liefert Gewicht und Anliefertermin zu den PDF-Abholaufträgen ---- */
function penggPositionen(f){
  var res={pos:[], zeit:"", datum:null};
  var grid=(f.sheets&&f.sheets[0]) ? f.sheets[0].grid : (f.grid||[]);
  var hr=-1, cA=-1, cP=-1, cM=-1, cD=-1;
  for(var i=0;i<grid.length && hr<0;i++){
    var row=grid[i]||[];
    for(var j=0;j<row.length;j++){ if(/^\s*Auftr\.?\s*Nr/i.test(String(row[j]==null?"":row[j]))){ hr=i; break; } }
  }
  if(hr<0) return res;
  // Auftragsdatum aus dem Kopf ("Datum:   30 09 2026") - bewusst NICHT aus dem Dateinamen
  for(var d0=0; d0<hr && !res.datum; d0++){
    var dr=grid[d0]||[];
    for(var d1=0; d1<dr.length; d1++){
      if(!/^\s*Datum\s*:?\s*$/i.test(String(dr[d1]==null?"":dr[d1]))) continue;
      for(var d2=d1+1; d2<dr.length; d2++){
        var dv=dr[d2]; if(dv===""||dv==null) continue;
        if(istDatum(dv)){ res.datum=dv; break; }
        var dm=String(dv).match(/(\d{1,2})[\s.\/-]+(\d{1,2})[\s.\/-]+(\d{4})/);
        if(dm) res.datum=new Date(+dm[3],+dm[2]-1,+dm[1]);
        break;
      }
      break;
    }
  }
  (grid[hr]||[]).forEach(function(v,j){
    var s=String(v==null?"":v);
    if(/^\s*Auftr\.?\s*Nr/i.test(s)) cA=j;
    else if(/^\s*Pos/i.test(s)) cP=j;
    else if(/Menge/i.test(s)) cM=j;
    else if(/Anlieferung/i.test(s)) cD=j;
  });
  if(cA<0||cP<0) return res;
  for(var k=hr;k<=hr+2 && k<grid.length;k++){
    var z=String(((grid[k]||[])[cD])==null?"":(grid[k]||[])[cD]).match(/(\d{1,2})[.:](\d{2})\s*Uhr/i);
    if(z && cD>=0){ res.zeit=pad(+z[1])+":"+z[2]; break; }
  }
  for(var r=hr+1;r<grid.length;r++){
    var g=grid[r]||[], a=String(g[cA]==null?"":g[cA]).trim(), p=String(g[cP]==null?"":g[cP]).trim();
    if(!/^\d{6,8}$/.test(a) || !/^\d{1,3}$/.test(p)) continue;
    res.pos.push({schluessel:a+"/"+(+p), kg:cM>=0?toNumber(g[cM]):null, datum:cD>=0?g[cD]:""});
  }
  return res;
}
var NACHBEARBEITUNG={
  testformular:function(raw,ctx){
    // Testfälle mit eigener Lade-/Entladestelle: "Absender" bleibt Absender, "Ladestelle" ist die Stelle
    function feld(l){ var mm=String(ctx.text||"").match(new RegExp("(?:^|   )"+l+":((?:(?!   ).)*)","m")); return mm?mm[1].trim():""; }
    var ls=feld("Ladestelle"), lsa=feld("Ladestelle-Adresse"), es=feld("Entladestelle"), esa=feld("Entladestelle-Adresse");
    if(ls||lsa){ raw.absender=raw.ladestelle; raw.absenderort=raw.ladeort; raw.ladestelle=ls; raw.ladeort=lsa; }
    if(es||esa){ raw.empfaenger=raw.entladestelle; raw.empfaengerort=raw.entladeort; raw.entladestelle=es; raw.entladeort=esa; }
    var m=String(raw.entladedatum||"").match(/^\+\s*(\d+)\s*Werktage?/i);
    if(m){ var b=parseDate(raw.ladedatum); raw.entladedatum = b ? addWorkdays(b,+m[1],normPlzOrt(teileAdresse(raw.entladeort||"").plz).cc) : ""; }
  },
  pengg:function(raw,ctx){
    var keys={};
    (ctx.pg.lines||[]).forEach(function(l){
      var m=String(l.text).match(/^\s*(\d{6,8})\s+(\d{1,3})\s+\d/);
      if(m) keys[m[1]+"/"+(+m[2])]=true;
    });
    var kg=0, treffer=0, datum=null, zeit="", ladedatum=null;
    FILES.forEach(function(x){
      if(x.kind!=="excel" || x.tplId!=="pengg-excel" || !(x.auto||x.manual)) return;
      var pp=penggPositionen(x);
      pp.pos.forEach(function(p){
        if(!keys[p.schluessel]) return;
        treffer++;
        if(p.kg!==null) kg+=p.kg;
        var d=parseDate(p.datum);
        if(d && !isNaN(d) && (!datum || d<datum)) datum=d;
        if(pp.zeit) zeit=pp.zeit;
        if(pp.datum) ladedatum=pp.datum;
      });
    });
    if(!treffer) return;
    if(RE_GP.test(tplById("pengg-excel")?.auftraggeberGp||"")) raw.__gpTemplate="pengg-excel";
    if(kg) raw.gewicht=String(Math.round(kg));
    if(datum) raw.entladedatum=datum;
    if(ladedatum) raw.ladedatum=ladedatum;   // Ladedatum = Datum im Excel-Auftrag
    if(zeit) raw.entladezeit="08:00-"+zeit;   // "Anlieferung bis spät. 13.00 Uhr" -> 08:00-13:00
  }
};

/* ================= Länder, PLZ/Ort einheitlich "A-8402 Werndorf" (Kfz-Länderkennzeichen wie im shipping.NET-Import) ================= */
var LAENDER={
  AT:["A","AT","AUT","Österreich","Oesterreich","Austria"],
  DE:["D","DE","DEU","Deutschland","Germany"],
  NL:["NL","NLD","Niederlande","Netherlands","Nederland","Holland"],
  BE:["B","BE","BEL","Belgien","Belgium","Belgique","België","Belgie"],
  PL:["PL","POL","Polen","Poland","Polska"],
  SI:["SLO","SI","SVN","Slowenien","Slovenia","Slovenija"],
  HR:["HR","HRV","Kroatien","Croatia","Hrvatska"],
  CZ:["CZ","CZE","Tschechien","Czech Republic","Czechia","Česko","Cesko"],
  SK:["SK","SVK","Slowakei","Slovakia","Slovensko"],
  HU:["H","HU","HUN","Ungarn","Hungary","Magyarország"],
  IT:["I","IT","ITA","Italien","Italy","Italia"],
  FR:["F","FR","FRA","Frankreich","France"],
  CH:["CH","CHE","Schweiz","Switzerland","Suisse","Svizzera"],
  LI:["FL","LI","LIE","Liechtenstein"],
  LU:["L","LU","LUX","Luxemburg","Luxembourg"],
  DK:["DK","DNK","Dänemark","Daenemark","Denmark"],
  RS:["SRB","RS","Serbien","Serbia","Srbija"],
  BA:["BIH","BA","Bosnien","Bosnia","Bosnien und Herzegowina"],
  RO:["RO","ROU","Rumänien","Romania"],
  BG:["BG","BGR","Bulgarien","Bulgaria"],
  ES:["E","ES","ESP","Spanien","Spain","España"],
  SE:["S","SE","SWE","Schweden","Sweden"],
  GB:["GB","UK","Großbritannien","Grossbritannien","United Kingdom","England"],
  NO:["N","NO","NOR","Norwegen","Norway","Norge"],
  IS:["IS","ISL","Island","Iceland"],
  TR:["TR","TUR","Türkei","Tuerkei","Turkey","Türkiye"],
  UA:["UA","UKR","Ukraine"],
  MD:["MD","MDA","Moldau","Moldawien","Moldova"],
  ME:["MNE","ME","Montenegro","Crna Gora"],
  MK:["MK","MKD","NMK","Nordmazedonien","Mazedonien","North Macedonia"],
  AL:["AL","ALB","Albanien","Albania"],
  XK:["XK","RKS","Kosovo"],
  GR:["GR","GRC","Griechenland","Greece"],
  PT:["P","PT","PRT","Portugal"],
  FI:["FIN","FI","Finnland","Finland","Suomi"],
  EE:["EST","EE","Estland","Estonia"],
  LV:["LV","LVA","Lettland","Latvia"],
  LT:["LT","LTU","Litauen","Lithuania"]
};
var PLZ_FORMAT={ AT:/^\d{4}$/, DE:/^\d{5}$/, NL:/^\d{4} ?[A-Z]{2}$/, BE:/^\d{4}$/, PL:/^\d{2}-\d{3}$/, SI:/^\d{4}$/,
  HR:/^\d{5}$/, CZ:/^\d{3} ?\d{2}$/, SK:/^\d{3} ?\d{2}$/, HU:/^\d{4}$/, IT:/^\d{5}$/, FR:/^\d{5}$/, CH:/^\d{4}$/,
  LI:/^\d{4}$/, LU:/^\d{4}$/, DK:/^\d{4}$/, RS:/^\d{5}$/, BA:/^\d{5}$/, RO:/^\d{6}$/, BG:/^\d{4}$/, ES:/^\d{5}$/, SE:/^\d{3} ?\d{2}$/,
  NO:/^\d{4}$/, IS:/^\d{3}$/, TR:/^\d{5}$/, UA:/^\d{5}$/, MD:/^\d{4}$/, ME:/^\d{5}$/, MK:/^\d{4}$/, AL:/^\d{4}$/, XK:/^\d{5}$/,
  GR:/^\d{3} ?\d{2}$/, PT:/^\d{4}-\d{3}$/, FI:/^\d{5}$/, EE:/^\d{5}$/, LV:/^\d{4}$/, LT:/^\d{5}$/ };
var PLZ_TEXT={ AT:"4 Ziffern", DE:"5 Ziffern", NL:"4 Ziffern + 2 Buchstaben", BE:"4 Ziffern", PL:"NN-NNN", SI:"4 Ziffern", HR:"5 Ziffern",
  CZ:"NNN NN", SK:"NNN NN", HU:"4 Ziffern", IT:"5 Ziffern", FR:"5 Ziffern", CH:"4 Ziffern", LI:"4 Ziffern", LU:"4 Ziffern", DK:"4 Ziffern",
  RS:"5 Ziffern", BA:"5 Ziffern", RO:"6 Ziffern", BG:"4 Ziffern", ES:"5 Ziffern", SE:"NNN NN",
  NO:"4 Ziffern", IS:"3 Ziffern", TR:"5 Ziffern", UA:"5 Ziffern", MD:"4 Ziffern", ME:"5 Ziffern", MK:"4 Ziffern", AL:"4 Ziffern", XK:"5 Ziffern",
  GR:"NNN NN", PT:"NNNN-NNN", FI:"5 Ziffern", EE:"5 Ziffern", LV:"4 Ziffern", LT:"5 Ziffern" };
/* Ausgabe vor der PLZ: internationales Kfz-Kennzeichen (A-, D-, B- …) – intern bleibt der ISO-Code */
var KFZ={AT:"A",DE:"D",BE:"B",SI:"SLO",HU:"H",IT:"I",FR:"F",LI:"FL",LU:"L",RS:"SRB",BA:"BIH",ES:"E",SE:"S",NO:"N",ME:"MNE",MK:"NMK",XK:"RKS",PT:"P",FI:"FIN",EE:"EST"};
function kfz(cc){ return KFZ[cc]||cc||""; }
var LAND_INDEX=null;
function landCode(tok){
  if(!LAND_INDEX){
    LAND_INDEX={};
    Object.keys(LAENDER).forEach(function(cc){ LAENDER[cc].forEach(function(n){ LAND_INDEX[norm(n)]=cc; }); });
  }
  return LAND_INDEX[norm(tok)]||"";
}
/* liefert {text, cc, fehler, hinweis}; fehler: "" | "land" | "plz" | "widerspruch" | "unbekannt" */
function normPlzOrt(s){
  s=String(s==null?"":s).replace(/\s+/g," ").trim();
  var res={text:s, cc:"", fehler:"", hinweis:""};
  if(!s) return res;
  var cc1="", cc2="", rest=s, m;
  m=rest.match(/^([A-Za-z]{1,3})\s*-\s*(?=\d)/) || rest.match(/^([A-Z]{1,3})\s+(?=\d)/);
  if(!m) m=rest.match(/^(GB|UK)\s*-\s*(?=[A-Z]{1,2}\d)/i);   // britische Postcodes beginnen mit Buchstaben
  if(m && landCode(m[1])){ cc1=landCode(m[1]); rest=rest.slice(m[0].length); }
  var teile=rest.split(/\s*,\s*/);
  while(teile.length>1 && landCode(teile[teile.length-1])){ cc2=cc2||landCode(teile[teile.length-1]); teile.pop(); }
  rest=teile.join(" ").trim();
  var w=rest.match(/^(.*\S)\s+(\S+)$/);   // "8761 Pöls Österreich" (ohne Komma, nur ausgeschriebene Namen)
  if(w && w[2].length>3 && landCode(w[2]) && /\d/.test(w[1])){ cc2=cc2||landCode(w[2]); rest=w[1]; }
  var cc=cc1||cc2;
  if(cc1 && cc2 && cc1!==cc2){ res.fehler="widerspruch"; res.hinweis="Länderangaben widersprechen sich ("+kfz(cc1)+" / "+kfz(cc2)+")"; }
  var plz="", ort="";
  if(cc==="GB"){ m=rest.match(/^([A-Z]{1,2}\d[A-Z\d]?)\s*(\d[A-Z]{2})\b\s*(.*)$/i); if(m){ plz=m[1].toUpperCase()+" "+m[2].toUpperCase(); ort=m[3]; } }
  if(cc==="NL"){ m=rest.match(/^(\d{4})\s?([A-Za-z]{2})\b\s*(.*)$/); if(m){ plz=m[1]+" "+m[2].toUpperCase(); ort=m[3]; } }
  if(!plz && (cc==="CZ"||cc==="SK"||cc==="SE")){ m=rest.match(/^(\d{3})\s?(\d{2})\b\s*(.*)$/); if(m){ plz=m[1]+" "+m[2]; ort=m[3]; } }
  if(!plz){ m=rest.match(/^(\d{4}-\d{3}|\d{2}-\d{3}|\d{3,6})\b\s*(.*)$/); if(m){ plz=m[1]; ort=m[2]; } }
  if(!plz){
    res.text=(cc?kfz(cc)+"-":"")+rest;
    if(!res.fehler){ res.fehler="unbekannt"; res.hinweis="Postleitzahl nicht erkannt"+(cc?"":" und Land fehlt")+" – bitte prüfen"; }
    res.cc=cc; return res;
  }
  ort=ort.replace(/^[\s,]+|[\s,]+$/g,"");
  res.cc=cc;
  res.text=(cc?kfz(cc)+"-":"")+plz+(ort?" "+ort:"");
  if(!res.fehler){
    if(!cc){ res.fehler="land"; res.hinweis="Länderkennung fehlt (z. B. A-, D-) – bitte ergänzen"; }
    else if(PLZ_FORMAT[cc] && !PLZ_FORMAT[cc].test(plz)){ res.fehler="plz"; res.hinweis="PLZ „"+plz+"“ passt nicht zu "+kfz(cc)+" (erwartet: "+PLZ_TEXT[cc]+")"; }
  }
  return res;
}

/* ================= Feiertage je Land ================= */
function ostern(y){   // gregorianisch
  var a=y%19,b=Math.floor(y/100),c=y%100,d=Math.floor(b/4),e=b%4,f=Math.floor((b+8)/25),g=Math.floor((b-f+1)/3),
      h=(19*a+b-d-g+15)%30,i=Math.floor(c/4),k=c%4,l=(32+2*e+2*i-h-k)%7,m=Math.floor((a+11*h+22*l)/451),
      mo=Math.floor((h+l-7*m+114)/31),da=((h+l-7*m+114)%31)+1;
  return new Date(y,mo-1,da);
}
function osternOrthodox(y){   // julianisch, umgerechnet (gültig 1900-2099: +13 Tage)
  var a=y%4,b=y%7,c=y%19,d=(19*c+15)%30,e=(2*a+4*b-d+34)%7,mo=Math.floor((d+e+114)/31),da=((d+e+114)%31)+1;
  var j=new Date(y,mo-1,da); j.setDate(j.getDate()+13); return j;
}
function plusTage(d,n){ var r=new Date(d.getFullYear(),d.getMonth(),d.getDate()); r.setDate(r.getDate()+n); return r; }
function tagKey(d){ return d.getFullYear()+"-"+pad(d.getMonth()+1)+"-"+pad(d.getDate()); }
var FT_CACHE={};
/* Eintrag: [MM-TT oder Ostern-Abstand, Name, Regionen ("" = landesweit)] */
function feiertage(cc,y){
  var k=cc+y; if(FT_CACHE[k]) return FT_CACHE[k];
  var E=ostern(y), list=[];
  function f(md,name,reg){ list.push({d:new Date(y,+md.slice(0,2)-1,+md.slice(3)), name:name, reg:reg||""}); }
  function o(off,name,reg,basis){ list.push({d:plusTage(basis||E,off), name:name, reg:reg||""}); }
  if(cc==="AT"){ f("01-01","Neujahr"); f("01-06","Heilige Drei Könige"); o(1,"Ostermontag"); f("05-01","Staatsfeiertag");
    o(39,"Christi Himmelfahrt"); o(50,"Pfingstmontag"); o(60,"Fronleichnam"); f("08-15","Mariä Himmelfahrt");
    f("10-26","Nationalfeiertag"); f("11-01","Allerheiligen"); f("12-08","Mariä Empfängnis"); f("12-25","Christtag"); f("12-26","Stefanitag"); }
  if(cc==="DE"){ f("01-01","Neujahr"); o(-2,"Karfreitag"); o(1,"Ostermontag"); f("05-01","Tag der Arbeit"); o(39,"Christi Himmelfahrt");
    o(50,"Pfingstmontag"); f("10-03","Tag der Deutschen Einheit"); f("12-25","1. Weihnachtstag"); f("12-26","2. Weihnachtstag");
    f("01-06","Heilige Drei Könige",{voll:"BW BY ST"}); f("03-08","Internationaler Frauentag",{voll:"BE MV"});
    o(60,"Fronleichnam",{voll:"BW BY HE NW RP SL", teil:"SN TH"}); f("08-15","Mariä Himmelfahrt",{voll:"SL", teil:"BY"});
    f("08-08","Augsburger Friedensfest",{voll:"BY", plz:/^861[5-9]\d$/});
    f("09-20","Weltkindertag",{voll:"TH"}); f("10-31","Reformationstag",{voll:"BB HB HH MV NI SN ST SH TH"});
    f("11-01","Allerheiligen",{voll:"BW BY NW RP SL"});
    var n23=new Date(y,10,23), bb=plusTage(n23,-(((n23.getDay()+7)-3)%7||7)); list.push({d:bb, name:"Buß- und Bettag", reg:{voll:"SN"}}); }
  if(cc==="NL"){ f("01-01","Nieuwjaarsdag"); o(-2,"Goede Vrijdag","nicht überall arbeitsfrei"); o(1,"Tweede Paasdag");
    var kd=new Date(y,3,27); if(kd.getDay()===0) kd=new Date(y,3,26); list.push({d:kd,name:"Koningsdag",reg:""});
    f("05-05","Bevrijdingsdag", (y%5===0)?"":"nur alle 5 Jahre allgemein arbeitsfrei"); o(39,"Hemelvaartsdag"); o(50,"Tweede Pinksterdag");
    f("12-25","Eerste Kerstdag"); f("12-26","Tweede Kerstdag"); }
  if(cc==="BE"){ f("01-01","Nieuwjaar"); o(1,"Paasmaandag"); f("05-01","Dag van de Arbeid"); o(39,"Hemelvaart"); o(50,"Pinkstermaandag");
    f("07-21","Nationale feestdag"); f("08-15","Onze-Lieve-Vrouw-Hemelvaart"); f("11-01","Allerheiligen"); f("11-11","Wapenstilstand"); f("12-25","Kerstmis"); }
  if(cc==="PL"){ f("01-01","Nowy Rok"); f("01-06","Trzech Króli"); o(1,"Poniedziałek Wielkanocny"); f("05-01","Święto Pracy");
    f("05-03","Święto Konstytucji"); o(60,"Boże Ciało"); f("08-15","Wniebowzięcie"); f("11-01","Wszystkich Świętych");
    f("11-11","Święto Niepodległości"); if(y>=2025) f("12-24","Wigilia"); f("12-25","Boże Narodzenie"); f("12-26","Drugi dzień Świąt"); }
  if(cc==="SI"){ f("01-01","Novo leto"); f("01-02","Novo leto"); f("02-08","Prešernov dan"); o(1,"Velikonočni ponedeljek");
    f("04-27","Dan upora"); f("05-01","Praznik dela"); f("05-02","Praznik dela"); f("06-25","Dan državnosti"); f("08-15","Marijino vnebovzetje");
    f("10-31","Dan reformacije"); f("11-01","Dan spomina na mrtve"); f("12-25","Božič"); f("12-26","Dan samostojnosti"); }
  if(cc==="HR"){ f("01-01","Nova godina"); f("01-06","Bogojavljenje"); o(1,"Uskrsni ponedjeljak"); f("05-01","Praznik rada");
    f("05-30","Dan državnosti"); o(60,"Tijelovo"); f("06-22","Dan antifašističke borbe"); f("08-05","Dan pobjede"); f("08-15","Velika Gospa");
    f("11-01","Svi sveti"); f("11-18","Dan sjećanja"); f("12-25","Božić"); f("12-26","Sveti Stjepan"); }
  if(cc==="CZ"){ f("01-01","Nový rok"); o(-2,"Velký pátek"); o(1,"Velikonoční pondělí"); f("05-01","Svátek práce"); f("05-08","Den vítězství");
    f("07-05","Cyril a Metoděj"); f("07-06","Jan Hus"); f("09-28","Den české státnosti"); f("10-28","Vznik Československa");
    f("11-17","Den boje za svobodu"); f("12-24","Štědrý den"); f("12-25","1. svátek vánoční"); f("12-26","2. svátek vánoční"); }
  if(cc==="HU"){ f("01-01","Újév"); f("03-15","Nemzeti ünnep"); o(-2,"Nagypéntek"); o(1,"Húsvéthétfő"); f("05-01","A munka ünnepe");
    o(50,"Pünkösdhétfő"); f("08-20","Államalapítás"); f("10-23","Nemzeti ünnep"); f("11-01","Mindenszentek"); f("12-25","Karácsony"); f("12-26","Karácsony"); }
  if(cc==="IT"){ f("01-01","Capodanno"); f("01-06","Epifania"); o(1,"Pasquetta"); f("04-25","Festa della Liberazione"); f("05-01","Festa del Lavoro");
    f("06-02","Festa della Repubblica"); f("08-15","Ferragosto"); if(y>=2026) f("10-04","San Francesco","seit 2026 – bitte prüfen");
    f("11-01","Ognissanti"); f("12-08","Immacolata"); f("12-25","Natale"); f("12-26","Santo Stefano"); }
  if(cc==="FR"){ f("01-01","Jour de l'an"); o(1,"Lundi de Pâques"); f("05-01","Fête du Travail"); f("05-08","Victoire 1945"); o(39,"Ascension");
    o(50,"Lundi de Pentecôte"); f("07-14","Fête nationale"); f("08-15","Assomption"); f("11-01","Toussaint"); f("11-11","Armistice"); f("12-25","Noël"); }
  if(cc==="CH"){ f("01-01","Neujahr"); o(39,"Auffahrt"); f("08-01","Bundesfeiertag"); f("12-25","Weihnachten");
    f("01-02","Berchtoldstag","kantonal"); o(-2,"Karfreitag","kantonal"); o(1,"Ostermontag","kantonal"); o(50,"Pfingstmontag","kantonal"); f("12-26","Stephanstag","kantonal"); }
  if(cc==="RS"){ var O=osternOrthodox(y); f("01-01","Nova godina"); f("01-02","Nova godina"); f("01-07","Božić"); f("02-15","Dan državnosti");
    f("02-16","Dan državnosti"); o(-2,"Veliki petak","",O); o(0,"Vaskrs","",O); o(1,"Vaskršnji ponedeljak","",O);
    f("05-01","Praznik rada"); f("05-02","Praznik rada"); f("11-11","Dan primirja"); }
  FT_CACHE[k]=list; return list;
}
var FT_LAENDER=["AT","DE","NL","BE","PL","SI","HR","CZ","HU","IT","FR","CH","RS"];
function feiertagAm(cc,d,plzText){
  if(!cc || FT_LAENDER.indexOf(cc)<0) return null;
  var key=tagKey(d), l=feiertage(cc,d.getFullYear());
  for(var i=0;i<l.length;i++){
    var e=l[i]; if(tagKey(e.d)!==key) continue;
    if(!e.reg || typeof e.reg==="string") return e;
    // DE: regionaler Feiertag, Bundesland(er) aus der PLZ-Leitregion
    if(e.reg.plz){ var pm=String(plzText||"").match(/\d{5}/); if(pm && e.reg.plz.test(pm[0])) return {name:e.name, reg:"", info:"(Stadt Augsburg)"}; continue; }
    var P=bundeslaender(plzText), voll=e.reg.voll.split(" "), teil=(e.reg.teil||"").split(" ").filter(function(x){ return x; });
    if(P.every(function(x){ return voll.indexOf(x)<0 && teil.indexOf(x)<0; })) continue;
    if(P.every(function(x){ return voll.indexOf(x)>-1; })) return {name:e.name, reg:"", info:"(Bundesland laut PLZ: "+P.join("/")+")"};
    var unbekannt=P.length>=BL_ALLE.length;   // keine/unbekannte PLZ
    return {name:e.name, reg:"gilt in "+voll.join(", ")+(teil.length?", teilweise "+teil.join(", "):"")+(unbekannt?"":"; PLZ-Gebiet: "+P.join("/"))};
  }
  return null;
}
var WOCHENTAG=["Sonntag","Montag","Dienstag","Mittwoch","Donnerstag","Freitag","Samstag"];

/* ================= Zeitfenster nach Wochentag ================= */
var TAG_RE="(?:Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday|Mon|Tues|Tue|Wed|Thurs|Thur|Thu|Fri|Sat|Sun|Mo|Di|Mi|Do|Fr|Sa|So)\\.?";
var TAGSPEC_RE=new RegExp("(?:^|[^A-Za-zÄÖÜäöüß])((?:täglich|taeglich|daily)|"+TAG_RE+"(?:\\s*(?:-|\\u2013|bis|to)\\s*"+TAG_RE+")?(?:\\s*[,/+&]\\s*"+TAG_RE+"(?:\\s*(?:-|\\u2013)\\s*"+TAG_RE+")?)*)(?![A-Za-zÄÖÜäöüß])\\s*:?","gi");
function tagNr(t){
  t=norm(t);
  var M={mo:1,montag:1,mon:1,monday:1,di:2,dienstag:2,tue:2,tues:2,tuesday:2,mi:3,mittwoch:3,wed:3,wednesday:3,do:4,donnerstag:4,thu:4,thur:4,thurs:4,thursday:4,
         fr:5,freitag:5,fri:5,friday:5,sa:6,samstag:6,sat:6,saturday:6,so:0,sonntag:0,sun:0,sunday:0};
  return M.hasOwnProperty(t)?M[t]:-1;
}
function tageAus(spec){
  if(/^(täglich|taeglich|daily)$/i.test(spec.trim())) return [0,1,2,3,4,5,6];
  var set={};
  spec.split(/\s*[,/+&]\s*/).forEach(function(teil){
    var r=teil.split(/\s*(?:-|–|bis|to)\s*/i);
    var a=tagNr(r[0]), b=r.length>1?tagNr(r[1]):a;
    if(a<0||b<0) return;
    for(var i=a, n=0; n<8; n++){ set[i]=true; if(i===b) break; i=(i+1)%7; }
  });
  return Object.keys(set).map(Number);
}
function zeitBereiche(s){
  var out=[], m;
  var re=/(?<![\d.:])(\d{1,2})[:.](\d{2})(?![\d.])\s*(?:Uhr|h)?\s*(?:-|–|bis|und|and|to|till)\s*(\d{1,2})[:.](\d{2})(?![\d.])/gi;
  while((m=re.exec(s))){ out.push([+m[1],m[2],+m[3],m[4]]); }
  if(!out.length){
    var re2=/(?<![\d.:])(\d{1,2})\s*(?:-|–|bis)\s*(\d{1,2})\s*Uhr/gi;
    while((m=re2.exec(s))){ out.push([+m[1],"00",+m[2],"00"]); }
  }
  return out.filter(function(x){ return x[0]<=24 && x[2]<=24 && +x[1]<60 && +x[3]<60; });
}
function zeitText(h,mi){ if(h===24 && mi==="00") return "23:59"; return pad(h)+":"+mi; }
/* {von, bis, keinFenster, quelle} */
function teileZeitTag(s,datum){
  s=String(s==null?"":s).trim();
  var leer={von:"08:00", bis:"16:00", keinFenster:false};
  if(!s) return leer;
  var treffer=[], m; TAGSPEC_RE.lastIndex=0;
  while((m=TAGSPEC_RE.exec(s))){ treffer.push({start:m.index+m[0].indexOf(m[1]), ende:m.index+m[0].length, spec:m[1]}); }
  // Ein Tag-Treffer zählt nur, wenn danach eine Uhrzeit folgt
  var segs=[];
  treffer.forEach(function(t,i){
    var bis=(i+1<treffer.length)?treffer[i+1].start:s.length;
    var b=zeitBereiche(s.slice(t.ende,bis));
    if(b.length) segs.push({tage:tageAus(t.spec), von:zeitText(b[0][0],b[0][1]), bis:zeitText(b[b.length-1][2],b[b.length-1][3]), text:s.slice(t.start,bis).trim()});
  });
  var vorn=zeitBereiche(segs.length ? s.slice(0, treffer[0].start) : s);
  if(vorn.length) return {von:zeitText(vorn[0][0],vorn[0][1]), bis:zeitText(vorn[vorn.length-1][2],vorn[vorn.length-1][3]), keinFenster:false};
  if(!segs.length){
    var e=s.match(/(?<![\d.])(\d{1,2}):(\d{2})(?![\d.])/);
    if(e) return {von:zeitText(+e[1],e[2]), bis:zeitText(+e[1],e[2]), keinFenster:false};
    return leer;
  }
  var d=parseDate(datum);
  if(!d || isNaN(d)) return {von:segs[0].von, bis:segs[0].bis, keinFenster:false};
  var wd=d.getDay();
  for(var i=0;i<segs.length;i++){ if(segs[i].tage.indexOf(wd)>-1) return {von:segs[i].von, bis:segs[i].bis, keinFenster:false}; }
  return {von:"08:00", bis:"16:00", keinFenster:true, tag:WOCHENTAG[wd], text:segs.map(function(x){ return x.text; }).join(" / ")};
}

/* ================= Referenzen ================= */
function pruefeReferenz(v,format,kunde){
  v=String(v==null?"":v).trim(); if(!v) return "";
  if(!/\d/.test(v)) return "enthält keine Nummer – prüfen";
  if(/^\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4}$/.test(v) || /^\d{4}-\d{2}-\d{2}$/.test(v)) return "sieht aus wie ein Datum";
  if(v.length<3) return "zu kurz für eine Referenz";
  if(v.length>40) return "ungewöhnlich lang";
  if(format && format.re){ try{ if(!new RegExp(format.re).test(v)) return "ungewöhnliches Format für "+kunde+" (erwartet: "+format.text+")"; }catch(e){} }
  return "";
}

/* ================= Exportgedächtnis (Datenbank, je Mandant und Benutzer) ================= */
var EXP_KEY="wenzelKonverterExporte_v1", EXP_MAX_TAGE=400, EXPORTIERT={};
var EXP_FELDER=["Ladestelle Firma","Ladestelle PLZ/Ort","Entladestelle Firma","Entladestelle PLZ/Ort","Ladedatum","Ladezeit von","Ladezeit bis",
  "Zustelldatum","Zustellzeit von","Zustellzeit bis","Fixtermin","Bruttogewicht","ADR"];
function expLaden(){ try{ var s=scopedStorage.getItem(EXP_KEY); return safeEntries(s?JSON.parse(s):{}, "history"); }catch(e){ return null; } }
function expSpeichern(h){ try{ scopedStorage.setItem(EXP_KEY,JSON.stringify(h)); return true; }catch(e){ return false; } }
function expAufraeumen(h){
  var grenze=Date.now()-EXP_MAX_TAGE*864e5;
  Object.keys(h).forEach(function(k){ if(!h[k] || !h[k].t || h[k].t<grenze) delete h[k]; });
  return h;
}
function datumText(ms){ var d=new Date(ms); return pad(d.getDate())+"."+pad(d.getMonth()+1)+"."+d.getFullYear(); }

/* ================= Runde 4: Stammdaten und Erkennungen ================= */

/* --- Deutsche PLZ-Leitregionen -> mögliche Bundesländer.
   Viele Leitregionen reichen über Landesgrenzen; aufgeführt sind ALLE Länder,
   die in der Region vorkommen. Gilt ein regionaler Feiertag in allen davon -> rot,
   in keinem -> nichts, sonst gelb (Bundesland prüfen). */
var PLZ_BL={"01":"SN BB","02":"SN","03":"BB SN","04":"SN TH BB ST","06":"ST TH SN","07":"TH SN","08":"SN TH","09":"SN",
 "10":"BE","11":"BE","12":"BE","13":"BE","14":"BE BB","15":"BB","16":"BB MV","17":"MV BB","18":"MV","19":"MV BB NI SH",
 "20":"HH","21":"HH NI SH","22":"HH SH","23":"SH MV","24":"SH","25":"SH","26":"NI","27":"NI HB","28":"HB NI","29":"NI ST",
 "30":"NI","31":"NI NW","32":"NW NI","33":"NW NI","34":"HE NI NW","35":"HE NW","36":"HE TH BY","37":"NI HE TH NW","38":"NI ST","39":"ST BB NI",
 "40":"NW","41":"NW","42":"NW","44":"NW","45":"NW","46":"NW","47":"NW","48":"NW NI","49":"NI NW",
 "50":"NW","51":"NW","52":"NW","53":"NW RP","54":"RP","55":"RP","56":"RP","57":"NW RP HE","58":"NW","59":"NW",
 "60":"HE","61":"HE","63":"HE BY","64":"HE","65":"HE RP","66":"SL RP","67":"RP","68":"BW HE RP","69":"BW HE",
 "70":"BW","71":"BW","72":"BW","73":"BW","74":"BW","75":"BW","76":"BW RP","77":"BW","78":"BW","79":"BW",
 "80":"BY","81":"BY","82":"BY","83":"BY","84":"BY","85":"BY","86":"BY","87":"BY BW","88":"BW BY","89":"BW BY",
 "90":"BY","91":"BY","92":"BY","93":"BY","94":"BY","95":"BY","96":"BY TH","97":"BY BW HE","98":"TH","99":"TH"};
var BL_ALLE=["BW","BY","BE","BB","HB","HH","HE","MV","NI","NW","RP","SL","SN","ST","SH","TH"];
/* Genaue Zuordnung PLZ -> Bundesland als Bereiche (aus den Postleitzahl-Daten von geonames.org, CC BY 4.0;
   Stand 07/2026). Liegt eine PLZ in keinem Bereich, gilt die Leitregion (PLZ_BL) oben. */
var PLZ_BL_BEREICHE=(
 "01053-01936:SN;01945-01998:BB;02619-02999:SN;03039-03065:BB;03075:NW;03096-03253:BB;04022-04159:SN;04160:NW;"+
 "04177-04579:SN;04600-04639:TH;04643-04889:SN;04895-04938:BB;06073-06547:ST;06553-06578:TH;06618-06928:ST;"+
 "07318-07907:TH;07919:SN/TH;07922-07950:TH;07952:SN;07955-07980:TH;07985:SN;07987-07989:TH;08037-09669:SN;"+
 "10026-10850:BE;10858:BB;10859-10874:BE;10875:BB/BE/BW;10876-10907:BE;10908-10909:BB;10910:NW;10912-11511:BE;11512:BW;"+
 "11513-12489:BE;12521:BB;12524-12527:BE;12529:BB/BE;12552-12677:BE;12678:HE;12679-12689:BE;12712:BB;13047-13629:BE;"+
 "13660:BB;14045-14199:BE;14322:BB;14328:BE;14329-14456:BB;14457:BE;14458-15224:BB;15227:BE;15228-16949:BB;"+
 "17030-17237:MV;17240:BE;17248-17259:MV;17268-17291:BB;17305-17322:MV;17326:BB;17328-19306:MV;19309-19357:BB;"+
 "19367-19417:MV;20038-20081:HH;20083:BY;20084-21037:HH;21039:SH;21071-21170:HH;21172:NI;21175:HH;21217-21449:NI;"+
 "21462-21521:SH;21522:NI;21524-21529:SH;21614-21789:NI;22032:HH;22033:BY;22034-22111:HH;22113:SH;22115-22119:HH;"+
 "22139-22140:SH;22143:HH;22145:SH;22147-22779:HH;22780:HE;22781:BW;22782-22799:HH;22839-23919:SH;23923-23999:MV;"+
 "24088-25999:SH;26060-26066:BY;26090-27478:NI;27498:SH;27499:HH;27554-27580:HB;27607-27809:NI;28100-28103:HB;28104:NI;"+
 "28105-28181:HB;28182:NI;28183-28779:HB;28788-29399:NI;29410-29416:ST;29439-30684:NI;30686:NW;30689-31749:NI;31774:NW;"+
 "31778-31812:NI;31829:BY;31830-31868:NI;32042-33829:NW;34105-34329:HE;34346-34355:NI;34359-34399:HE;34414-34439:NW;"+
 "34454-35469:HE;35508:BY;35509-36399:HE;36404-36469:TH;37069-37199:NI;37213-37299:HE;37308-37359:TH;37412-37649:NI;"+
 "37669-37688:NW;37691:NI;37696:NW;37697-38479:NI;38486-38489:ST;38516-38729:NI;38817-38899:ST;38999:NI;39014-39649:ST;"+
 "40180-47669:NW;47789:SH;47791-48432:NW;48455-48465:NI;48477:NW;48480:NI;48485:NW;48488:NI;48493-48496:NW;"+
 "48499-48531:NI;48563-48739:NW;49068-49439:NI;49447:NW;49448-49459:NI;49475-49549:NW;49562-49849:NI;50123-50422:NW;"+
 "50423:HH;50424:SL;50425-51597:NW;51598:RP;51641-53288:NW;53289:BY;53330-53359:NW;53423-53579:RP;53602:NW/RP;53604:NW;"+
 "53619:RP;53637-53949:NW;54187-55239:RP;55246-55252:HE;55257-56472:RP;56476:HE;56477-56869:RP;57068-57489:NW;"+
 "57517-57648:RP;58079-59964:NW;59969:HE/NW;60060-60645:HE;60647:BE;60651-60652:NW;60699-63457:HE;63475:BW/HE;"+
 "63477-63699:HE;63715-63939:BY;64271-64859:HE;65164:NW;65166-65388:HE;65391:HE/RP;65396-65556:HE;65558-65582:RP;"+
 "65589-65620:HE;65623-65626:RP;65627:HE;65629:RP;65717-65936:HE;66087-66459:SL;66482-66509:RP;66538-66839:SL;"+
 "66849-67829:RP;68051-68309:BW;68517-68519:HE;68526-68549:BW;68619-68649:HE;68721-69234:BW;69239:HE;69242-69429:BW;"+
 "69434:BW/HE;69436-69469:BW;69483-69488:HE;69493-69502:BW;69509:HE;69514:BW;69517-69518:HE;70131-74068:BW;74071:NW;"+
 "74072-76709:BW;76725-76891:RP;77633-78457:BW;78458:BY;78459-79879:BW;80097-87789:BY;88038-88099:BW;88129-88145:BY;"+
 "88147:BW;88149-88179:BY;88209-89081:BW;89090:BY;89129-89198:BW;89229-89449:BY;89516-89619:BW;90051-95709:BY;96035:BE;"+
 "96039:NW;96044-96061:BY;96063:HE;96076:BE;96077-96489:BY;96515-96528:TH;97024-97859:BY;97877:BW;97892:BY;"+
 "97896-97900:BW;97901-97909:BY;97922-97999:BW;98496-99998:TH"
).split(";").map(function(x){ var m=x.match(/^(\d{5})(?:-(\d{5}))?:(.+)$/); return [+m[1], +(m[2]||m[1]), m[3].split("/")]; });
function bundeslaender(plz){
  var m=String(plz||"").match(/\d{5}/); if(!m) return BL_ALLE.slice();
  var n=+m[0], R=PLZ_BL_BEREICHE, lo=0, hi=R.length-1, i=-1;
  while(lo<=hi){ var mid=(lo+hi)>>1; if(R[mid][0]<=n){ i=mid; lo=mid+1; } else hi=mid-1; }
  if(i>=0 && n<=R[i][1]) return R[i][2].slice();
  var v=PLZ_BL[m[0].slice(0,2)]; return v ? v.split(" ") : BL_ALLE.slice();
}

/* --- Drittländer (nicht EU): Zoll / T1 */
var DRITTLAND=["CH","LI","NO","IS","GB","RS","BA","ME","MK","AL","XK","TR","UA","MD"];
LAENDER.NO=["N","NO","NOR","Norwegen","Norway","Norge"]; LAENDER.IS=["IS","ISL","Island","Iceland"];
LAENDER.TR=["TR","TUR","Türkei","Tuerkei","Turkey","Türkiye"]; LAENDER.ME=["MNE","ME","Montenegro"];
LAENDER.MK=["MK","NMK","Nordmazedonien","North Macedonia","Mazedonien"]; LAENDER.AL=["AL","ALB","Albanien","Albania"];
LAENDER.XK=["XK","RKS","Kosovo"]; LAENDER.UA=["UA","UKR","Ukraine"]; LAENDER.MD=["MD","MDA","Moldau","Moldova","Moldawien"];
PLZ_FORMAT.NO=/^\d{4}$/; PLZ_FORMAT.IS=/^\d{3}$/; PLZ_FORMAT.TR=/^\d{5}$/; PLZ_FORMAT.ME=/^\d{5}$/; PLZ_FORMAT.MK=/^\d{4}$/;
PLZ_FORMAT.GB=/^[A-Z]{1,2}\d[A-Z\d]? \d[A-Z]{2}$/; PLZ_TEXT.GB="Postcode wie SW1A 1AA";
PLZ_FORMAT.AL=/^\d{4}$/; PLZ_FORMAT.XK=/^\d{5}$/; PLZ_FORMAT.UA=/^\d{5}$/;
PLZ_TEXT.NO="4 Ziffern"; PLZ_TEXT.IS="3 Ziffern"; PLZ_TEXT.TR="5 Ziffern"; PLZ_TEXT.ME="5 Ziffern"; PLZ_TEXT.MK="4 Ziffern";
PLZ_TEXT.AL="4 Ziffern"; PLZ_TEXT.XK="5 Ziffern"; PLZ_TEXT.UA="5 Ziffern";

/* --- Bekannte Öffnungszeiten je Stelle (gelten nur, wenn der Auftrag selbst keine Zeit nennt).
   firma: Teil des Firmennamens, plz: Länderkürzel-PLZ. Pflege: an Claude schicken. */
var STELLEN_ZEITEN=[
  {firma:"Laakirchen Pap", plz:"AT-4663", lade:"Mo-Fr 06:00-21:30", quelle:"Laakirchen-Auftrag"},
  {firma:"Zellstoff Pöls", plz:"AT-8761", lade:"Mo-Do 06:00-21:00 | Fr 06:00-17:00", quelle:"Pöls-Auftrag"},
  {firma:"Wenzel Logistics", plz:"AT-8770", lade:"Mo-Fr 08:00-16:00", quelle:"Pöls-Auftrag (Ladestelle St. Michael)"},
  {firma:"activaTec", plz:"DE-51709", entlade:"Mo-Do 07:30-16:30 | Fr 07:30-15:00", quelle:"Laakirchen-Auftrag"},
  {firma:"GSD Verpackungen", plz:"DE-57489", entlade:"Mo-Do 07:00-15:00 | Fr 07:00-11:00", quelle:"Pöls-Auftrag"},
  {firma:"SAMSUN", plz:"NL-1689", entlade:"Mo-Fr 08:00-17:00", quelle:"Pöls-Auftrag"},
  {firma:"Filzhut", plz:"DE-40549", entlade:"Mo-Fr 08:00-16:00", quelle:"Timotrans-Auftrag (Öffnungszeiten)"}
];
function stelleZeit(firma,plzOrt,art){
  var nf=norm(firma), pz=normPlzOrt(plzOrt).text;
  for(var i=0;i<STELLEN_ZEITEN.length;i++){
    var s=STELLEN_ZEITEN[i];
    if(!s[art]) continue;
    if(s.firma && nf.indexOf(norm(s.firma))<0) continue;
    if(s.plz && pz.indexOf(normPlzOrt(s.plz).text)!==0) continue;
    return s;
  }
  return null;
}

/* --- Fixtermin: nur in kurzen Zeilen (nicht in AGB-Absätzen) */
var RE_FIX=/\bfix\s+(?:eintreffend|eintreffen|anliefern|anzuliefern|zustellen|laden|beladen)\b|\bfixe[rn]?\s+(?:Termin|Ladetermin|Liefertermin|Anlieferung|Zustellung|Lieferung|Ladung)\b|\bFesttermin\b|termin\s*:?\s*fix\b|\bFIX\b|\bFix(?:termin|-Termin|zeit)\b|\bfixtermin\b|Terminladung|Terminzustellung|Terminlieferung|\bfixed\s+(?:date|time|appointment|slot)\b|\bstrict(?:ly)?\s+on\s+time\b/i;
function fixArt(t){
  if(/entlad|zustell|liefer|ankunft|anliefer|eintreff|delivery|unload|abladen|empfang/i.test(t)) return "Zustellung";
  if(/lade|ladung|abhol|loading|pick-?up|collect/i.test(t)) return "Ladung";
  return "";
}
function fixterminAus(lines){
  for(var i=0;i<lines.length;i++){
    var cs=lines[i].cells||[];
    for(var j=0;j<cs.length;j++){
      var c=cs[j], t=String(c.t||"");
      if(t.length>110) continue;            // lange Absätze = AGB, nicht der Auftrag
      var m=t.match(RE_FIX); if(!m) continue;
      if(/^FIX$/i.test(m[0]) && !/\bFIX\b/.test(t)) continue;
      // Worauf bezieht sich der Fixtermin? Label vor dem Treffer in der Zelle, davor in der Zeile, sonst darüber in derselben Spalte
      var art=fixArt(t.slice(0,m.index));
      for(var k=j-1;k>=0 && !art;k--) if(/:\s*$|datum|termin/i.test(cs[k].t)) art=fixArt(cs[k].t);
      for(var u=i-1;u>=Math.max(0,i-2) && !art;u--) (lines[u].cells||[]).forEach(function(o){ if(!art && Math.abs(o.x-c.x)<=40 && /:\s*$|datum|termin/i.test(o.t)) art=fixArt(o.t); });
      if(!art) art=fixArt(m[0]) || fixArt(t);
      var text=t.replace(/(?:\*\s*){2,}/g," ").replace(/\s{2,}/g," ").trim();
      text=text.split(/\s*#{2,}\s*/).filter(function(x){ return RE_FIX.test(x); })[0] || text;   // Transporeon: "fix eintreffend###Business Hours …"
      m=text.match(RE_FIX)||m;
      if(text.length>70){   // Ausschnitt um den Treffer, an Wortgrenzen
        var a=Math.max(0,m.index-45), b=Math.min(text.length,m.index+m[0].length+20);
        while(a>0 && text[a-1]!==" ") a--;
        while(b<text.length && text[b]!==" ") b++;
        text=(a>0?"…":"")+text.slice(a,b).trim()+(b<text.length?"…":"");
      }
      return {art:art, text:text};
    }
  }
  return null;
}
/* --- ADR: UN-Nummern im ganzen Auftrag, ausdrückliche Ja/Nein-Angaben */
function adrAus(text){
  text=String(text||"");
  var un=[], m, re=/\bUN[ \-]?(\d{4})\b(?![\-\/.,:]\d)/g;   // nicht "UN-2026-55" (Belegnummern)
  while((m=re.exec(text))){ if(+m[1]<4 || +m[1]>3600) continue; var u="UN "+m[1]; if(un.indexOf(u)<0) un.push(u); }
  var kl=text.match(/\b(?:ADR[- ]?Klasse|Gefahrgut[- ]?klasse|Gefahrgut,?\s+Klasse|ADR[- ]?class|hazard class|DG class)\s*:?\s*\d(?:\.\d)?/i)
        || text.match(/\bKlasse\s+\d(?:\.\d)?\s*\(?ADR\b/i);
  var ja=/(?:Gefahrgut(?:sendung)?|ADR|Dangerous goods)\s*:?\s*(?:Ja|Yes|X)\b/i.test(text) || !!kl;
  // gefundene Stellen (zur Kontrolle gelb): UN-Nummern, sonst die Klassenangabe
  if(!un.length && kl) un.push(kl[0].replace(/\s+/g," "));
  var nein=/(?:Gefahrgut(?:sendung)?|ADR|Dangerous goods)\s*:\s*(?:Nein|No|kein)\b/i.test(text)
        || /\b(?:kein(?:e)? Gefahrgut|Non[- ]?ADR|nicht ADR|kein ADR|no dangerous goods|not dangerous goods)\b/i.test(text);
  return {un:un, ja:ja||un.length>0, nein:nein};
}

/* --- Änderung / Storno im Auftrag (Großschreibung bzw. eindeutige Wendungen, keine AGB-Wörter) */
function aenderungAus(text){
  text=String(text||"");
  var st=text.match(/\bSTORNO\b|\bSTORNIERT\b|\bSTORNIERUNG\b|\bCANCELL?ED\b|\bCANCELLATION\b|\bANNULLIERT\b|(?:Auftrag|Transport|Ladung)\s+(?:wurde\s+|ist\s+)?storniert\b/);
  if(st) return {art:"storno", text:st[0]};
  // (\b greift vor "Ä" nicht – daher eigene Wortgrenzen)
  var ae=text.match(/!\s*ÄNDERUNG\s*!|(?<![A-Za-zÄÖÜäöüß])(?:AUFTRAGS)?ÄNDERUNG(?![A-Za-zÄÖÜäöüß])|\bGEÄNDERT(?![A-Za-zÄÖÜäöüß])|Änderungsauftrag|[Gg]eänderter\s+(?:Transport)?[Aa]uftrag|\bAMENDMENT\b|\bREVISED\b|\bUPDATED ORDER\b/);
  if(ae) return {art:"aenderung", text:ae[0].replace(/\s+/g," ")};
  return null;
}

/* --- Absender/Empfänger: eigene Angabe der Vorlage, sonst = Lade-/Entladestelle */
function parteien(r){
  var t=tplById(r.__tpl)||{};
  if(t.absenderModus==="leer") return {af:"", ao:"", ef:"", eo:""};
  return { af: r.absender || r.ladestelle, ao: r.absenderort || r.ladeort,
           ef: r.empfaenger || r.entladestelle, eo: r.empfaengerort || r.entladeort };
}
function zeitQuelle(r,art){
  var roh = art==="lade" ? r.ladezeit : r.entladezeit;
  if(String(roh||"").trim()) return {text:roh, stamm:null};
  var s = art==="lade" ? stelleZeit(r.ladestelle, teileAdresse(r.ladeort).plz, "lade")
                       : stelleZeit(r.entladestelle, teileAdresse(r.entladeort).plz, "entlade");
  return s ? {text:s[art], stamm:s} : {text:"", stamm:null};
}

function bemerkung(r){
  var teile=(r.__bemerkung||[]).filter(function(x){ return x; });
  if(r.__fix) teile.push("Fixtermin"+(r.__fix.art?" "+r.__fix.art:"")+": „"+r.__fix.text+"“");
  if(r.__aend) teile.push(r.__aend.art==="storno" ? "STORNO laut Auftrag" : "ÄNDERUNG laut Auftrag");
  ["ladeort","entladeort"].forEach(function(k){
    var cc=normPlzOrt(teileAdresse(r[k]).plz).cc;
    if(DRITTLAND.indexOf(cc)>-1) teile.push("Drittland "+kfz(cc)+": Zoll-/T1-Papiere");
  });
  if(r.__adrUN && r.__adrUN.length) teile.push("ADR: "+r.__adrUN.join(", "));
  var t=tplById(r.__tpl)||{};
  if(t.allgemein){
    var g=GEPRUEFT[r.__key];
    teile.push(g ? "Allgemeine Vorlage – geprüft von "+(g.k||"?")+" am "+datumText(g.t) : "Allgemeine Vorlage – UNGEPRÜFT");
  }
  var seen={}; return teile.filter(function(x){ if(seen[x]) return false; seen[x]=1; return true; }).join(" | ");
}

/* ============ Plausibilitätsprüfung ============
   gelb = Pflichtfeld leer oder Hinweis, rot = Wert unplausibel, grün = Wert aus Stammdaten.
   Geprüft wird der Wert, der ins CSV geht (inkl. Handeingaben). */
var PFLICHT={ "Absender Firma":"absender", "Absender Adresse":"absenderort", "Absender PLZ/Ort":"absenderort",
  "Ladestelle Firma":"ladestelle", "Ladestelle Adresse":"ladeort", "Ladestelle PLZ/Ort":"ladeort",
  "Empfänger Firma":"empfaenger", "Empfänger Adresse":"empfaengerort", "Empfänger PLZ/Ort":"empfaengerort",
  "Entladestelle Firma":"entladestelle", "Entladestelle Adresse":"entladeort", "Entladestelle PLZ/Ort":"entladeort",
  "Auftraggeber (Frachtzahler)":"auftraggeber", "Ladedatum":"ladedatum", "Zustelldatum":"entladedatum",
  "Bruttogewicht":"gewicht", "Frachtzahlerreferenz":"abrechnungsreferenz" };
var GRENZE={ gewichtMax:29000, gewichtMin:100, laufzeitTage:21, datumTage:365, samstagAT:"15:00" };
var PRUEF={}, GEPRUEFT={}, FORMULAR={}, EXP_DIFF={};
var FEHLT="Pflichtfeld fehlt";
function spalte(h){ for(var i=0;i<AUSGABE.length;i++) if(AUSGABE[i].h===h) return i; return -1; }
function tplById(id){ for(var i=0;i<TEMPLATES.length;i++) if(TEMPLATES[i].id===id) return TEMPLATES[i]; return null; }
function kurzName(t){ return String((t&&t.name)||"").replace(/\s*\(.*\)\s*$/,""); }
function pruefeZeile(rec,z){
  var t=tplById(rec.__tpl)||{}, erlaubt=t.leerErlaubt||[], gelb={}, rot={}, info={}, fehlend={};
  function r(i,msg){ if(i<0) return; rot[i]=rot[i] ? rot[i]+" · "+msg : msg; }
  function g(i,msg){ if(i<0) return; gelb[i]=gelb[i] ? gelb[i]+" · "+msg : msg; }
  function wert(i){ return i<0 ? "" : String(z[i].wert==null?"":z[i].wert).trim(); }
  // Absender/Empfänger sind Kopien der Lade-/Entladestelle, solange die Vorlage nichts Eigenes liefert:
  // dann wird nur die Stelle markiert, nicht doppelt.
  var kopieA=!rec.absender && t.absenderModus!=="leer", kopieE=!rec.empfaenger && t.absenderModus!=="leer";
  Object.keys(PFLICHT).forEach(function(h){
    var i=spalte(h); if(i<0) return;
    if(wert(i)) return;
    if(erlaubt.indexOf(PFLICHT[h])>-1) return;
    if((kopieA && /^Absender /.test(h)) || (kopieE && /^Empfänger /.test(h))) return;
    if(t.absenderModus==="leer" && /^(Absender|Empfänger) /.test(h)){ if(csvFormat()==="voll") g(i,"bei "+kurzName(t)+" noch festzulegen"); return; }
    g(i,FEHLT); fehlend[PFLICHT[h]]=true;
  });
  // ---- Auftraggeber: shipping.NET braucht die Geschäftspartner-Nummer
  var iAG=spalte("Auftraggeber (Frachtzahler)"), ag=wert(iAG), gpFehlt=false;
  if(ag && !t.test){
    if(!RE_GP.test(ag)){ r(iAG,"GP-Nummer für „"+ag+"“ fehlt – shipping.NET nimmt nur die Geschäftspartner-Nummer. Bitte hier eintragen; die Zuordnung wird in der Datenbank gespeichert."); gpFehlt=true; }
    else if(!z[iAG].ed){ var gq=gpFuer(rec);
      if(gq) info[iAG] = gq.quelle==="vorlage" ? "Geschäftspartner-Nr. von „"+gq.name+"“ (Vorlagenwert)" : gq.quelle==="stamm" ? "Geschäftspartner-Nr. von „"+gq.name+"“ (Stammdaten"+(gq.grund?", "+gq.grund:"")+")" : "Geschäftspartner-Nr. von „"+gq.name+"“ – von diesem Benutzer eingetragen am "+datumText(gq.t); }
  }
  // ---- Land / PLZ (einheitlich "A-8402 Werndorf"), Drittland
  var iLP=spalte("Ladestelle PLZ/Ort"), iEP=spalte("Entladestelle PLZ/Ort"), iAP=spalte("Absender PLZ/Ort"), iMP=spalte("Empfänger PLZ/Ort");
  var land={};
  [[iLP,"ladeort",false,true],[iEP,"entladeort",false,true],[iAP,"absenderort",kopieA,false],[iMP,"empfaengerort",kopieE,false]].forEach(function(p){
    var i=p[0], v=wert(i); if(!v || p[2]) return;
    var quelle = z[i].ed ? v : teileAdresse(rec[p[1]] || (p[1]==="absenderort"?rec.ladeort:p[1]==="empfaengerort"?rec.entladeort:"")).plz;
    var n=normPlzOrt(quelle||v);
    land[i]=n.cc;
    if(n.fehler==="plz"||n.fehler==="widerspruch") r(i,n.hinweis);
    else if(n.fehler) g(i,n.hinweis);
    if(p[3] && DRITTLAND.indexOf(n.cc)>-1) g(i,"Drittland ("+kfz(n.cc)+"): Zoll-/T1-Papiere nötig");   // nur wo die Ware tatsächlich lädt/entlädt
  });
  var ccL=land[iLP]||"", ccE=land[iEP]||"";
  // ---- Datum
  var iL=spalte("Ladedatum"), iZ=spalte("Zustelldatum"), heute=(t.heute && parseDate(t.heute)) || new Date(); heute=new Date(heute.getFullYear(),heute.getMonth(),heute.getDate());
  function datum(i){
    var v=wert(i); if(!v) return null;
    var d=parseDate(v);
    if(!d || isNaN(d)){ r(i,"kein gültiges Datum"); return null; }
    d=new Date(d.getFullYear(),d.getMonth(),d.getDate());
    if(Math.abs(d-heute)/864e5 > GRENZE.datumTage) r(i,"mehr als ein Jahr von heute entfernt");
    return d;
  }
  var ld=datum(iL), zd=datum(iZ);
  if(ld && zd){
    if(zd<ld){ r(iL,"Zustellung liegt vor der Ladung"); r(iZ,"Zustellung liegt vor der Ladung"); }
    else if((zd-ld)/864e5 > GRENZE.laufzeitTage) r(iZ,"Laufzeit über "+GRENZE.laufzeitTage+" Tage");
  }
  if(ld && ld<heute && !EXPORTIERT[rec.__key]) g(iL,"Ladedatum liegt in der Vergangenheit (alte Datei?)");
  // ---- Uhrzeiten
  var iLv=spalte("Ladezeit von"), iLb=spalte("Ladezeit bis"), iZv=spalte("Zustellzeit von"), iZb=spalte("Zustellzeit bis");
  [[iLv,iLb],[iZv,iZb]].forEach(function(p){
    var va=wert(p[0]), vb=wert(p[1]), ok=/^([01]?\d|2[0-3]):[0-5]\d$/;
    if(va && !ok.test(va)) r(p[0],"keine gültige Uhrzeit");
    if(vb && !ok.test(vb)) r(p[1],"keine gültige Uhrzeit");
    if(ok.test(va) && ok.test(vb) && hhmm(va)>hhmm(vb)) r(p[1],"„bis“ liegt vor „von“ (Zeitfenster über Mitternacht?)");
  });
  // ---- Zeitfenster nach Wochentag / aus Stammdaten
  [["lade",iL,iLv,iLb],["entlade",iZ,iZv,iZb]].forEach(function(p){
    if(z[p[2]].ed || z[p[3]].ed) return;
    var q=zeitQuelle(rec,p[0]);
    var tz=teileZeitTag(q.text, wert(p[1]));
    if(tz.keinFenster){ var m="laut "+(q.stamm?"Stammdaten":"Auftrag")+" am "+tz.tag+" kein Zeitfenster ("+tz.text+")"; r(p[2],m); r(p[3],m); }
    else if(q.stamm){ var mi="Zeitfenster aus Stammdaten ("+q.stamm.quelle+"): "+q.stamm[p[0]]; info[p[2]]=mi; info[p[3]]=mi; }
  });
  // ---- Sonntag, Feiertag (je Land, DE je Bundesland), Samstag in AT
  [[ld,ccL,iL,iLb,iLP],[zd,ccE,iZ,iZb,iEP]].forEach(function(p){
    var d=p[0], cc=p[1], i=p[2]; if(!d) return;
    if(d.getDay()===0) r(i,"Sonntag");
    var ft=feiertagAm(cc,d,wert(p[4]));
    if(ft){ if(ft.reg) g(i,"Feiertag in "+cc+": "+ft.name+" ("+ft.reg+") – prüfen, ob die Stelle betroffen ist");
            else r(i,"Feiertag in "+cc+": "+ft.name+(ft.info?" "+ft.info:"")); }
    if(d.getDay()===6 && cc==="AT"){
      var bis=wert(p[3]);
      if(!bis || hhmm(bis)>GRENZE.samstagAT) g(i,"Samstag: in AT Lkw-Fahrverbot ab "+GRENZE.samstagAT+" (Zeitfenster bis "+(bis||"?")+")");
    }
  });
  // ---- Gewicht
  var iG=spalte("Bruttogewicht"), gw=wert(iG);
  if(gw){
    var n=toNumber(gw);
    if(n===null) r(iG,"keine Zahl");
    else if(n>GRENZE.gewichtMax) r(iG,"über "+(GRENZE.gewichtMax/1000)+" t");
    else if(n<GRENZE.gewichtMin) r(iG,"unter "+GRENZE.gewichtMin+" kg – evtl. Tonnen oder Lademeter statt kg?");
  }
  // ---- Referenzen: allgemeine Regeln + Format je Kunde
  var ft2=tplById(rec.__formatTpl||rec.__tpl)||{}, formate=ft2.formate||{};
  [["Absenderreferenz","ladenummer"],["Empfängerreferenz","entladenummer"],["Frachtzahlerreferenz","abrechnungsreferenz"]].forEach(function(p){
    var i=spalte(p[0]), m=pruefeReferenz(wert(i), formate[p[1]], kurzName(ft2));
    if(m) r(i,m);
  });
  // ---- Ladestelle = Entladestelle, ADR, Änderung/Storno, Hinweise aus der Vorlage
  var iLF=spalte("Ladestelle Firma"), iEF=spalte("Entladestelle Firma");
  if(wert(iLF) && wert(iLF)===wert(iEF) && wert(iLP)===wert(iEP)){ r(iEF,"Entladestelle ist gleich Ladestelle"); r(iEP,"Entladestelle ist gleich Ladestelle"); }
  var iADR=spalte("ADR"), adr=wert(iADR);
  if(adr && adr!=="Ja" && adr!=="Nein") r(iADR,"nur Ja oder Nein");
  else if(!z[iADR].ed){
    if(rec.__adrUN && rec.__adrUN.length) g(iADR,"Gefahrgut im Auftrag gefunden: "+rec.__adrUN.join(", "));
    else if(rec.__adrOffen) g(iADR,"ADR im Auftrag nicht angegeben – bitte prüfen");
  }
  var iFX=spalte("Fixtermin"), fx=wert(iFX);
  if(fx && fx!=="Ja" && fx!=="Nein") r(iFX,"nur Ja oder Nein");
  if(rec.__aend){
    var iB=spalte("Bemerkung");
    if(rec.__aend.art==="storno") r(iB,"Auftrag ist STORNIERT (laut Auftrag: „"+rec.__aend.text+"“) – kommt nicht ins CSV; falls schon angelegt, in shipping.NET stornieren");
    else g(iB,"Auftrag ist als ÄNDERUNG gekennzeichnet („"+rec.__aend.text+"“) – bestehenden Auftrag in shipping.NET anpassen");
  }
  (rec.__hinweise||[]).forEach(function(h){ g(spalte(h.feld),h.text); });
  // ---- seit dem letzten Export geändert?
  (EXP_DIFF[rec.__key]||[]).forEach(function(d){ g(spalte(d.h),"seit Export am "+datumText(EXPORTIERT[rec.__key].t)+" geändert: vorher „"+d.alt+"“"); });
  return {gelb:gelb, rot:rot, info:info, fehlend:Object.keys(fehlend), gpFehlt:gpFehlt};
}
function pruefeAlle(){
  PRUEF={}; FORMULAR={};
  var s={gelb:0, fehlt:0, hinweis:0, rot:0, allg:0, allgOffen:0, allgDateien:{}, storno:[], aend:[], geaendert:[], sammel:[], gp:{}, gpZeilen:0};
  RECORDS.forEach(function(rec){
    var p=pruefeZeile(rec,ausgabeZeile(rec)); PRUEF[rec.__key]=p;
    if(p.gpFehlt && !istStorno(rec)){ s.gpZeilen++; var an=String(rec.auftraggeber||""); s.gp[an]=(s.gp[an]||0)+1; }
    Object.keys(p.gelb).forEach(function(i){ if(p.gelb[i]===FEHLT) s.fehlt++; else s.hinweis++; });
    s.gelb+=Object.keys(p.gelb).length; s.rot+=Object.keys(p.rot).length;
    var t=tplById(rec.__tpl)||{};
    if(rec.__aend) (rec.__aend.art==="storno"?s.storno:s.aend).push(rec);
    if(EXP_DIFF[rec.__key] && EXP_DIFF[rec.__key].length) s.geaendert.push(rec);
    if(rec.__sammel && rec.__sammel.nr===1) s.sammel.push(rec);
    if(t.allgemein){
      s.allg++; if(!GEPRUEFT[rec.__key]) s.allgOffen++;
      s.allgDateien[rec.__datei]=true;
    } else if(!t.test && p.fehlend.length>=3){
      var f=FORMULAR[rec.__fid]||(FORMULAR[rec.__fid]={datei:rec.__datei, vorlage:t.name||rec.__tpl, felder:{}, hinweis:t.hinweisLeer||""});
      p.fehlend.forEach(function(x){ f.felder[x]=true; });
    }
  });
  return s;
}
var FELDNAME={ladestelle:"Ladestelle", ladeort:"Ladestellen-Adresse", entladestelle:"Entladestelle", entladeort:"Entladestellen-Adresse",
  absender:"Absender", absenderort:"Absenderadresse", empfaenger:"Empfänger", empfaengerort:"Empfängeradresse",
  auftraggeber:"Auftraggeber", ladedatum:"Ladedatum", entladedatum:"Zustelldatum", gewicht:"Gewicht", abrechnungsreferenz:"Frachtzahlerreferenz"};
function refText(r){ return (r.abrechnungsreferenz||r.ladenummer||r.__extra||"").replace(/ \/\d{4}$/,""); }
function zeigePruefung(s){
  var h="";
  if(s.storno.length){
    h+='<div class="warn"><b>STORNO im Auftrag: '+s.storno.length+(s.storno.length===1?' Auftrag':' Aufträge')+'</b><br>'
      +s.storno.map(function(r){ return "„"+esc(r.__datei)+"“ ("+esc(refText(r))+")"; }).join(", ")
      +'<br>Diese Aufträge kommen <b>nicht</b> ins CSV. Wurden sie schon angelegt, bitte in shipping.NET stornieren. Sie sind in der Vorschau rot markiert.</div>';
  }
  if(s.aend.length){
    h+='<div class="warn aendwarn"><b>Als ÄNDERUNG gekennzeichnet: '+s.aend.length+(s.aend.length===1?' Auftrag':' Aufträge')+'</b><br>'
      +s.aend.map(function(r){ return "„"+esc(r.__datei)+"“ ("+esc(refText(r))+")"+(EXPORTIERT[r.__key]?" – schon am "+datumText(EXPORTIERT[r.__key].t)+" exportiert":""); }).join(", ")
      +'<br>Den bestehenden Auftrag in shipping.NET anpassen statt neu anlegen.</div>';
  }
  if(s.geaendert.length){
    h+='<div class="warn aendwarn"><b>Seit dem Export geändert: '+s.geaendert.length+(s.geaendert.length===1?' Auftrag':' Aufträge')+'</b><br>'
      +s.geaendert.slice(0,12).map(function(r){ return esc(refText(r))+": "+EXP_DIFF[r.__key].map(function(d){ return esc(d.h)+" „"+esc(d.alt)+"“ → „"+esc(d.neu)+"“"; }).join(", "); }).join("<br>")
      +(s.geaendert.length>12?"<br>… und "+(s.geaendert.length-12)+" weitere":"")
      +'<br>Diese Aufträge sind schon in shipping.NET – Änderung dort nachtragen. Geänderte Felder sind gelb markiert.</div>';
  }
  if(s.gpZeilen){
    h+='<div class="warn"><b>Geschäftspartner-Nummer fehlt: '+s.gpZeilen+(s.gpZeilen===1?' Zeile':' Zeilen')+'</b><br>'
      +Object.keys(s.gp).map(function(n){ return "„"+esc(n)+"“ ("+s.gp[n]+")"; }).join(", ")
      +'<br>shipping.NET nimmt beim Frachtzahler nur die GP-Nummer – sonst läuft die Datei nicht durch. Nummer in der Spalte „Auftraggeber“ eintragen: '
      +'die Zuordnung wird für Ihren Benutzer in der Datenbank gespeichert und steht auch auf anderen Geräten zur Verfügung.</div>';
  }
  if(s.allg){
    var namen=Object.keys(s.allgDateien).map(function(x){ return "„"+esc(x)+"“"; }).join(", ");
    h+= s.allgOffen
      ? '<div class="warn allgwarn"><b>Allgemeine Vorlage angewendet – Aufträge müssen geprüft werden</b><br>'
        +namen+(Object.keys(s.allgDateien).length>1?' stammen':' stammt')+' von keinem bekannten Kunden. Die Werte wurden nach typischen Begriffen gesucht und können falsch oder unvollständig sein. '
        +'Der zuständige Disponent muss jede blau markierte Zeile mit dem Original vergleichen (Klick auf die Zeilennummer zeigt das PDF) und dann auf <b>prüfen</b> klicken.'
        +'<br><b>Offen: '+s.allgOffen+' von '+s.allg+'</b></div>'
      : '<div class="okbox">Allgemeine Vorlage: alle '+s.allg+' Aufträge von Hand geprüft.</div>';
  }
  Object.keys(FORMULAR).forEach(function(k){
    var f=FORMULAR[k], felder=Object.keys(f.felder).map(function(x){ return FELDNAME[x]||x; });
    h+='<div class="warn"><b>„'+esc(f.datei)+'“ – '+felder.length+' Pflichtfelder nicht gefunden</b> ('+esc(felder.join(", "))+')<br>'
      +(f.hinweis ? esc(f.hinweis)
         : 'Vorlage „'+esc(f.vorlage)+'“ findet sonst alle diese Felder. Vermutlich hat der Kunde sein Formular geändert oder die Vorlage passt nicht – bitte das PDF an Claude schicken.')
      +'</div>';
  });
  s.sammel.forEach(function(r){
    h+='<div class="okbox">„'+esc(r.__datei)+'“ enthält '+r.__sammel.von+' Aufträge – jeder wurde als eigene Zeile übernommen.</div>';
  });
  var nExp=0, letzt=0;
  Object.keys(EXPORTIERT).forEach(function(k){ nExp++; if(EXPORTIERT[k].t>letzt) letzt=EXPORTIERT[k].t; });
  if(nExp){
    h+='<div class="warn expwarn"><b>'+nExp+(nExp===1?' Auftrag wurde':' Aufträge wurden')+' für diesen Benutzer schon exportiert</b> (zuletzt am '+datumText(letzt)+'). '
      +'Sie sind in der Vorschau grau mit ↻ markiert'+($("nurneu")&&$("nurneu").checked?' und werden beim Export weggelassen.':'.')
      +' Zeiger auf das ↻ zeigt Datum und Datei.</div>';
  }
  $("pruefwarn").innerHTML=h;
  var leiste="";
  if(RECORDS.length){
    var teile=[];
    if(s.storno.length) teile.push('<span class="pl rot">'+s.storno.length+' STORNO</span>');
    if(s.aend.length) teile.push('<span class="pl orange">'+s.aend.length+' ÄNDERUNG</span>');
    if(s.gpZeilen) teile.push('<span class="pl rot">'+s.gpZeilen+' ohne GP-Nummer</span>');
    if(s.fehlt) teile.push('<span class="pl gelb">'+s.fehlt+' Pflichtfeld'+(s.fehlt===1?"":"er")+' leer</span>');
    if(s.hinweis) teile.push('<span class="pl gelb">'+s.hinweis+' Hinweis'+(s.hinweis===1?"":"e")+'</span>');
    if(s.rot) teile.push('<span class="pl rot">'+s.rot+' Wert'+(s.rot===1?"":"e")+' unplausibel</span>');
    if(s.allgOffen) teile.push('<span class="pl blau">'+s.allgOffen+' ungeprüft (allgemeine Vorlage)</span>');
    if(nExp) teile.push('<span class="pl grau">'+nExp+' schon exportiert</span>');
    leiste = teile.length
      ? '<b>Prüfung:</b> '+teile.join("")+'<span class="plhint">Zeiger auf ein markiertes Feld zeigt den Grund. Klick auf die Zeilennummer zeigt das Original.</span>'
      : '<span class="pl ok">✓ Alle Pflichtfelder gefüllt, keine unplausiblen Werte</span>';
  }
  $("pruefleiste").innerHTML=leiste;
}

var LETZTE_PRUEFUNG={};
function renderAll(){
  RECORDS=[];
  FILES.forEach(function(f,i){
    var r=recordsForFile(f);
    var c=$("fc_"+i);
    var ergaenzt=false;
    TEMPLATES.forEach(function(t){ if(t.id===f.tplId && t.quelle==="ergaenzung") ergaenzt=true; });
    if(c) c.textContent=(!f.auto&&!f.manual) ? "—"
                       : (ergaenzt ? "ergänzt PDF-Aufträge" : r.length+" Zeile"+(r.length===1?"":"n"));
    RECORDS=RECORDS.concat(r);
  });
  reviewsFromDatabase();
  EXPORTIERT={};
  var hist=expLaden();
  if(hist) RECORDS.forEach(function(rec){ var k=auftragsSchluessel(rec), ka=auftragsSchluesselAlt(rec);
    if(k && hist[k]) EXPORTIERT[rec.__key]=hist[k]; else if(ka && hist[ka]) EXPORTIERT[rec.__key]=hist[ka]; });
  EXP_DIFF={};
  RECORDS.forEach(function(rec){
    var e=EXPORTIERT[rec.__key]; if(!e || !e.v) return;
    var z=ausgabeZeile(rec), d=[];
    EXP_FELDER.forEach(function(h){ var i=spalte(h); if(i<0 || e.v[h]===undefined) return; var alt=String(e.v[h]); if(/PLZ\/Ort$/.test(h) && alt) alt=normPlzOrt(alt).text; if(String(z[i].wert)!==alt) d.push({h:h, alt:e.v[h], neu:z[i].wert}); });
    if(d.length) EXP_DIFF[rec.__key]=d;
  });
  zeigeDoppelte(findeDoppelte());
  LETZTE_PRUEFUNG=pruefeAlle();
  zeigePruefung(LETZTE_PRUEFUNG);
  FILES.forEach(function(f,i){
    var c=$("fc_"+i); if(!c) return;
    var fid=(f.__id!=null) ? "f"+f.__id : f.name, d=!!DUP_FILE[fid];
    c.parentNode.classList.toggle("dupfile",d);
    if(d) c.insertAdjacentHTML("beforeend",'<br><span class="dupt">doppelt</span>');
    if(FORMULAR[fid]) c.insertAdjacentHTML("beforeend",'<br><span class="dupt">prüfen</span>');
  });

  RECORDS.sort(function(a,b){
    if(a.__sort===null && b.__sort===null) return 0;
    if(a.__sort===null) return 1;
    if(b.__sort===null) return -1;
    return a.__sort-b.__sort;
  });

  var lim=Math.min(RECORDS.length,300);
  var imCsv={}; csvSpalten().forEach(function(sp){ imCsv[sp[1]]=sp[0]; });
  var html="<thead><tr><th>#</th>"+AUSGABE.map(function(c){
    var ziel=imCsv[c.h];
    return ziel===undefined ? "<th class='nichtcsv' title='Nur Vorschau – kommt nicht ins CSV (Format „shipping.NET-Import“)'>"+esc(c.h)+"</th>"
                            : "<th title='"+esc(ziel===c.h ? "kommt ins CSV" : "kommt ins CSV als „"+ziel+"“")+"'>"+esc(c.h)+"</th>"; }).join("")+"</tr></thead><tbody>";
  for(var i=0;i<lim;i++){
    (function(rec,ri){
      var z=ausgabeZeile(rec);
      var dp=!!DUP_REC[rec.__key], pr=PRUEF[rec.__key]||{gelb:{},rot:{}};
      var al=!!(tplById(rec.__tpl)||{}).allgemein, gp=!!GEPRUEFT[rec.__key];
      var ex=EXPORTIERT[rec.__key];
      var ae=rec.__aend;
      var trc=[dp?"dup":"", al?"allg":"", (al&&gp)?"geprueft":"", ex?"exp":"", ae?(ae.art==="storno"?"storno":"aend"):""].join(" ").trim();
      var aem= ae ? "<span class='aem "+ae.art+"' title='"+(ae.art==="storno"?"STORNO laut Auftrag":"ÄNDERUNG laut Auftrag")+"'>"+(ae.art==="storno"?"STORNO":"\u00C4")+"</span>" : "";
      var expm= ex ? "<span class='expm' title='Schon exportiert am "+datumText(ex.t)+" (Datei: "+esc(ex.d||"")+")'>\u21BB</span>" : "";
      var knopf= al ? "<button class='pruefbtn"+(gp?" ok":"")+"' data-pr='"+esc(rec.__key)+"' title='"
                      +(gp?"Geprüft von "+esc(GEPRUEFT[rec.__key].k||"?")+" am "+datumText(GEPRUEFT[rec.__key].t)+" \u2013 klicken zum Zurücksetzen":"Nach dem Vergleich mit dem Original anklicken")+"'>"
                      +(gp?"\u2713 "+esc(GEPRUEFT[rec.__key].k||"geprüft"):"prüfen")+"</button>" : "";
      if(QUELLE.rec && QUELLE.rec.__key===rec.__key) trc=(trc+" aktiv").trim();
      html+="<tr"+(trc?" class='"+trc+"'":"")+(dp?" title='Dieser Auftrag ist in mehreren Dateien enthalten'":"")+"><td class='no' tabindex='0' role='button' aria-label='Original anzeigen' data-src='"+esc(rec.__key)+"' title='Klick: Original anzeigen'>"+knopf+aem+expm+(dp?"\u26A0 ":"")+(ri+1)+"</td>"+z.map(function(c,ci){
        var cls=(c.num?"num":"")+(c.ed?" edited":"")+(pr.rot[ci]?" unplaus":(pr.gelb[ci]?" fehlt":(pr.info&&pr.info[ci]?" stamm":"")));
        var tip=pr.rot[ci]||pr.gelb[ci]||(pr.info&&pr.info[ci])||"";
        return "<td class='"+cls+"'"+((pr.rot[ci]||pr.gelb[ci]===FEHLT)?" aria-invalid='true' data-error='"+esc(tip)+"' aria-label='"+esc(AUSGABE[ci].h+": "+tip)+"'":"")+(tip?" title='"+esc(tip)+"'":"")+" contenteditable='plaintext-only' spellcheck='false' data-ok='"
          +esc(rec.__key)+"' data-of='a"+ci+"'>"+esc(c.wert)+"</td>"; }).join("")+"</tr>";
    })(RECORDS[i],i);
  }
  if(!lim) html+="<tr><td class='no'>\u2014</td><td colspan='"+AUSGABE.length+"'>Noch keine Datens\u00e4tze \u2013 oben einen Auftrag laden.</td></tr>";
  $("preview").innerHTML=html+"</tbody>";
  Array.prototype.forEach.call($("preview").querySelectorAll("[data-pr]"),function(b){
    b.onclick=function(e){ e.stopPropagation(); var k=b.getAttribute("data-pr");
      const record=RECORDS.find(r=>r.__key===k);if(!record)return;
      const reviews=JSON.parse(databaseValues.reviews||'{}'), id=reviewKey(record);
      if(reviews[id]) delete reviews[id];
      else reviews[id]={k:kuerzel(),t:Date.now()};
      scopedStorage.setItem('reviews',JSON.stringify(reviews));
      UNGESICHERT=true; renderAll(); };
  });
  Array.prototype.forEach.call($("preview").querySelectorAll("[data-of]"),function(td){
    td.addEventListener("paste",function(e){
      e.preventDefault(); document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));
    });
    const initialText=td.textContent.replace(/\s+/g," ").trim();
    td.addEventListener("blur",function(){
      var ok=td.getAttribute("data-ok")+"|"+td.getAttribute("data-of"), neu=td.textContent.replace(/\s+/g," ").trim();
      if(neu===initialText)return;
      if(OVERRIDES[ok]!==neu){ OVERRIDES[ok]=neu; UNGESICHERT=true; }
      // GP-Nummer für einen Auftraggeber eingetragen: für alle Zeilen dieses Auftraggebers merken
      if(td.getAttribute("data-of")==="a"+spalte("Auftraggeber (Frachtzahler)") && RE_GP.test(neu)){
        var rk=td.getAttribute("data-ok"), rr=null; RECORDS.forEach(function(x){ if(x.__key===rk) rr=x; });
        if(rr && rr.auftraggeber && !RE_GP.test(String(rr.auftraggeber).trim()) && gpMerken(rr.auftraggeber,neu)) delete OVERRIDES[ok];
      }
      renderAll();
    });
    td.addEventListener("keydown",function(e){ if(e.key==="Enter"){ e.preventDefault(); td.blur(); } });
  });

  var edits=0; for(var q in OVERRIDES) edits++;
  $("editnote").textContent = edits ? edits+" Feld(er) von Hand geändert" : "";
  $("resetedits").disabled = edits===0;

  $("rowcount").textContent=RECORDS.length;
  $("prevnote").textContent = RECORDS.length>lim ? ("erste "+lim+" von "+RECORDS.length) : "";
  $("download").disabled = RECORDS.length===0 || pendingImports>0 || !databaseReady || exporting;
  zeigeExpInfo();
  $("fnamehint").textContent = outName();
}
["delim","datefmt","decsep","bom","srccol"].forEach(function(id){ $(id).onchange=renderAll; });
$("nurneu").onchange=renderAll;
function zeigeExpInfo(){
  var el=$("expinfo"); if(!el) return;
  var hist=expLaden();
  if(hist===null){ el.innerHTML="Exportgedächtnis in der Datenbank nicht verfügbar"; return; }
  var n=Object.keys(hist).length, nurneu=$("nurneu").checked, alt=0, sto=0, raus=0;
  RECORDS.forEach(function(r){ if(istStorno(r)) sto++; else if(nurneu && EXPORTIERT[r.__key]) alt++; else raus++; });
  var weg=[]; if(alt) weg.push(alt+' schon exportiert'); if(sto) weg.push(sto+' STORNO');
  el.innerHTML=(RECORDS.length ? 'Ins CSV: <b style="display:inline;font-size:inherit">'+raus+'</b> von '+RECORDS.length+' Zeilen'
       +(weg.length?' ('+weg.join(', ')+')':'')+'<br>' : '')
    +'Exportgedächtnis: '+n+' Aufträge · <a href="#" id="expsave" title="Exportgedächtnis als Sicherungsdatei herunterladen">exportieren</a> · <a href="#" id="expload" title="Vorhandene Verlaufsdatei in die Datenbank übernehmen (wird zusammengeführt)">importieren</a>'
    +(n?' · <a href="#" id="expclear">löschen</a>':'')
    +'<br>Benutzerinitialen: <span class="kz">'+esc(kuerzelAktuell()||"–")+'</span>';
  $("expsave").onclick=function(e){ e.preventDefault(); verlaufExportieren(); };
  $("expload").onclick=function(e){ e.preventDefault(); $("verlaufdatei").click(); };
  var a=$("expclear");
  if(a) a.onclick=function(e){ e.preventDefault();
    if(!window.confirm("Das Exportgedächtnis Ihres Benutzers in der Datenbank zurücksetzen? Die gespeicherten Protokolle bleiben erhalten; alle Aufträge gelten wieder als nicht exportiert.")) return;
    try{ scopedStorage.removeItem(EXP_KEY); }catch(x){}
    renderAll(); };
}
$("resetedits").onclick=function(){ OVERRIDES={}; UNGESICHERT=true; renderAll(); };

function outName(){
  var d=new Date();
  return "frachtdaten-"+d.getFullYear()+pad(d.getMonth()+1)+pad(d.getDate())+".csv";
}
function csvCell(v,d){
  var s=v==null?"":String(v);
  return (s.indexOf(d)>-1||s.indexOf('"')>-1||s.indexOf("\n")>-1||s.indexOf("\r")>-1) ? '"'+s.replace(/"/g,'""')+'"' : s;
}
function saveBlob(blob,name){
  var url=URL.createObjectURL(blob), a=document.createElement("a");
  a.href=url; a.download=name; document.body.appendChild(a); a.click(); a.remove();
  setTimeout(function(){ URL.revokeObjectURL(url); },2000);
}
$("download").onclick=async function(){
  if(pendingImports>0 || exporting || !databaseReady) return;
  if(pendingRequest?.export){
    const csv=pendingRequest.export.csv;exporting=true;$("download").disabled=true;
    try{await saveDatabase();saveBlob(new Blob([csv],{type:'text/csv;charset=utf-8'}),outName());}
    catch(e){persistenceStatus(e.message,true);}finally{exporting=false;renderAll();}return;
  }
  var nurneu=$("nurneu")&&$("nurneu").checked;
  var zeilen=RECORDS.filter(function(r){ return !(nurneu && EXPORTIERT[r.__key]) && !istStorno(r); });
  if(!zeilen.length){ window.alert(RECORDS.every(istStorno) ? "Alle geladenen Aufträge sind laut Auftrag STORNIERT – es gibt nichts zu exportieren."
    : "Alle Aufträge wurden für diesen Benutzer schon exportiert (oder sind storniert).\nZum erneuten Export das Häkchen „schon exportierte weglassen“ entfernen."); return; }
  var nd=0, nr=0, na=0, punkte=[];
  zeilen.forEach(function(r){
    if(DUP_REC[r.__key]) nd++;
    var p=PRUEF[r.__key]; if(p) nr+=Object.keys(p.rot).length;
    var t=tplById(r.__tpl)||{}; if(t.allgemein && !GEPRUEFT[r.__key]) na++;
  });
  if(na) punkte.push("\u2022 "+na+" Auftrag/Aufträge aus der allgemeinen Vorlage sind noch nicht geprüft.");
  if(nd) punkte.push("\u2022 "+nd+" Zeilen gehören zu Aufträgen, die in mehreren Dateien enthalten sind (stünden mehrfach im CSV).");
  var ngp=zeilen.filter(function(r){ var p=PRUEF[r.__key]; return p && p.gpFehlt; }).length;
  if(ngp) punkte.push("\u2022 "+ngp+" Zeilen ohne Geschäftspartner-Nummer beim Auftraggeber – shipping.NET nimmt die Datei so nicht an.");
  if(nr) punkte.push("\u2022 "+nr+" Werte sind unplausibel (rot markiert).");
  const invalid=$("preview").querySelector("[aria-invalid=true]");
  if(invalid) { invalid.scrollIntoView({block:"center",inline:"center"}); invalid.focus(); }
  if(punkte.length && !window.confirm("Achtung:\n\n"+punkte.join("\n")+"\n\nTrotzdem herunterladen?")) return;
  var d=$("delim").value==="TAB"?"\t":$("delim").value;
  var sp=csvSpalten(), idx=sp.map(function(x){ return spalte(x[1]); });
  var lines=[sp.map(function(x){ return csvCell(x[0],d); }).join(d)];
  zeilen.forEach(function(r){
    var z=ausgabeZeile(r);
    lines.push(idx.map(function(i){ return csvCell(i<0?"":z[i].wert,d); }).join(d));
  });
  var body=($("bom").value==="1"?"\uFEFF":"")+lines.join("\r\n")+"\r\n";
  exporting=true;$("download").disabled=true;
  const exportedSet=new Set(zeilen);
  const protocolRows=RECORDS.map(function(r){
    var z=ausgabeZeile(r),p=PRUEF[r.__key]||{rot:{},gelb:{}},t=tplById(r.__tpl)||{};
    const describe=o=>Object.keys(o).map(i=>AUSGABE[i].h+': '+o[i]).join(' / ');
    const status=exportedSet.has(r)?'exportiert':istStorno(r)?'weggelassen (STORNO laut Auftrag)':EXPORTIERT[r.__key]?'weggelassen (schon am '+datumText(EXPORTIERT[r.__key].t)+' exportiert)':'weggelassen';
    return {reviewKey:reviewKey(r),fields:[status,r.__datei,kurzName(t),r.abrechnungsreferenz,r.ladedatum,r.ladestelle,r.entladestelle,describe(p.rot),describe(p.gelb),z[spalte('Bemerkung')].wert].map(v=>String(v??''))};
  });
  try {
  // Exportprotokoll und Exportgedächtnis werden in derselben Transaktion gespeichert.
  var hist=expLaden();
  if(hist){
    hist=expAufraeumen(hist); var jetzt=Date.now();
    zeilen.forEach(function(r){
      var k=auftragsSchluessel(r); if(!k) return;
      var z=ausgabeZeile(r), v={};
      EXP_FELDER.forEach(function(h){ var i=spalte(h); if(i>-1) v[h]=z[i].wert; });
      hist[k]={t:jetzt, d:r.__datei, v:v};
    });
    await saveDatabase({rows:protocolRows,csv:body,format:$("csvformat").value},{[EXP_KEY]:JSON.stringify(hist)});
    UNGESICHERT=false;
    saveBlob(new Blob([body],{type:'text/csv;charset=utf-8'}),outName());
  }
  } catch(e) { persistenceStatus(e.message,true); }
  finally {exporting=false;renderAll();}
};

/* ================= Runde 4: Bedienung ================= */
var UNGESICHERT=false;
window.addEventListener("beforeunload",function(e){
  if((UNGESICHERT && RECORDS.length) || saveTimer || pendingRequest || exporting){ e.preventDefault(); e.returnValue=""; return ""; }
});

/* --- Kürzel des Disponenten (für "geprüft" und das Protokoll) */
function kuerzel(){ return databaseInitials; }

/* --- E-Mails: Anhänge aus Outlook-.msg und .eml übernehmen */
var ANHANG_EXT=/\.(pdf|xlsx|xls|xlsm|csv|tsv)$/i;
function dateiAus(name,bytes,mail){ return {name:name, size:bytes.byteLength, mail:mail||"", arrayBuffer:function(){ return Promise.resolve(bytes.buffer.slice(bytes.byteOffset,bytes.byteOffset+bytes.byteLength)); }}; }
function msgAnhaenge(buf){
  var cfb=XLSX.CFB.read(new Uint8Array(buf),{type:"array"}), dirs={};
  cfb.FullPaths.forEach(function(p,i){
    var m=p.match(/^(.*__attach_version1\.0_#[0-9A-F]{8})\/__substg1\.0_([0-9A-F]{8})$/i);
    if(!m) return;   // auch Anhänge von angehängten E-Mails (weitergeleitet als Anlage)
    var d=dirs[m[1]]||(dirs[m[1]]={}); d[m[2].toUpperCase()]=cfb.FileIndex[i].content;
  });
  function utf16(c){ if(!c) return ""; var s=""; for(var i=0;i+1<c.length;i+=2) s+=String.fromCharCode(c[i]|(c[i+1]<<8)); return s.replace(/\u0000+$/,""); }
  function ansi(c){ if(!c) return ""; return new TextDecoder("windows-1252").decode(new Uint8Array(c)).replace(/\u0000+$/,""); }
  var betreff=""; cfb.FullPaths.forEach(function(p,i){
    if(/^[^\/]*\/__substg1\.0_0037001F$/i.test(p)) betreff=utf16(cfb.FileIndex[i].content);
    else if(!betreff && /^[^\/]*\/__substg1\.0_0037001E$/i.test(p)) betreff=ansi(cfb.FileIndex[i].content); });
  var out=[];
  Object.keys(dirs).sort().forEach(function(k){
    var d=dirs[k], daten=d["37010102"];
    var name=utf16(d["3707001F"])||ansi(d["3707001E"])||utf16(d["3704001F"])||ansi(d["3704001E"])||("Anhang_"+k);
    if(daten && daten.length) out.push({name:name, bytes:new Uint8Array(daten)});
  });
  return {betreff:betreff, anhaenge:out};
}
function mimeWort(s){
  return String(s||"").replace(/=\?([^?]+)\?([BQ])\?([^?]*)\?=/gi,function(_,cs,enc,txt){
    try{
      var bytes;
      if(enc.toUpperCase()==="B"){ var b=atob(txt); bytes=new Uint8Array(b.length); for(var i=0;i<b.length;i++) bytes[i]=b.charCodeAt(i); }
      else { var q=txt.replace(/_/g," ").replace(/=([0-9A-F]{2})/gi,function(_,h){ return String.fromCharCode(parseInt(h,16)); }); bytes=new Uint8Array(q.length); for(var j=0;j<q.length;j++) bytes[j]=q.charCodeAt(j); }
      return new TextDecoder(/utf-?8/i.test(cs)?"utf-8":"windows-1252").decode(bytes);
    }catch(e){ return txt; }
  });
}
function emlAnhaenge(buf){
  var text=new TextDecoder("latin1").decode(new Uint8Array(buf)), out=[], betreff="";
  var bm=text.match(/^Subject:\s*(.*(?:\r?\n[ \t].*)*)/mi); if(bm) betreff=mimeWort(bm[1].replace(/\r?\n[ \t]/g," "));
  function teil(roh, depth=0){
    if(depth>20) throw new Error("E-Mail ist zu tief verschachtelt.");
    var t=roh.search(/\r?\n\r?\n/); if(t<0) return;
    var kopf=roh.slice(0,t).replace(/\r?\n[ \t]+/g," "), body=roh.slice(t).replace(/^\r?\n\r?\n/,"");
    var ct=(kopf.match(/^Content-Type:\s*([^;\r\n]+)(.*)$/mi)||[]), bnd=(kopf.match(/boundary="?([^";\r\n]+)"?/i)||[])[1];
    if(bnd && /multipart/i.test(ct[1]||"")){
      body.split("--"+bnd).slice(1).forEach(function(p){ if(!/^--/.test(p)) teil(p.replace(/^\r?\n/,""), depth+1); });
      return;
    }
    if(/message\/rfc822/i.test(ct[1]||"")){   // weitergeleitete E-Mail als Anlage
      if(/base64/i.test(kopf)) body=atob(body.replace(/[^A-Za-z0-9+\/=]/g,""));
      teil(body, depth+1); return;
    }
    var fn=(kopf.match(/filename\*?="?([^";\r\n]+)"?/i)||kopf.match(/name="?([^";\r\n]+)"?/i)||[])[1];
    if(!fn) return;
    fn=mimeWort(fn).replace(/^UTF-8''/i,""); try{ fn=decodeURIComponent(fn); }catch(e){}
    if(!/base64/i.test(kopf)) return;
    var b=atob(body.replace(/[^A-Za-z0-9+\/=]/g,"")), bytes=new Uint8Array(b.length);
    for(var i=0;i<b.length;i++) bytes[i]=b.charCodeAt(i);
    out.push({name:fn, bytes:bytes});
  }
  teil(text);
  return {betreff:betreff, anhaenge:out};
}
function mailEinlesen(file,buf,ext){
  var m;
  try{ m = ext==="msg" ? msgAnhaenge(buf) : emlAnhaenge(buf); }
  catch(e){ throw new Error("E-Mail konnte nicht gelesen werden ("+e.message+")"); }
  var passend=m.anhaenge.filter(function(a){ return ANHANG_EXT.test(a.name) || /\.(msg|eml)$/i.test(a.name); });
  if(!passend.length){
    MELDUNGEN.push("In der E-Mail „"+esc(m.betreff||file.name)+"“ ist kein PDF- oder Excel-Anhang – nichts übernommen"
      +(m.anhaenge.length ? " (Anhänge: "+m.anhaenge.map(function(a){ return "„"+esc(a.name)+"“"; }).join(", ")+")." : "."));
    return Promise.resolve();
  }
  MELDUNGEN.push("Aus der E-Mail „"+esc(m.betreff||file.name)+"“ übernommen: "+passend.map(function(a){ return "„"+esc(a.name)+"“"; }).join(", ")+".");
  var chain=Promise.resolve();
  passend.forEach(function(a){ chain=chain.then(function(){ return addOne(dateiAus(a.name,a.bytes,m.betreff||file.name)); }); });
  return chain;
}

/* --- Original anzeigen (PDF mit markierten Werten, Excel als Tabelle) */
function quelleSuchbegriffe(r){
  var t=[];
  [r.abrechnungsreferenz,r.ladenummer,r.entladenummer].forEach(function(v){ v=String(v||"").trim(); if(v.length>=4) t.push(v); });
  [r.ladedatum,r.entladedatum].forEach(function(v){
    var d=parseDate(v); if(!d||isNaN(d)) return;
    t.push(pad(d.getDate())+"."+pad(d.getMonth()+1)+"."+d.getFullYear(), d.getFullYear()+"-"+pad(d.getMonth()+1)+"-"+pad(d.getDate()),
           pad(d.getDate())+"/"+pad(d.getMonth()+1)+"/"+d.getFullYear());
  });
  [r.ladeort,r.entladeort].forEach(function(o){ var m=String(o||"").match(/\d{4,5}/); if(m) t.push(m[0]); });
  [r.ladestelle,r.entladestelle].forEach(function(v){ v=String(v||"").trim().split(/[,]/)[0]; if(v.length>=5) t.push(v.slice(0,24)); });
  if(r.__extra) t.push(String(r.__extra).replace(/ \/\d{4}$/,""));
  return t.map(norm).filter(function(x){ return x.length>=4; });
}
var QUELLE={rec:null, datei:null, seite:0};
function zeigeQuelle(key){
  var rec=null; RECORDS.forEach(function(r){ if(r.__key===key) rec=r; });
  if(!rec) return;
  var f=null; FILES.forEach(function(x){ if(((x.__id!=null)?"f"+x.__id:x.name)===rec.__fid) f=x; });
  if(!f) return;
  QUELLE={rec:rec, datei:f, seite:rec.__seite||0};
  show($("quelle")); root.classList.add("mitquelle");
  $("qtitel").textContent=f.name; $("qsub").textContent=f.mail ? "aus E-Mail „"+f.mail+"“" : "";
  zeichneQuelle();
}
function zeichneQuelle(){
  sourceRevision++;
  var f=QUELLE.datei, rec=QUELLE.rec, box=$("qinhalt"), such=quelleSuchbegriffe(rec);
  if(f.kind!=="pdf" || !f.bytes || !pdfjsLib){ zeichneBlatt(f,rec,such,box); return; }
  const revision=++sourceRevision;
  if(!f.__pdfTask) f.__pdfTask=pdfjsLib.getDocument(pdfOptions(f.bytes.slice(0)));
  var lade=f.__pdfTask.promise;
  lade.then(function(doc){
    if(revision!==sourceRevision || QUELLE.datei!==f) return;
    var n=Math.max(0,Math.min(QUELLE.seite,doc.numPages-1)); QUELLE.seite=n;
    $("qseite").textContent="Seite "+(n+1)+" von "+doc.numPages;
    $("qvor").disabled=n<=0; $("qnach").disabled=n>=doc.numPages-1;
    return doc.getPage(n+1).then(function(page){
      if(revision!==sourceRevision || QUELLE.datei!==f) return;
      var breite=Math.max(320,box.clientWidth-20), v0=page.getViewport({scale:1}), vp=page.getViewport({scale:breite/v0.width});
      var cv=document.createElement("canvas"), dpr=window.devicePixelRatio||1;
      cv.width=Math.floor(vp.width*dpr); cv.height=Math.floor(vp.height*dpr); cv.style.width=vp.width+"px"; cv.style.height=vp.height+"px";
      var ctx=cv.getContext("2d"); ctx.setTransform(dpr,0,0,dpr,0,0);
      box.innerHTML=""; var wrap=document.createElement("div"); wrap.className="qseite"; wrap.style.width=vp.width+"px"; wrap.style.height=vp.height+"px";
      wrap.appendChild(cv); box.appendChild(wrap);
      return page.render({canvasContext:ctx, viewport:vp}).promise.then(function(){ return page.getTextContent(); }).then(function(tc){
        if(revision!==sourceRevision || QUELLE.datei!==f) return;
        var erster=null;
        tc.items.forEach(function(it){
          var t=norm(it.str); if(t.length<4) return;
          if(!such.some(function(s){ return t.indexOf(s)>-1 || (t.length>=6 && s.indexOf(t)>-1); })) return;
          var x=it.transform[4], y=it.transform[5], h=Math.hypot(it.transform[2],it.transform[3])||10;
          var rr=vp.convertToViewportRectangle([x, y-2, x+it.width, y+h]);
          var m=document.createElement("div"); m.className="qmark";
          m.style.left=Math.min(rr[0],rr[2])+"px"; m.style.top=Math.min(rr[1],rr[3])+"px";
          m.style.width=Math.abs(rr[2]-rr[0])+"px"; m.style.height=Math.abs(rr[3]-rr[1])+"px";
          wrap.appendChild(m); if(!erster) erster=m;
        });
        if(erster) erster.scrollIntoView({block:"center"});
      });
    });
  }).catch(function(e){ if(revision!==sourceRevision || QUELLE.datei!==f) return; box.innerHTML='<p class="hint">Vorschau nicht möglich: '+esc(e.message)+'</p>'; });
}

function zellText(c){
  if(istDatum(c)) return c.getFullYear()<1900 ? pad(c.getHours())+":"+pad(c.getMinutes()) : fmtDate(c,"de");   // reine Uhrzeit-Zellen
  return String(c==null?"":c);
}
function zeichneBlatt(f,rec,such,box){
  function treffer(c){ var t=zellText(c); return !!t && such.some(function(s){ return norm(t).indexOf(s)>-1; }); }
  var sheets=f.sheets||[{name:f.sheet||"",grid:f.grid||[]}], ansichten=[];
  if(rec.__zellen && rec.__zellen.length){
    rec.__zellen.forEach(function(z){ if(ansichten.indexOf(z.blatt)<0) ansichten.push(z.blatt); });
  } else {
    var best=-1, bn=null;
    sheets.forEach(function(s){ var n=0; s.grid.slice(0,600).forEach(function(r){ (r||[]).forEach(function(c){ if(treffer(c)) n++; }); }); if(n>best){ best=n; bn=s.name; } });
    if(bn!==null) ansichten.push(bn);
  }
  if(!ansichten.length){ box.innerHTML='<p class="hint">Keine Vorschau verfügbar.</p>'; return; }
  var n=Math.max(0,Math.min(QUELLE.seite,ansichten.length-1)); QUELLE.seite=n;
  $("qseite").textContent = ansichten.length>1 ? "Blatt "+(n+1)+" von "+ansichten.length : "";
  $("qvor").disabled=n<=0; $("qnach").disabled=n>=ansichten.length-1;
  var sh=null; sheets.forEach(function(s){ if(s.name===ansichten[n]) sh=s; });
  var G=sh.grid, genau={}, zeilen={}, text;
  if(rec.__zellen && rec.__zellen.length){
    rec.__zellen.forEach(function(z){ if(z.blatt!==sh.name) return; genau[z.r+"|"+z.c]=1; zeilen[z.r]=1; });
    text="die Zellen dieses Auftrags sind markiert.";
  } else {
    var refs=[rec.abrechnungsreferenz,rec.ladenummer,rec.entladenummer].map(norm).filter(function(x){ return x.length>=4; });
    var pro=G.slice(0,600).map(function(r){ var k=0; (r||[]).forEach(function(c){ if(treffer(c)){ k++; var t=norm(zellText(c)); if(refs.some(function(x){ return t.indexOf(x)>-1; })) k++; } }); return k; });
    var max=Math.max.apply(null,pro.concat([0]));
    pro.forEach(function(k,ri){ if(max>=2 && k===max) zeilen[ri]=1; });
    text= max>=2 ? "die Zeile dieses Auftrags ist markiert." : "keine eindeutige Zeile gefunden.";
  }
  var rmax=G.length, bis=Math.min(rmax,600), von=0;
  var ersteZ=Object.keys(zeilen).map(Number).sort(function(a,b){ return a-b; })[0];
  if(ersteZ>500){ von=Math.max(0,ersteZ-100); bis=Math.min(rmax,ersteZ+200); }
  $("qsub").textContent=(f.mail ? "aus E-Mail „"+f.mail+"“ · " : "")+"Blatt „"+sh.name+"“ \u2013 "+text;
  var html='<table class="qtab">';
  for(var ri=von;ri<bis;ri++){
    var r=G[ri]||[];
    html+="<tr"+(zeilen[ri]?" class='qrow'":"")+"><th>"+(ri+1)+"</th>"+r.slice(0,40).map(function(c,ci){
      var hit = (rec.__zellen && rec.__zellen.length) ? genau[ri+"|"+ci] : (zeilen[ri] && treffer(c));
      return "<td"+(hit?" class='qhit'":"")+">"+esc(zellText(c))+"</td>"; }).join("")+"</tr>";
  }
  box.innerHTML=html+"</table>";
  var h=box.querySelector(".qhit")||box.querySelector(".qrow"); if(h) h.scrollIntoView({block:"center",inline:"center"});
}

/* --- Allgemeine Vorlage für Excel-Listen (Spalten werden über ihre Überschrift erkannt) */
function allgemeinExcelRecords(t,f){
  var out=[];
  (f.sheets||[{name:f.sheet,grid:f.grid}]).forEach(function(sh){
    if(/^\s*(erwartet|hinweis|anleitung|info)/i.test(sh.name||"")) return;   // Erklärungsblätter
    var G=sh.grid, hr=-1, best=0;
    for(var r=0;r<Math.min(G.length,30);r++){
      var n=0; (G[r]||[]).forEach(function(c){ if(/lade|abhol|entlade|empf|liefer|zustell|datum|date|gewicht|weight|plz|ort|referenz|auftrag|order|kunde/i.test(String(c==null?"":c))) n++; });
      if(n>best && n>=3){ best=n; hr=r; }
    }
    if(hr<0){ var fr=excelFormular(sh,f); if(fr) out.push(fr); return; }   // keine Kopfzeile: Blatt ist ein Auftragsformular
    var H=(G[hr]||[]).map(function(c){ return String(c==null?"":c); });
    var E=/entlade|empf|liefer|zustell|anliefer|consignee|delivery|unload|ankunft|destination/i,
        L=/lade|abhol|absender|versender|shipper|loading|pick-?up|collect|origin/i;
    function seite(h){ return E.test(h) ? "E" : (L.test(h.replace(E,"")) ? "L" : ""); }
    // Spalten ohne eigene Seite (z. B. "Straße", "PLZ", "Ort" nach "Versender") gehören zur Gruppe davor
    var SEITE=[], letzte="";
    H.forEach(function(h,i){
      var s0=seite(h);
      if(s0){ letzte=s0; SEITE[i]=s0; }
      else SEITE[i]=/stra|addr|adress|anschrift|street|plz|postleit|zip|\bort\b|ort$|stadt|city|town|land|country|firma|name/i.test(h) ? letzte : "";
    });
    var TESTSPALTE=H.map(function(h){ return /^\s*erwartet/i.test(h); });
    function such(test){ for(var i=0;i<H.length;i++) if(!TESTSPALTE[i] && test(H[i],SEITE[i])) return i; return -1; }
    var c={
      ls: such(function(h,s){ return s==="L" && /firma|name|stelle|absender|shipper|company|versender/i.test(h) && !/datum|date|zeit|time|nr|ref|plz|ort|stra|addr|adress|anschrift|land/i.test(h); }),
      la: such(function(h,s){ return s==="L" && /stra|addr|adress|anschrift|street/i.test(h); }),
      lp: such(function(h,s){ return s==="L" && /plz|postleit|zip|postcode/i.test(h); }),
      lo: such(function(h,s){ return s==="L" && /\bort\b|ort$|stadt|city|town/i.test(h) && !/plz/i.test(h); }),
      ll: such(function(h,s){ return s==="L" && /land|country/i.test(h); }),
      es: such(function(h,s){ return s==="E" && /firma|name|stelle|empf|consignee|company/i.test(h) && !/datum|date|zeit|time|nr|ref|plz|ort|stra|addr|adress|anschrift|land/i.test(h); }),
      ea: such(function(h,s){ return s==="E" && /stra|addr|adress|anschrift|street/i.test(h); }),
      ep: such(function(h,s){ return s==="E" && /plz|postleit|zip|postcode/i.test(h); }),
      eo: such(function(h,s){ return s==="E" && /\bort\b|ort$|stadt|city|town/i.test(h) && !/plz/i.test(h); }),
      el: such(function(h,s){ return s==="E" && /land|country/i.test(h); }),
      ld: such(function(h,s){ return s==="L" && /datum|date|termin|tag/i.test(h); }),
      lz: such(function(h,s){ return s==="L" && /zeit|time|fenster|slot/i.test(h); }),
      ed: such(function(h,s){ return s==="E" && /datum|date|termin|tag/i.test(h); }),
      ez: such(function(h,s){ return s==="E" && /zeit|time|fenster|slot/i.test(h); }),
      gw: such(function(h){ return /gewicht|weight|brutto|\bkg\b/i.test(h); }),
      ln: such(function(h,s){ return s==="L" && /nr|nummer|ref|no\b|number/i.test(h); }),
      en: such(function(h,s){ return s==="E" && /nr|nummer|ref|no\b|number/i.test(h); }),
      ar: such(function(h,s){ return !s && /auftrag|order|tour|transport|referenz|\bref/i.test(h) && !/geber|kunde|customer|art|typ/i.test(h); }),
      ag: such(function(h){ return /auftraggeber|frachtzahler|kunde|customer/i.test(h); })
    };
    if(c.ld<0) c.ld=such(function(h,s){ return !s && /^\s*(datum|date|termin)\s*$/i.test(h); });
    var tonnenSpalte = c.gw>=0 && /\(\s*t\s*\)|\[\s*t\s*\]|tonnen|\btons?\b|\bto\b/i.test(H[c.gw]);
    function gewicht(row){
      var v=w(row,c.gw); if(v===""||istDatum(v)) return v;
      var n=toNumber(v); if(n===null) return v;
      if(tonnenSpalte || /\d\s*(?:t|to|tons?|tonnen)\b/i.test(String(v))) return String(Math.round(n*1000));
      return String(n);
    }
    function w(row,i){ if(i<0) return ""; var v=row[i]; return v==null?"":(istDatum(v)?v:String(v).trim()); }
    function ort(row,a,p,o,l){ var land=String(w(row,l)), plz=String(w(row,p)), st=w(row,a), ortn=w(row,o), po;
      if(plz) po=(land ? (landCode(land)||land)+"-" : "")+[plz,ortn].filter(function(x){ return x; }).join(" ");
      else po=[ortn, land].filter(function(x){ return x; }).join(", ");   // ohne PLZ: "Ort, Land" – PLZ/Ort bleibt leer und wird gelb
      return [st,po].filter(function(x){ return x; }).join(", "); }
    for(var r2=hr+1;r2<G.length;r2++){
      var row=G[r2]||[];
      var raw={ ladestelle:w(row,c.ls), ladeort:ort(row,c.la,c.lp,c.lo,c.ll), entladestelle:w(row,c.es), entladeort:ort(row,c.ea,c.ep,c.eo,c.el),
        ladedatum:w(row,c.ld), ladezeit:w(row,c.lz), entladedatum:w(row,c.ed), entladezeit:w(row,c.ez), gewicht:gewicht(row),
        ladenummer:w(row,c.ln), entladenummer:w(row,c.en), abrechnungsreferenz:w(row,c.ar), auftraggeber:w(row,c.ag), adr:"", palettentausch:"Nein" };
      if(!(raw.ladestelle||raw.entladestelle||raw.ladedatum||raw.abrechnungsreferenz)) continue;
      var txt=row.filter(function(x,i){ return !TESTSPALTE[i]; }).join(" "), ad=adrAus(txt);
      raw.adr=ad.ja?"Ja":"Nein";
      var rec={}; FIELDS.forEach(function(fd){ rec[fd.key]=fmtVal(raw[fd.key],fd); });
      rec.__src=f.name; rec.__sort=sortSchluessel(raw.ladedatum); rec.__adrUN=ad.un; rec.__adrOffen=!(ad.ja||ad.nein);
      for(var fi=0;fi<row.length && !rec.__fix;fi++){
        if(TESTSPALTE[fi]) continue;
        var zt=String(row[fi]==null||istDatum(row[fi])?"":row[fi]).replace(/\s+/g," ").trim(), fx=zt.match(RE_FIX);
        if(!fx || zt.length>110 || (/^FIX$/i.test(fx[0]) && !/\bFIX\b/.test(zt))) continue;
        rec.fixtermin="Ja"; rec.__fix={art:fixArt(zt.slice(0,fx.index))||fixArt(H[fi]||""), text:zt.length>70?zt.slice(0,70)+"…":zt};
      }
      rec.__blatt=sh.name;
      rec.__zellen=Object.keys(c).filter(function(k){ return c[k]>=0 && String(row[c[k]]==null?"":row[c[k]]).trim()!==""; })
                    .map(function(k){ return {blatt:sh.name, r:r2, c:c[k]}; });
      out.push(rec);
    }
  });
  return out;
}

/* Excel-Auftrag als Formular ("Ladestelle:" in einer Zelle, Wert daneben oder darunter):
   Das Blatt wird wie eine PDF-Seite behandelt (Spalte = x, Zeile = y) und mit den
   Regeln der allgemeinen PDF-Vorlage gelesen. */
function excelFormular(sh,f){
  var lines=[];
  (sh.grid||[]).forEach(function(row,r){
    var cells=[];
    (row||[]).forEach(function(v,c){
      var t=(istDatum(v)?zellText(v):String(v==null?"":v)).replace(/\s+/g," ").trim();
      if(t) cells.push({x:c*100, x2:c*100+90, t:t});
    });
    if(cells.length) lines.push({y:-r*10, cells:cells, text:cells.map(function(c){ return c.t; }).join("   ")});
  });
  if(!lines.length) return null;
  var pg={lines:lines, excel:true};
  var rec=buildRecord(allgemeineVorlage(),{kind:"pdf", pg:pg, text:pageText(pg), src:f.name});
  if(!(rec.ladestelle||rec.entladestelle||rec.ladedatum||rec.abrechnungsreferenz)) return null;
  rec.__blatt=sh.name;
  return rec;
}

/* --- Exportgedächtnis als Datei übertragen */
function verlaufExportieren(){
  var h=expLaden()||{}, d=new Date();
  saveBlob(new Blob([JSON.stringify({art:"wenzel-exportverlauf", stand:Date.now(), eintraege:h, gp:gpLokal()})],{type:"application/json"}),
    "exportverlauf-"+d.getFullYear()+pad(d.getMonth()+1)+pad(d.getDate())+".json");
}
function verlaufImportieren(file){
  if(file.size>MAX_FILE_BYTES) { window.alert('Verlauf überschreitet 25 MB.'); return Promise.resolve(); }
  return file.text().then(async function(t){
    var j=JSON.parse(t); if(!j || j.art!=="wenzel-exportverlauf") throw new Error("keine Exportverlauf-Datei");
    const entries=safeEntries(j.eintraege||{}, 'history'), gps=safeEntries(j.gp||{}, 'gp');
    var h=expLaden()||{}, neu=0;
    Object.keys(entries).forEach(function(k){ var e=entries[k]; if(!h[k] || (e.t||0)>(h[k].t||0)){ if(!h[k]) neu++; h[k]=e; } });
    if(!expSpeichern(expAufraeumen(h))) throw new Error('Exportgedächtnis konnte nicht gespeichert werden.');
    var gpn=0, gl=gpLokal(); Object.keys(gps).forEach(function(k){ var e=gps[k]; if(e && RE_GP.test(String(e.nr)) && (!gl[k] || (e.t||0)>(gl[k].t||0))){ gl[k]=e; gpn++; } });
    if(gpn){ scopedStorage.setItem(GP_KEY,JSON.stringify(gl)); gpCache=gl; }
    await saveDatabase();
    window.alert("Exportverlauf übernommen: "+neu+" neue Aufträge"+(gpn?", "+gpn+" GP-Nummern":"")+".");
    renderAll();
  }).catch(function(e){ window.alert("Exportverlauf konnte nicht gelesen werden: "+e.message); });
}


function istStorno(r){ return !!(r.__aend && r.__aend.art==="storno"); }
function kuerzelAktuell(){ return databaseInitials; }
$("verlaufdatei").addEventListener("change",function(e){ if(e.target.files[0]) verlaufImportieren(e.target.files[0]); e.target.value=""; });
$("preview").addEventListener("click",function(e){
  if(e.target.closest("[data-pr]")) return;
  var td=e.target.closest("td.no[data-src]"); if(!td) return;
  zeigeQuelle(td.getAttribute("data-src"));
  Array.prototype.forEach.call($("preview").querySelectorAll("tr.aktiv"),function(tr){ tr.classList.remove("aktiv"); });
  td.parentNode.classList.add("aktiv");
});
function quelleZu(){ sourceRevision++; hide($("quelle")); root.classList.remove("mitquelle"); QUELLE={rec:null, datei:null, seite:0};
  Array.prototype.forEach.call($("preview").querySelectorAll("tr.aktiv"),function(tr){ tr.classList.remove("aktiv"); }); }
$("qzu").onclick=quelleZu;
$("qvor").onclick=function(){ QUELLE.seite--; zeichneQuelle(); };
$("qnach").onclick=function(){ QUELLE.seite++; zeichneQuelle(); };
document.addEventListener("keydown",function(e){ if(e.key==="Escape" && QUELLE.rec) quelleZu(); });
async function migrateLegacyStorage(){
  const prefix='weconnect.freight-converter.v1.'+root.dataset.tenant+'.'+owner+'.';
  const found=[];
  let legacyStorage;try{legacyStorage=window.localStorage;legacyStorage.getItem(prefix+GP_KEY);}catch{return;}
  try {
    for(const key of [GP_KEY,EXP_KEY,CSV_FORMAT_KEY,'wenzelKonverterKuerzel','wenzelKonverterProtokoll']){
      const value=legacyStorage.getItem(prefix+key);if(value===null)continue;found.push(prefix+key);
      if(key===GP_KEY || key===EXP_KEY){
        const kind=key===GP_KEY?'gp':'history',legacy=safeEntries(JSON.parse(value),kind),current=safeEntries(JSON.parse(databaseValues[key]||'{}'),kind);
        for(const [id,entry] of Object.entries(legacy))if(!current[id]||entry.t>current[id].t)current[id]=entry;
        databaseValues[key]=JSON.stringify(current);
      } else if(key===CSV_FORMAT_KEY && !databaseValues[key] && ['import','voll'].includes(value))databaseValues[key]=value;
    }
    if(found.length){await saveDatabase();for(const key of found)legacyStorage.removeItem(key);gpCache=null;}
  } catch(e){throw new Error('Übernahme früherer Browserdaten fehlgeschlagen: '+e.message);}
}
async function initializeDatabase(){
  persistenceStatus('Datenbank wird geladen …');
  try {
    const data=await api('state');
    if(data.templates) TEMPLATES=data.templates;
    databaseValues=data.values;databaseRevision=data.revision;databaseInitials=data.initials;
    const format=scopedStorage.getItem(CSV_FORMAT_KEY);if(format==='voll'||format==='import')$("csvformat").value=format;
    const settings=JSON.parse(databaseValues.settings||'{}');
    for(const [id,value] of Object.entries(settings)){const field=$(id);if(field){if(field.type==='checkbox')field.checked=Boolean(value);else field.value=value;}}
    databaseReady=true;await migrateLegacyStorage();
    const migratedFormat=databaseValues[CSV_FORMAT_KEY];if(migratedFormat==='voll'||migratedFormat==='import')$("csvformat").value=migratedFormat;
    databaseError=false;root.dataset.databaseReady='true';persistenceStatus('');renderAll();
  } catch(e){databaseReady=false;persistenceStatus(e.message,true);$("download").disabled=true;}
}
$("csvformat").onchange=function(){scopedStorage.setItem(CSV_FORMAT_KEY,$("csvformat").value);renderAll();};
['nurneu','delim','datefmt','decsep','bom','srccol'].forEach(id=>$(id).addEventListener('change',()=>{
  const settings={};['nurneu','delim','datefmt','decsep','bom','srccol'].forEach(key=>{const field=$(key);settings[key]=field.type==='checkbox'?field.checked:field.value;});
  scopedStorage.setItem('settings',JSON.stringify(settings));
}));
document.getElementById('persistence-retry').onclick=()=>{if(!databaseReady)initializeDatabase();else saveDatabase().then(()=>renderAll()).catch(()=>{});};
document.getElementById('stored-files').onclick=()=>showArchive('files');
document.getElementById('stored-protocols').onclick=()=>showArchive('events');
renderAll();
initializeDatabase();

$("preview").addEventListener('keydown', function(e){
  if(e.target.matches('td.no[data-src]') && (e.key==='Enter'||e.key===' ')) { e.preventDefault(); e.target.click(); }
});
