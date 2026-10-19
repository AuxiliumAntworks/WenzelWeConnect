"""Compare complete synthetic legacy/internal/public PDFs, including embedded files."""
import hashlib,json,subprocess,tempfile
from pathlib import Path
from PIL import Image,ImageChops

root=Path(__file__).resolve().parents[1]
directory=root/'evidence/pdf'
checks=[]
for prefix in ['0','1','0-attachments','1-attachments']:
    pages={};attachments={}
    for kind in ['legacy','tenant','public']:
        pdf=directory/f'{prefix}-{kind}.pdf'
        subprocess.run(['/opt/homebrew/bin/pdftoppm','-r','95','-png',str(pdf),str(pdf.with_suffix(''))],check=True,capture_output=True)
        pages[kind]=sorted(directory.glob(f'{prefix}-{kind}-*.png'))
        assert len(pages[kind])==(2 if 'attachments' in prefix else 1)
        info=subprocess.check_output(['/opt/homebrew/bin/pdfinfo',str(pdf)],text=True)
        assert 'Encrypted:       yes' in info
        if 'attachments' in prefix:
            with tempfile.TemporaryDirectory(prefix='weconnect-pdf-attachments-',dir='/private/tmp') as temp:
                subprocess.run(['/opt/homebrew/bin/pdfdetach','-saveall','-o',temp,str(pdf)],check=True,capture_output=True)
                attachments[kind]={file.name:hashlib.sha256(file.read_bytes()).hexdigest() for file in Path(temp).iterdir()}
                assert len(attachments[kind])==2
    for kind in ['tenant','public']:
        for before,after in zip(pages['legacy'],pages[kind]):
            a=Image.open(before).convert('RGB');b=Image.open(after).convert('RGB')
            assert a.size==b.size and ImageChops.difference(a,b).getbbox() is None,(before,after)
        checks.append(f'pixel-identical {prefix}/{kind}: {len(pages[kind])} pages')
    if attachments:
        assert attachments['legacy']==attachments['tenant']==attachments['public']
        checks.append(f'embedded attachment bytes identical {prefix}')
result={'passed':checks,'encrypted':True,'synthetic_only':True}
(directory/'visual-comparison.json').write_text(json.dumps(result,indent=2))
print(json.dumps(result))
