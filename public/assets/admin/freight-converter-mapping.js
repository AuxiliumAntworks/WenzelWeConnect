// Shared by document-template preview and conversion. No code or regular expressions from documents.
export const normalize = value => String(value??'').normalize('NFKD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/ß/g,'ss').replace(/[^a-z0-9]+/g,' ').trim();
export const aliases = {
  ladestelle:['ladestelle','absender firma','versender','shipper','loading company','abholfirma'],
  ladeort:['ladeort','absender adresse','absender plz ort','abholadresse','loading address'],
  entladestelle:['entladestelle','empfänger firma','empfänger','consignee','delivery company'],
  entladeort:['entladeort','empfänger adresse','empfänger plz ort','zustelladresse','delivery address'],
  ladedatum:['ladedatum','abholdatum','loading date','pickup date'],
  ladezeit:['ladezeit','ladezeit von','ladezeit bis','loading time'],
  entladedatum:['zustelldatum','entladedatum','lieferdatum','delivery date'],
  entladezeit:['zustellzeit','zustellzeit von','zustellzeit bis','entladezeit','delivery time'],
  ladenummer:['ladereferenz','ladenummer','absenderreferenz','loading reference'],
  entladenummer:['entladereferenz','entladenummer','empfängerreferenz','delivery reference'],
  abrechnungsreferenz:['abrechnungsreferenz','frachtzahlerreferenz','order reference'],
  adr:['adr','gefahrgut','dangerous goods'],palettentausch:['palettentausch'],anzahlpaletten:['anzahl paletten','paletten','pallets'],preis:['preis','frachtpreis','price'],
  gewicht:['bruttogewicht','gesamtgewicht','gesamtgewicht kg','gewicht','weight','gross weight'],
  auftraggeber:['auftraggeber','auftraggeber frachtzahler','frachtzahler','customer'],
  absender:['absender'],absenderort:['absenderadresse'],empfaenger:['empfänger'],empfaengerort:['empfängeradresse'],fixtermin:['fixtermin']
};
export function readField(rule,ctx) {
  if(!rule||rule.art==='leer')return '';
  if(rule.art==='fest')return rule.wert||'';
  const names=String(rule.wert||'').split('|').map(s=>s.trim()).filter(Boolean).slice(0,10);
  if(rule.art==='spalte'&&ctx.kind==='excel'){
    const values=names.map(name=>{
      const matches=(ctx.headers||[]).map((h,index)=>normalize(h)===normalize(name)?index:-1).filter(index=>index>=0);
      if(matches.length!==1)return '';
      const value=ctx.row?.[matches[0]]??'';
      return value instanceof Date?value:String(value).trim();
    }).filter(value=>value!=='');
    return values.length===1?values[0]:values.join(', ');
  }
  if(rule.art==='label'&&ctx.kind==='pdf')return names.map(name=>{
    const wanted=normalize(name),lines=ctx.pg?.lines||[];
    for(let i=0;i<lines.length;i++){
      const cells=lines[i].cells||[{t:lines[i].text||''}];
      for(let j=0;j<cells.length;j++){
        const cell=cells[j],text=String(cell.t||'').trim(),colon=text.indexOf(':');
        const prefix=colon>=0?text.slice(0,colon):text;
        if(normalize(prefix)!==wanted)continue;
        const inline=colon>=0?text.slice(colon+1).trim():'';
        if(inline)return inline;
        if(cells[j+1])return cells[j+1].t;
        const values=[];
        for(let n=i+1;n<Math.min(lines.length,i+1+rule.zeilen);n++){
          const candidates=lines[n].cells||[];
          const next=candidates.find(c=>Math.abs((c.x||0)-(cell.x||0))<=35);
          if(!next||String(next.t).includes(':'))break;
          values.push(next.t);
        }
        return values.join(', ');
      }
    }
    return '';
  }).filter(Boolean).join(', ');
  return '';
}
export function propose(keys, candidates, kind) {
  const rules={};
  for(const key of keys){const names=candidates.filter(c=>(aliases[key]||[key]).some(a=>normalize(a)===normalize(c)));rules[key]={typ:'vorlagenfeld',art:names.length?(kind==='excel'?'spalte':'label'):'leer',wert:names.join(' | '),zeilen:1};}
  return rules;
}
export function pdfPage(content) {
  const items=content.items.filter(i=>i.str?.trim()).map(i=>({x:i.transform[4],y:i.transform[5],w:i.width||0,s:i.str})).sort((a,b)=>b.y-a.y||a.x-b.x),lines=[];
  for(const item of items){let line=lines[lines.length-1];if(!line||Math.abs(line.y-item.y)>3){line={y:item.y,items:[]};lines.push(line);}line.items.push(item);}
  return {lines:lines.map(line=>{
    const cells=[];for(const item of line.items.sort((a,b)=>a.x-b.x)){const last=cells[cells.length-1];if(last&&item.x-last.x2<12){last.t+=(item.x-last.x2>1?' ':'')+item.s;last.x2=item.x+item.w;}else cells.push({x:item.x,x2:item.x+item.w,t:item.s});}
    return {y:line.y,cells,text:cells.map(c=>c.t).join('   ')};
  })};
}
