#!/usr/bin/env python3
"""One-off boundary download for local data preparation; never invoked by web requests."""
import argparse,bz2,datetime,hashlib,json,pathlib,urllib.request
CODES='AL AD AM AT AZ BY BE BA BG HR CY CZ DK EE FI FR GE DE GR HU IS IE IT XK LV LI LT LU MT MD MC ME NL MK NO PL PT RO RU SM RS SK SI ES SE CH TR UA GB VA'.split()
p=argparse.ArgumentParser();p.add_argument('--output',required=True);p.add_argument('--resume',action='store_true');a=p.parse_args();out=pathlib.Path(a.output).resolve();out.mkdir(parents=True,exist_ok=True)
records=json.loads((out/'sources.json').read_text())['sources'] if a.resume and (out/'sources.json').exists() else [];errors=[]
known={r['code']:r for r in records}
for code in CODES:
 url=f'https://files.openstreetdata.org/extracts/{code}-borders.geojson.bz2';target=out/(code+'.geojson')
 try:
  if target.exists():
   if a.resume and code in known and hashlib.sha256(target.read_bytes()).hexdigest()==known[code]['sha256']:continue
   raise ValueError('Existing output is not a verified resumed file')
  with urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'Wenzel-WeConnect-boundary-import/1.0'}),timeout=35) as r:
   if r.geturl()!=url:raise ValueError('Unexpected redirect')
   raw=r.read(16*1024*1024+1)
   if len(raw)>16*1024*1024:raise ValueError('Compressed file too large')
   modified=r.headers.get('Last-Modified')
  body=b'';pending=raw
  while pending:
   decoder=bz2.BZ2Decompressor();body+=decoder.decompress(pending,max_length=64*1024*1024+1-len(body))
   if not decoder.eof or len(body)>64*1024*1024:raise ValueError('Expanded file too large or incomplete')
   pending=decoder.unused_data
  data=json.loads(body)
  if data.get('type')!='FeatureCollection' or len(data.get('features',[]))!=1 or data['features'][0]['properties'].get('ISO3166-1')!=code:raise ValueError('Country identity mismatch')
  target.write_bytes(body)
  records.append({'code':code,'url':url,'http_last_modified':modified,'retrieved_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'sha256':hashlib.sha256(body).hexdigest(),'license':'ODbL-1.0','attribution':'OpenStreetMap contributors; extract by OpenStreetData.org'})
  print(code,len(body),flush=True)
 except Exception as e:errors.append({'code':code,'error':str(e)});print(code,'ERROR',str(e),flush=True)
(out/'sources.json').write_text(json.dumps({'sources':records,'errors':errors},indent=2))
if errors:raise SystemExit(1)
