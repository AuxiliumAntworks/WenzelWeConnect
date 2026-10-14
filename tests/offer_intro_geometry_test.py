#!/usr/bin/env python3
"""Check actual PDF coordinates for the annual introduction in both renderers."""
import argparse
import subprocess
from xml.etree import ElementTree


def words(path, page=2):
    data = subprocess.check_output(['pdftotext', '-bbox-layout', '-f', str(page), '-l', str(page), path, '-'])
    root = ElementTree.fromstring(data)
    return [
        (node.text or '', {key: float(node.attrib[key]) for key in ('xMin', 'yMin', 'yMax')})
        for node in root.iter('{http://www.w3.org/1999/xhtml}word')
    ]


def first(items, text):
    return next(box for word, box in items if word == text)


def millimetres(points):
    return points * 25.4 / 72


def check(path, title, start, end):
    items = words(path)
    labels = [box for word, box in items if word == 'Gültig']
    assert len(labels) == 2, (path, 'date labels')
    title_box = first(items, title)
    start_box = first(items, start)
    end_box = first(items, end)
    contact = first(items, 'Kontaktperson:')
    contact_name = first(items, 'Processor')
    contact_last = first(items, 'contact1@example.test')
    intro = first(items, 'Guten')
    assert abs(start_box['xMin'] - end_box['xMin']) < 0.2, (path, 'date values not aligned')
    assert abs(millimetres(start_box['xMin'] - title_box['xMin']) - 30) < 0.3, (path, 'date value indent')
    assert 9.5 < millimetres(labels[0]['yMin'] - title_box['yMax']) < 11.5, (path, 'title/date gap')
    assert 9.5 < millimetres(contact['yMin'] - labels[1]['yMax']) < 11.5, (path, 'date/contact gap')
    assert abs(contact_name['xMin'] - contact_last['xMin']) < 0.2, (path, 'contact continuation indent')
    assert abs(millimetres(contact_name['xMin'] - contact['xMin']) - 30) < 0.3, (path, 'contact label/value columns')
    assert 49.5 < millimetres(intro['yMin'] - contact_last['yMax']) < 51.5, (path, 'contact/text gap')
    assert not any(word in ('Sales', 'Two') for word, _ in items), (path, 'customer advisor on intro')


def check_heading_parity(path):
    cover = words(path, 1)
    intro = words(path, 2)
    for token in ('ANGEBOT', 'W-2026-123'):
        before = first(cover, token)
        after = first(intro, token)
        for key in ('xMin', 'yMin', 'yMax'):
            assert abs(before[key] - after[key]) < 0.2, (path, token, key)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('mpdf_directory')
    parser.add_argument('native_pdf')
    args = parser.parse_args()
    for variant in ('legacy', 'tenant'):
        check(f'{args.mpdf_directory}/annual-{variant}.pdf', 'Jahresoﬀerte', '01.01.2027', '31.12.2027')
        check_heading_parity(f'{args.mpdf_directory}/custom-position-{variant}.pdf')
    check(args.native_pdf, 'Logistik', '01.01.2027', '30.09.2026')
    print('PASS: cover/intro heading parity, aligned dates, 10 mm group gaps, 50 mm text gap and processor-only contact.')
