#!/usr/bin/env python3
"""Download fixed PUBLIC road registers, never private routes. Does not activate data."""
import argparse, datetime, hashlib, json, pathlib, urllib.parse, urllib.request
HOSTS={'geo.api.vlaanderen.be','opendata.apps.mow.vlaanderen.be','service.pdok.nl'}
class Redirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,req,fp,code,msg,headers,newurl):
  url=urllib.parse.urlsplit(newurl)
  if url.scheme!='https' or url.hostname not in HOSTS: raise ValueError('Unexpected redirect')
  return super().redirect_request(req,fp,code,msg,headers,newurl)
def fetch(output):
 if output.exists(): raise ValueError('Output must be a new directory')
 output.mkdir(parents=True);manifest={'retrieved_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'files':{},'requests':[],'private_route_read':False};opener=urllib.request.build_opener(Redirect())
 def request(base,params):
  url=base+'?'+urllib.parse.urlencode(params)
  with opener.open(url,timeout=30) as response:raw=response.read(64*1024*1024+1)
  if len(raw)>64*1024*1024:raise ValueError('Registry response exceeds limit')
  data=json.loads(raw)
  if data.get('type')!='FeatureCollection':raise ValueError('Expected FeatureCollection')
  manifest['requests'].append({'url':url,'sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw)})
  return data,raw
 def save(name,raw):
  (output/name).write_bytes(raw);manifest['files'][name]=hashlib.sha256(raw).hexdigest()
 common={'service':'WFS','version':'2.0.0','request':'GetFeature','outputFormat':'application/json','srsName':'EPSG:4326'}
 data,raw=request('https://opendata.apps.mow.vlaanderen.be/opendata-geoserver/awv/wfs',{**common,'typeNames':'awv:Beheersegmenten','count':20000,'srsName':'EPSG:31370'})
 if len(data['features'])!=int(data['numberMatched']):raise ValueError('Truncated AWV registry')
 save('awv-beheer.json',raw)
 def eq(field,value):return '<fes:Filter xmlns:fes="http://www.opengis.net/fes/2.0"><fes:PropertyIsEqualTo><fes:ValueReference>'+field+'</fes:ValueReference><fes:Literal>'+value+'</fes:Literal></fes:PropertyIsEqualTo></fes:Filter>'
 seen=set()
 for page in range(10):
  data,raw=request('https://geo.api.vlaanderen.be/Wegenregister/wfs',{**common,'typeNames':'Wegenregister:Wegsegment','count':10000,'startIndex':page*10000,'Filter':eq('wegbeheerder','11002')})
  for feature in data['features']:
   if feature['id'] in seen:raise ValueError('Unstable pagination')
   seen.add(feature['id'])
  save('antwerpen-wegen'+('' if page==0 else '-'+str(page+1))+'.json',raw)
  print('Antwerp pages',page+1,'features',len(seen),flush=True)
  if len(data['features'])<10000:break
 else:raise ValueError('Antwerp page limit')
 seen=set();features=[]
 for page in range(100):
  data,raw=request('https://service.pdok.nl/rws/nationaal-wegenbestand-wegen/wfs/v1_0',{**common,'typeNames':'nwbwegen:wegvakken','count':1000,'startIndex':page*1000,'Filter':eq('gmeNaam','Amsterdam')})
  for feature in data['features']:
   identifier=feature['properties']['objectid']
   if identifier in seen:raise ValueError('Unstable pagination')
   seen.add(identifier);features.append(feature)
  if page%10==0:print('Amsterdam pages',page+1,'features',len(seen),flush=True)
  if len(data['features'])<1000:break
 else:raise ValueError('Amsterdam page limit')
 save('nwb-amsterdam-complete.json',json.dumps({'type':'FeatureCollection','features':features},separators=(',',':')).encode())
 (output/'registry-sources.json').write_text(json.dumps(manifest,indent=2)+'\n')
 print('Downloaded; legal scope and source validity require review before building or activation.',flush=True)
if __name__=='__main__':
 parser=argparse.ArgumentParser(description=__doc__);parser.add_argument('--output',required=True,type=pathlib.Path);fetch(parser.parse_args().output)
