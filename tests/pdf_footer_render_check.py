"""Synthetic PDF layout regression. Requires PHP, mPDF and pdftotext; no network or production data."""
import os
from pathlib import Path
import subprocess
import tempfile
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
output = Path(os.environ.get('PDF_FOOTER_TEST_OUTPUT', tempfile.mkdtemp(prefix='weconnect-footer-pdf-')))
output.mkdir(parents=True, exist_ok=True)
for case in ('single', 'two', 'long', 'wide', 'empty'):
    result = subprocess.run(['php', 'tests/pdf_footer_render_test.php', case], cwd=root,
                            env={**os.environ, 'PDF_FOOTER_TEST_OUTPUT': str(output)}, capture_output=True, text=True)
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    for engine in ('mpdf', 'native'):
        pdf = output / f'{case}-{engine}.pdf'
        xml = pdf.with_suffix('.xml')
        subprocess.run(['pdftotext', '-bbox', str(pdf), str(xml)], check=True, capture_output=True)
        pages = ET.parse(xml).findall('.//{*}page')
        numbers = []
        for page in pages:
            words = page.findall('{*}word')
            assert any(w.text == 'Seite' for w in words), (pdf.name, 'pagination missing')
            for i, word in enumerate(words):
                assert 0 <= float(word.get('yMin')) < float(word.get('yMax')) <= float(page.get('height')), (pdf.name, 'clipped')
                if word.text == 'Inhalt':
                    numbers.append(int(words[i+1].text))
            body = [w for w in words if w.text == 'Inhalt']
            footer = [w for w in words if (w.text or '').startswith(('Fußzeile', 'Alle', 'WWW'))]
            if body and footer:
                assert max(float(w.get('yMax')) for w in body) < min(float(w.get('yMin')) for w in footer), (pdf.name, 'overlap')
            if case == 'wide':
                assert len(footer) > 1, (pdf.name, 'unspaced word did not wrap')
                assert all(float(w.get('xMax')) < 430 and float(w.get('yMax'))-float(w.get('yMin')) > 5 for w in footer), (pdf.name, 'footer compressed or escaped its column')
        assert numbers == list(range(1, 121)), (pdf.name, 'body lost or duplicated')
        print(f'PASS {pdf.name}: {len(pages)} pages, all body rows, pagination, bounds and footer clearance')
