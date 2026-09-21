#!/usr/bin/env python3
"""Verify a generated local link through the actual authenticated detail route."""
import json, runpy, subprocess
from pathlib import Path
from urllib.parse import urlsplit
repo=Path(__file__).resolve().parents[1]
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
# The foundation installer checks ownership, synthetic markers and socket-only DB.
code='ob_start();require '+json.dumps(str(repo/'tools/local-test/prepare-tenant-foundation.php'))+';ob_end_clean();require '+json.dumps(str(repo/'app/bootstrap.php'))+';$_ENV["APP_ENV"]="local";$_ENV["TENANT_OFFER_READS"]="1";echo App\\Services\\ApplicationUrlService::offer($pdo,["HTTP_HOST"=>"attacker.example.test"],1);'
url=subprocess.check_output(['php','-r',code],text=True)
p=urlsplit(url)
assert p.scheme=='http' and p.netloc=='127.0.0.1:8088' and p.query=='id=1&tenant=1',url
status,_,page,_=s['get'](p.path+'?'+p.query)
assert status==200 and 'Angebot' in page,(status,page[:150])
assert s['get'](p.path+'?id=1&tenant=2')[0] in (403,404)
print('Generated offer URL: guarded local DB, hostile Host ignored, real authenticated detail opens, foreign tenant denied.')
