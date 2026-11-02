import importlib.util,json,pathlib,sys,tempfile
root=pathlib.Path(__file__).resolve().parents[1];sys.path.insert(0,str(root/'tools/toll-network'))
from zero_rate_registry import Registry,line_geometry
from pyproj import Transformer
from shapely.geometry import mapping,LineString
back=Transformer.from_crs(31370,4326,always_xy=True).transform
checks=0
def check(value,label):
 global checks
 assert value,label
 checks+=1
def coords(y=200000):return [back(150000,y),back(150100,y)]
def feature(id,xy,properties):return {'type':'Feature','id':id,'geometry':{'type':'LineString','coordinates':xy},'properties':properties}
with tempfile.TemporaryDirectory(prefix='toll-zero-test-') as d:
 p=pathlib.Path(d)
 def save(name,features):(p/name).write_text(json.dumps({'features':features,'crs':{'properties':{'name':'urn:ogc:def:crs:EPSG::31370'}}} if name=='awv-beheer.json' else {'features':features}))
 prop={'wegbeheerder':'11002','wegsegmentstatus':'in gebruik','toegangsbeperking':'openbare weg','morfologischeWegklasse':'weg bestaande uit één rijbaan','wegcategorie':'lokale erftoegangsweg','versieId':'2026-01-01','linkerstraatnaam':'Gemeentestraat','rechterstraatnaam':'Gemeentestraat'}
 save('antwerpen-wegen.json',[feature('be1',coords(),prop)]);save('antwerpen-wegen-2.json',[]);save('antwerpen-wegen-3.json',[])
 save('awv-beheer.json',[feature('awv1',[(150000,201000),(150100,201000)],{'Ident8':'N1480001'})])
 nl={'wegbehsrt':'G','gmeNaam':'Amsterdam','wegbehnaam':'Amsterdam','wegnummer':'','routeltr':'S','routenr':108,'bstCode':'RB','wvkBegdat':'2026-07-01','sttNaam':'Stadsweg','wvkId':1}
 f=feature('nl1',coords(202000),nl);f['geometry']={'type':'MultiLineString','coordinates':[coords(202000)]};save('nwb-amsterdam-complete.json',[f])
 r=Registry(p);a,b=coords();tags={'highway':'residential','name':'Gemeentestraat'}
 check(r.match(a,b,tags)['zero_rate_rule']=='be-vlg-municipal-zero-20261028','Municipality, class, name and geometry required')
 check(r.match(a,b,{**tags,'name':'Other street'}) is None,'Wrong name is not inferred free')
 check(r.match(*coords(200010),tags) is None,'Parallel road beyond geometry tolerance not free')
 check(r.match(a,b,{**tags,'ref':'A2'}) is None,'A road reference cannot become municipal zero')
 check(r.match(a,b,{**tags,'highway':'motorway_link'}) is None,'Motorway ramp never municipal zero')
 check(r.match(a,b,{**tags,'junction':'roundabout'}) is None,'Roundabout boundary stays unresolved')
 check(r.match(*coords(201000),{'highway':'secondary','name':'N148','ref':'N148'})['zero_rate_rule']=='be-vlg-n148-zero-20261028','N148 independently confirmed by AWV geometry')
 check(r.match(a,b,{'highway':'secondary','name':'N148','ref':'N148'}) is None,'N148 label at another location insufficient')
 check(r.match(*coords(202000),{'highway':'secondary','name':'Stadsweg','ref':'S108'})['zero_rate_rule']=='nl-amsterdam-zero-20261028','NWB multiline ordinary municipal carriageway accepted')
 # Full compiler path must preserve verified zero rows and reject overlap.
 import osmium
 spec=importlib.util.spec_from_file_location('road_builder',root/'tools/toll-network/build-road-index.py');builder=importlib.util.module_from_spec(spec);spec.loader.exec_module(builder)
 source=p/'roads.osm.pbf';rules=p/'rules.json';rules.write_text(json.dumps({'rules':[{'references':['A2']}]}))
 with osmium.SimpleWriter(str(source)) as writer:
  for i,point in enumerate([a,back(150050,200000),b],1):writer.add_node(osmium.osm.mutable.Node(id=i,location=point))
  writer.add_way(osmium.osm.mutable.Way(id=1,nodes=[1,2],tags=tags))
  writer.add_way(osmium.osm.mutable.Way(id=2,nodes=[2,3],tags=tags))
  writer.add_way(osmium.osm.mutable.Way(id=3,nodes=[2,3],tags={'highway':'motorway','ref':'A2'}))
 builder.build([source],rules,p/'compiled',p)
 rows=[v for f in (p/'compiled').glob('*.json') if f.name not in ['manifest.json','rules.json'] for v in json.loads(f.read_text()).values()]
 check(sum(v.get('zero_rate_rule')=='be-vlg-municipal-zero-20261028' and v['kind']=='residential' for v in rows)==1,'Compiler retains the verified ordinary road')
 check(sum(v['kind']=='ambiguous' for v in rows)==1,'Compiler rejects zero/paid coincident geometry')
 check(len(json.loads((p/'compiled/manifest.json').read_text())['registry_sources'])==5,'Compiler records official registry file hashes')
 prop['wegbeheerder']='AWV';save('antwerpen-wegen.json',[feature('be1',coords(),prop)]);r=Registry(p);check(r.match(a,b,tags) is None,'Regional management cannot become municipal zero')
 prop['wegbeheerder']='11002';save('antwerpen-wegen.json',[feature('be1',coords(),prop)]);save('awv-beheer.json',[feature('awv1',[(150000,200020),(150100,200020)],{'Ident8':'A0010001'})]);r=Registry(p);check(r.match(a,b,tags) is None,'Nearby regional/main road blocks negative inference')
 nl['bstCode']='FP';save('nwb-amsterdam-complete.json',[feature('nl1',coords(202000),nl)]);r=Registry(p);check(r.match(*coords(202000),{'highway':'secondary','name':'Stadsweg'}) is None,'A bicycle path cannot validate vehicle carriageway')
 check(line_geometry({'type':'LineString','coordinates':[[1,2],[float('nan'),2]]}) is None,'Invalid geometry not accepted')
 bad=json.loads((p/'awv-beheer.json').read_text());bad['crs']['properties']['name']='EPSG:4326';(p/'awv-beheer.json').write_text(json.dumps(bad))
 try:Registry(p)
 except ValueError:check(True,'Coarse geographic AWV export rejected')
 else:raise AssertionError('Expected native CRS guard')
print('Zero-rate registry:',checks,'checks passed')
