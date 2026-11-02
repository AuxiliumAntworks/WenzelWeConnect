#!/usr/bin/env python3
"""Fetch the fixed reviewed public NDW 2026 sources. No activation or route input."""
import argparse,datetime,hashlib,json,pathlib,urllib.parse,urllib.request
BASE='https://maps.ndw.nu/api/v1/hgvChargeTollCollectionNetwork/'
FILES={'20260501-tollCollectionNetwork.gpkg':('20260501/gpkg/20260501-tollCollectionNetwork.gpkg',64*1024*1024)}
FILES.update({m+'-mutationAndStatusReport.csv':(m+'/csv/'+m+'-mutationAndStatusReport.csv',8*1024*1024) for m in ['20260601','20260701','20260801','20260901','20261001']})
class Redirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,req,fp,code,msg,headers,newurl):
  url=urllib.parse.urlsplit(newurl)
  if url.scheme!='https' or url.hostname!='maps.ndw.nu':raise ValueError('Unexpected NDW redirect')
  return super().redirect_request(req,fp,code,msg,headers,newurl)
def fetch(output):
 if output.exists():raise ValueError('Output must be a new directory')
 output.mkdir(parents=True);opener=urllib.request.build_opener(Redirect());manifest={'retrieved_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'files':{},'private_route_read':False}
 for name,(suffix,limit) in FILES.items():
  with opener.open(BASE+suffix,timeout=30) as response:raw=response.read(limit+1)
  if len(raw)>limit:raise ValueError('NDW source exceeds limit')
  (output/name).write_bytes(raw);manifest['files'][name]={'url':BASE+suffix,'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest()}
 (output/'ndw-source-download.json').write_text(json.dumps(manifest,indent=2)+'\n')
 print('Public files downloaded. Verify reviewed hashes; no data activated.')
if __name__=='__main__':
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('--output',required=True,type=pathlib.Path);fetch(p.parse_args().output)
