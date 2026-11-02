import importlib.util,io,json,pathlib,tempfile,unittest.mock,hashlib
root=pathlib.Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('fetch_registry',root/'tools/toll-network/fetch-registries.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class Fake:
 def __init__(self):self.urls=[]
 def open(self,url,timeout):
  self.urls.append(url);props={'objectid':1};f={'id':'test','properties':props}
  return io.BytesIO(json.dumps({'type':'FeatureCollection','features':[f],'numberMatched':1}).encode())
with tempfile.TemporaryDirectory(prefix='registry-download-') as d:
 p=pathlib.Path(d)/'data';fake=Fake()
 with unittest.mock.patch.object(m.urllib.request,'build_opener',return_value=fake):m.fetch(p)
 manifest=json.loads((p/'registry-sources.json').read_text());assert len(fake.urls)==3;assert not manifest['private_route_read'];assert all(hashlib.sha256((p/name).read_bytes()).hexdigest()==h for name,h in manifest['files'].items());assert len(json.loads((p/'nwb-amsterdam-complete.json').read_text())['features'])==1
 try:m.fetch(p)
 except ValueError:pass
 else:raise AssertionError('Existing directory must not be overwritten')
 try:m.Redirect().redirect_request(None,None,302,'',{},'http://example.invalid/')
 except ValueError:pass
 else:raise AssertionError('Unsafe redirect accepted')
print('Registry downloader: 6 checks passed (mock HTTP, no network).')
