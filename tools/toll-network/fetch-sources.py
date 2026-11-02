#!/usr/bin/env python3
"""Download fixed public evidence into a NEW directory; never activate runtime data.
No customer routes, application secrets, database or arbitrary URLs are accepted.
"""
import argparse,datetime,hashlib,json,pathlib,urllib.request,urllib.parse
BASE={
 'flanders-law.html':'https://codex.vlaanderen.be/PrintDocument.ashx?datum=2026-10-28&geannoteerd=false&id=1023499&print=true',
 'nl-roads-2026.pdf':'https://www.vrachtwagenheffing.nl/-/media/trucktol/website/hier-gaat-u-vrachtwagenheffing-betalen/lijst-met-wegen.pdf',
 'nl-regulation.html':'https://zoek.officielebekendmakingen.nl/stcrt-2024-13728.html',
 'nl-amendment-2026.html':'https://zoek.officielebekendmakingen.nl/stcrt-2026-14696.html',
 'ndw-network.gpkg':'https://maps.ndw.nu/api/v1/hgvChargeTollCollectionNetwork/latest/gpkg/20260901-tollCollectionNetwork.gpkg',
 'wallonia.zip':'https://geoservices.wallonie.be/geotraitement/spwdatadownload/results/a7e400b6-301f-456c-8eec-8fee01bfaba7/RES_ROUTIER_PEAGE_GEOPACKAGE_31370.zip'}
OSM={c+'.osm.pbf':'https://download.geofabrik.de/europe/'+c+'-latest.osm.pbf' for c in ('belgium','netherlands')}
HOSTS={urllib.parse.urlsplit(u).hostname for u in [*BASE.values(),*OSM.values()]}
class Redirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,req,fp,code,msg,headers,newurl):
  u=urllib.parse.urlsplit(newurl)
  if u.scheme!='https' or u.hostname not in HOSTS or u.username or u.password:raise ValueError('Unapproved redirect')
  return super().redirect_request(req,fp,code,msg,headers,newurl)
def main():
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('--output',required=True,type=pathlib.Path);p.add_argument('--include-osm',action='store_true',help='Also download about 2 GB of public OSM data');a=p.parse_args()
 a.output.mkdir(parents=True,exist_ok=False);opener=urllib.request.build_opener(Redirect());report={};urls={**BASE,**(OSM if a.include_osm else {})}
 for name,url in urls.items():
  sha=hashlib.sha256();size=0;temp=a.output/(name+'.part');cap=1600000000 if name.endswith('.pbf') else 32*1024*1024
  try:
   with opener.open(urllib.request.Request(url,headers={'User-Agent':'Wenzel-WeConnect/1.0'}),timeout=30) as response,temp.open('xb') as stream:
    expected=int(response.headers.get('Content-Length','0'))
    if expected>cap:raise ValueError('Size limit')
    while True:
     block=response.read(1024*1024)
     if not block:break
     size+=len(block)
     if size>cap:raise ValueError('Size limit')
     sha.update(block);stream.write(block)
    if expected and expected!=size:raise ValueError('Incomplete response')
   temp.rename(a.output/name);report[name]={'url':url,'bytes':size,'sha256':sha.hexdigest(),'retrieved_at':datetime.datetime.now(datetime.timezone.utc).isoformat()};print(name,size,flush=True)
  except Exception as error:
   temp.unlink(missing_ok=True);report[name]={'url':url,'error':str(error)};print(name,'FAILED',flush=True)
 (a.output/'source-check.json').write_text(json.dumps(report,indent=2)+'\n')
 if any('error' in value for value in report.values()):raise SystemExit(1)
if __name__=='__main__':main()
