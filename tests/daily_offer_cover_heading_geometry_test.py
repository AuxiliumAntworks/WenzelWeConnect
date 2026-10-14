"""Assert actual PDF coordinates and preserved content, using synthetic PDF fixtures."""
import json, pathlib, subprocess, sys, xml.etree.ElementTree as ET
root=pathlib.Path(sys.argv[1]);ns='{http://www.w3.org/1999/xhtml}'
def pages(name):
    tree=ET.fromstring(subprocess.check_output(['pdftotext','-bbox',str(root/(name+'.pdf')),'-']))
    return [[(e.text,tuple(round(float(e.get(k)),3) for k in ['xMin','yMin','xMax','yMax'])) for e in pg.findall('.//'+ns+'word')] for pg in tree.findall('.//'+ns+'page')]
def remaining(words):
    words=list(words)
    i=next(i for i,w in enumerate(words) if w[0] in ('Angebot','ANGEBOT'))
    assert words[i+1][0]=='W-2026-123'
    del words[i:i+2]
    return words
for case in ['standard','long','empty','escaped','tenant-combined','tenant-separate']:
    before,after=pages(case+'-before'),pages(case+'-after')
    assert len(before)==len(after),case
    assert remaining(before[0])==remaining(after[0]),'Moved unrelated cover text: '+case
    assert before[1:]==after[1:],'Changed following pages: '+case
    for word in after[0][:2]: assert abs(word[1][0]*25.4/72-20)<.05,word
    assert abs(after[0][0][1][1]*25.4/72-15)<.5
annual=pages('standard-annual')[0];daily=pages('standard-after')[0]
assert daily[0][0]=='ANGEBOT' and annual[0][0]=='ANGEBOT'
for a,b in zip(annual[:2],daily[:2]):
    assert abs(a[1][0]-b[1][0])<.01 and abs(a[1][1]-b[1][1])<.2,'Heading position differs from annual'
def heading_fonts(name):
    import io
    raw=subprocess.check_output(['pdftohtml','-xml','-hidden','-f','1','-l','1','-i','-stdout',str(root/(name+'.pdf')),'-'])
    xml=ET.fromstring(raw)
    specs={font.get('id'):font.attrib for font in xml.findall('.//fontspec')}
    rows=[]
    for label in ('ANGEBOT','W-2026-123'):
        entry=next(node for node in xml.findall('.//text') if ''.join(node.itertext())==label)
        rows.append((label,tuple(entry.get(key) for key in ('top','left','width','height')),
                     tuple(specs[entry.get('font')].get(key) for key in ('size','family','color')),
                     bool(entry.find('b') is not None)))
    return rows
assert heading_fonts('standard-annual')==heading_fonts('standard-after'), 'Annual/daily heading typography differs'
native_fonts=heading_fonts('native-heading-top')
annual_fonts=heading_fonts('standard-annual')
assert [(row[0],row[2][0],row[3]) for row in native_fonts]==[(row[0],row[2][0],row[3]) for row in annual_fonts], 'Native fallback heading case, size or weight differs from annual'
custom=pages('custom-after')[0][0]
assert abs(custom[1][0]*25.4/72-26)<.05 and abs(custom[1][1]*25.4/72-18)<.5
native=pages('native-heading-top');old=pages('native-combined')
assert len(native)==len(old)
old_remaining,new_remaining=remaining(old[0]),remaining(native[0])
assert len(old_remaining)==len(new_remaining),'Native remaining cover content changed'
for previous,current in zip(old_remaining,new_remaining):
    assert previous[0]==current[0] and previous[1][0]==current[1][0] and previous[1][2]==current[1][2], 'Native remaining cover text moved horizontally'
    shift=0 if previous[1][1]>800 else 6*72/25.4  # shared page footer stays fixed
    assert abs(current[1][1]-previous[1][1]-shift)<.02, 'Native remaining cover did not move 6 mm'
    assert abs(current[1][3]-previous[1][3]-shift)<.02, 'Native remaining cover height changed'
assert native[1:]==old[1:],'Native following pages changed'
assert abs(native[0][0][1][0]*25.4/72-20)<.05
assert native[0][1][1][3]+3 < new_remaining[0][1][1], 'Native heading and title overlap'
print(json.dumps({'heading_left_mm':daily[0][1][0]*25.4/72,'heading_top_mm':daily[0][1][1]*25.4/72,'number_top_mm':daily[1][1][1]*25.4/72,'unchanged_other_text_positions':True,'unchanged_following_pages':True},indent=2))
print('PASS: actual mPDF/native geometry, preserved cover content and following pages, annual coordinates, saved custom position.')
