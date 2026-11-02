import importlib.util,json,pathlib,tempfile,unittest
from unittest.mock import patch,MagicMock
spec=importlib.util.spec_from_file_location('fetch_ndw',pathlib.Path(__file__).resolve().parents[1]/'tools/toll-network/fetch-ndw-2026.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class Tests(unittest.TestCase):
 def test_fixed_public_sources_only(self):
  with tempfile.TemporaryDirectory() as tmp:
   output=pathlib.Path(tmp)/'public';opener=MagicMock();opener.open.return_value.__enter__.return_value.read.return_value=b'public fixture'
   with patch.object(m.urllib.request,'build_opener',return_value=opener):m.fetch(output)
   self.assertEqual(opener.open.call_count,6)
   for c in opener.open.call_args_list:self.assertTrue(c.args[0].startswith(m.BASE));self.assertEqual(c.kwargs['timeout'],30)
   self.assertFalse(json.loads((output/'ndw-source-download.json').read_text())['private_route_read'])
   with self.assertRaisesRegex(ValueError,'new directory'):m.fetch(output)
 def test_size_limit(self):
  with tempfile.TemporaryDirectory() as tmp,patch.dict(m.FILES,{'test.csv':('test.csv',2)},clear=True):
   opener=MagicMock();opener.open.return_value.__enter__.return_value.read.return_value=b'123'
   with patch.object(m.urllib.request,'build_opener',return_value=opener),self.assertRaisesRegex(ValueError,'exceeds limit'):m.fetch(pathlib.Path(tmp)/'public')
 def test_redirect(self):
  for url in ['http://maps.ndw.nu/file','https://example.invalid/file','https://maps.ndw.nu.example.invalid/file']:
   with self.assertRaisesRegex(ValueError,'Unexpected'):m.Redirect().redirect_request(None,None,302,'',{},url)
if __name__=='__main__':unittest.main()
