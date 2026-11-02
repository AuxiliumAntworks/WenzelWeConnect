import importlib.util, json, pathlib, tempfile, osmium, hashlib
root=pathlib.Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('builder',root/'tools/toll-network/build-road-index.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
with tempfile.TemporaryDirectory(prefix='toll-network-builder-') as tmp:
 p=pathlib.Path(tmp);source=p/'test.osm.pbf';rules=p/'rules.json';rules.write_text(json.dumps({'rules':[{'references':['A2']}]}))
 with osmium.SimpleWriter(str(source)) as w:
  for i in range(1,8):w.add_node(osmium.osm.mutable.Node(id=i,location=(.01*i,.01)))
  w.add_way(osmium.osm.mutable.Way(id=1,nodes=[1,2],tags={'highway':'motorway','ref':'A2'}))
  w.add_way(osmium.osm.mutable.Way(id=2,nodes=[2,3],tags={'highway':'motorway_link','ref':'A2'}))
  w.add_way(osmium.osm.mutable.Way(id=3,nodes=[3,4],tags={'highway':'motorway','ref':'A2'}))
  w.add_way(osmium.osm.mutable.Way(id=4,nodes=[3,4],tags={'highway':'residential','layer':'-1'}))
  w.add_way(osmium.osm.mutable.Way(id=5,nodes=[4,5],tags={'highway':'motorway','ref':'A2'}))
  w.add_way(osmium.osm.mutable.Way(id=6,nodes=[4,5],tags={'highway':'motorway','ref':'A999'}))
  w.add_way(osmium.osm.mutable.Way(id=7,nodes=[5,6],tags={'highway':'motorway_link','junction':'roundabout'}))
 module.build([source],rules,p/'out');m=json.loads((p/'out/manifest.json').read_text());rows=json.loads((p/'out/0_0.json').read_text())
 def row(a,b):return rows[module.edge_key([a,.01],[b,.01])]
 assert row(.01,.02)['kind']=='motorway'
 assert row(.02,.03)['kind']=='motorway_link'
 assert row(.03,.04)['kind']=='ambiguous','Free road on another level cannot be treated as motorway'
 assert row(.04,.05)['kind']=='ambiguous','Unsupported motorway reference cannot disappear before conflict check'
 assert row(.05,.06)['roundabout'] is True
 assert all(hashlib.sha256((p/'out'/name).read_bytes()).hexdigest()==sha for name,sha in m['files'].items())
 try:module.build([source],rules,p/'out')
 except ValueError:pass
 else:raise AssertionError('Must not overwrite active output')
 print('OK: 7 builder checks, main/link, exact overlap and unsupported reference conflicts, roundabout, manifest, immutable output.')
