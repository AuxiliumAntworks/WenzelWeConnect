import hashlib,importlib.util,json,pathlib,sqlite3,struct,sys,tempfile,unittest
from shapely.geometry import LineString,mapping
ROOT=pathlib.Path(__file__).resolve().parents[1];sys.path.insert(0,str(ROOT/'tools/toll-network'))
from ndw_registry import Registry,MONTHS,RULE_ID
spec=importlib.util.spec_from_file_location('enrich',ROOT/'tools/toll-network/enrich-ndw.py');enrich=importlib.util.module_from_spec(spec);spec.loader.exec_module(enrich)

class Tests(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory();self.p=pathlib.Path(self.tmp.name);self.a=[4.8,52.3];self.b=[4.801,52.3];self.line=LineString([self.a,self.b]);self.props={'wvkId':1,'gmeNaam':'Amsterdam','wegbehsrt':'R','wegnummer':'010','wegnrHmp':'A10','bstCode':'AFR','wvkBegdat':'2026-07-01'}
  self.record={'kind':'motorway_link','refs':['A10'],'roundabout':False}
  self.fixture()
 def tearDown(self):self.tmp.cleanup()
 def fixture(self,date='2026-07-01',props=None,extra=None,touched=False):
  path=self.p/'20260501-tollCollectionNetwork.gpkg';path.unlink(missing_ok=True)
  with sqlite3.connect(path) as c:
   c.execute('create table gpkg_contents(table_name text,srs_id int)');c.execute("insert into gpkg_contents values ('road_sections',4326)");c.execute('create table road_sections(geom blob,nwb_road_section_id int,charge_object_name text,legal_effective_date text)')
   c.execute('insert into road_sections values(?,?,?,?)',(b'GP'+bytes([0,1])+struct.pack('<i',4326)+self.line.wkb,1,'A10',date))
  features=[{'properties':props or self.props,'geometry':mapping(self.line)}]+(extra or [])
  (self.p/'nwb-amsterdam-complete.json').write_text(json.dumps({'features':features}))
  for m in MONTHS:(self.p/(m+'-mutationAndStatusReport.csv')).write_text('version_id,nwb_road_section_id,type,description\n'+(m+',1,HGV_CHARGE_CHANGED,removed\n' if touched else ''))
  self.review={'files':{p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in self.p.iterdir() if p.suffix in {'.gpkg','.json','.csv'}}}
 def match(self,**kw):return Registry(self.p,self.review).match(kw.get('a',self.a),kw.get('b',self.b),kw.get('record',self.record))
 def test_positive(self):self.assertEqual(self.match()['network_rule'],RULE_ID)
 def test_reverse(self):self.assertIsNotNone(self.match(a=self.b,b=self.a))
 def test_parallel(self):self.assertIsNone(self.match(a=[4.8,52.3001],b=[4.801,52.3001]))
 def test_end_not_extended(self):self.assertIsNone(self.match(b=[4.80101,52.3]))
 def test_wrong_road(self):self.assertIsNone(self.match(record={**self.record,'refs':['A2']}))
 def test_no_ref(self):self.assertIsNone(self.match(record={**self.record,'refs':[]}))
 def test_other_class(self):self.assertIsNone(self.match(record={**self.record,'kind':'primary'}))
 def test_conflict(self):self.assertIsNone(self.match(record={**self.record,'kind':'ambiguous'}))
 def test_roundabout(self):self.assertIsNone(self.match(record={**self.record,'roundabout':True}))
 def test_future_legal_date(self):
  self.fixture(date='2027-01-01')
  with self.assertRaisesRegex(ValueError,'legal date'):self.match()
 def test_changed_id(self):self.fixture(touched=True);self.assertIsNone(self.match())
 def test_wrong_manager(self):self.fixture(props={**self.props,'wegbehsrt':'G'});self.assertIsNone(self.match())
 def test_wrong_nwb_type(self):self.fixture(props={**self.props,'bstCode':'RB'});self.assertIsNone(self.match())
 def test_future_geometry(self):self.fixture(props={**self.props,'wvkBegdat':'2027-01-01'});self.assertIsNone(self.match())
 def test_competing_local_carriageway(self):
  self.fixture(extra=[{'properties':{**self.props,'wvkId':2,'bstCode':'RB','wegbehsrt':'G','wegnummer':'','wegnrHmp':''},'geometry':mapping(self.line)}]);self.assertIsNone(self.match())
 def test_modified_source(self):
  (self.p/'nwb-amsterdam-complete.json').write_text('{}')
  with self.assertRaisesRegex(ValueError,'reviewed version'):self.match()
 def test_missing_month(self):
  del self.review['files']['20261001-mutationAndStatusReport.csv']
  with self.assertRaisesRegex(ValueError,'Incomplete'):self.match()
 def test_duplicate_nwb(self):
  self.fixture(extra=[{'properties':self.props,'geometry':mapping(self.line)}])
  with self.assertRaisesRegex(ValueError,'Duplicate NWB'):self.match()
 def test_augment_preserves_bundle(self):
  source=self.p/'input';source.mkdir();output=self.p/'output'
  key='4.800000,52.300000|4.801000,52.300000';rows={key:{**self.record,'way_ids':['1']},'4.802000,52.300000|4.803000,52.300000':{'kind':'ambiguous','refs':['A10']}}
  files={'48_523.json':json.dumps(rows).encode(),'rules.json':b'{"rules":[]}','z_480_5230.json':b'{}'}
  for n,b in files.items():(source/n).write_bytes(b)
  (source/'manifest.json').write_text(json.dumps({'schema':1,'files':{n:hashlib.sha256(b).hexdigest() for n,b in files.items()},'attribution':'OSM'}))
  review=self.p/'review.json';review.write_text(json.dumps(self.review));enrich.enrich(source,self.p,review,output)
  actual=json.loads((output/'48_523.json').read_text());self.assertEqual(actual[key]['registry_ids'],['NWB:1']);self.assertEqual(actual[list(rows)[1]],rows[list(rows)[1]])
  self.assertEqual((output/'z_480_5230.json').read_bytes(),files['z_480_5230.json']);self.assertEqual((source/'48_523.json').read_bytes(),files['48_523.json'])
  m=json.loads((output/'manifest.json').read_text());self.assertEqual(m['ndw_confirmed_edges'],1)
  for n,h in m['files'].items():self.assertEqual(hashlib.sha256((output/n).read_bytes()).hexdigest(),h)
  with self.assertRaisesRegex(ValueError,'new directory'):enrich.enrich(source,self.p,review,output)

if __name__=='__main__':unittest.main()
