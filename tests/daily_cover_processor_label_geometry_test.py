import os, subprocess, tempfile
from pathlib import Path
from PIL import Image, ImageChops
root=Path(os.environ['SALES_MAIL_TEST_OUTPUT'])
with tempfile.TemporaryDirectory() as d:
    d=Path(d)
    for version in ['before','after']:
        subprocess.run(['pdftoppm','-scale-to','1500','-png',str(root/f'daily-label-{version}.pdf'),str(d/version)],check=True)
    before=sorted(d.glob('before-*.png'));after=sorted(d.glob('after-*.png'))
    assert len(before)==len(after) and len(before)>0
    for i,(a,b) in enumerate(zip(before,after)):
        bbox=ImageChops.difference(Image.open(a),Image.open(b)).getbbox()
        if i==0: assert bbox and bbox[0]>=70 and bbox[2]<245 and bbox[1]>=500 and bbox[3]<530, bbox
        else: assert bbox is None, bbox
native=subprocess.check_output(['pdftotext',str(root/'native-hidden.pdf'),'-']).decode()
assert 'Verantwortliche(r):' in native and 'Innendienst:' not in native
print('PASS: only requested label pixels changed; native label present')
