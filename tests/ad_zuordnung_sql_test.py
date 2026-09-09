"""Exercise the delivered SQL's matching/selection using SQLite fixtures.

MySQL INSERT IGNORE and unary BINARY are adapted for SQLite. This verifies
selection semantics, not MySQL syntax or live database execution.
"""
import re
import sqlite3
import sys
from pathlib import Path

filename = sys.argv[1] if len(sys.argv) > 1 else 'ad_zuordnung2_bernhard_sardelic.sql'
sql = (Path(__file__).resolve().parents[1] / 'outputs' / filename).read_text()
is_pink = filename == 'ad_zuordnung_michael_pink.sql'
is_kurzmann = filename == 'ad_zuordnung_klaus_kurzmann.sql'
target_id = 14 if is_kurzmann else 4 if is_pink else 11
target_name = 'Klaus Kurzmann' if is_kurzmann else 'Michael Pink' if is_pink else 'Bernhard Sardelic'
assert sql.count("CONVERT(X'") == (40 if is_kurzmann else 106 if is_pink else 159 * (2 if filename == 'ad_zuordnung2_bernhard_sardelic.sql' else 4))
assert "BINARY '" + target_name + "'" in sql
assert 'candidate_count' not in sql
match = re.search(r'INSERT IGNORE INTO tmp_ad_match\s+SELECT.*?;\n', sql, re.S).group()
update = re.search(r'UPDATE customers c\s+.*?;\n', sql, re.S).group()
selection = update.replace('UPDATE customers c', 'SELECT DISTINCT c.id FROM customers c')
selection = selection.replace('SET c.default_sales_contact_id = w.id', '')
selection = selection.replace('BINARY ', '')

db = sqlite3.connect(':memory:')
db.create_function('REGEXP_REPLACE', 3, lambda value, pattern, replacement: re.sub(pattern, replacement, value) if value is not None else None)
db.executescript(f'''
CREATE TABLE customers (id INTEGER PRIMARY KEY, uid_number TEXT, default_sales_contact_id INTEGER);
CREATE TABLE wenzel_contacts (id INTEGER, name TEXT, is_active INTEGER, is_sales INTEGER);
CREATE TABLE tmp_ad_source (row_no INTEGER, registry TEXT);
CREATE TABLE tmp_ad_match (row_no INTEGER, customer_id INTEGER, PRIMARY KEY(row_no, customer_id));
INSERT INTO wenzel_contacts VALUES ({target_id}, '{target_name}', 1, {0 if is_kurzmann else 1}), ({99 if is_kurzmann else 14}, 'Anderer Kontakt', 1, 0);
INSERT INTO tmp_ad_source VALUES (1, 'ATU123'), (2, 'ATU123'), (3, ''), (4, 'ATU999');
INSERT INTO customers VALUES
    (1, 'ATU123', NULL), (2, 'atu 123', 7), (3, 'ATU123', {target_id}),
    (4, 'ATU456', 7), (5, '', 7), (6, NULL, 7);
''')
db.executescript(match.replace('INSERT IGNORE', 'INSERT OR IGNORE'))
assert db.execute('SELECT COUNT(*) FROM tmp_ad_match').fetchone()[0] == 6
if is_kurzmann:
    enable = re.search(r'UPDATE wenzel_contacts\s+.*?;\n', sql, re.S).group().replace('BINARY ', '')
    assert db.execute(selection).fetchall() == []
    db.executescript(enable)
    assert db.execute('SELECT id FROM wenzel_contacts WHERE is_sales=1').fetchall() == [(14,)]
    db.executescript(enable)
    assert db.execute('SELECT changes()').fetchone()[0] == 0
assert db.execute(selection).fetchall() == [(1,), (2,)]
# Every matching customer changes, including duplicate database UIDs;
# repeated CSV UIDs, empty/unmatched UIDs and already assigned rows are safe.
db.executemany(f'UPDATE customers SET default_sales_contact_id={target_id} WHERE id=?', db.execute(selection).fetchall())
assert db.execute(selection).fetchall() == []
assert db.execute(f'SELECT id FROM customers WHERE default_sales_contact_id={target_id} ORDER BY id').fetchall() == [(1,), (2,), (3,)]
assert f'w.id = {target_id}' in update
if not is_kurzmann:
    assert 'w.id = 14' not in update
db.execute('UPDATE customers SET default_sales_contact_id=7 WHERE id=1')
db.execute('UPDATE wenzel_contacts SET is_active=0')
assert db.execute(selection).fetchall() == []
db.execute('UPDATE wenzel_contacts SET is_active=1')
db.execute("UPDATE customers SET uid_number='CHANGED' WHERE id=1")
assert db.execute(selection).fetchall() == []
print('PASS: all UID matches, duplicates, normalization, blanks, repeat execution, inactive contact and changed UID')

if filename == 'ad_zuordnung2_bernhard_sardelic.sql' or is_pink or is_kurzmann:
    db.executescript('DELETE FROM customers; DELETE FROM tmp_ad_source; DELETE FROM tmp_ad_match;')
    db.executemany('INSERT INTO tmp_ad_source VALUES (?, ?)', [(1, 'ATU49975601'), (2, 'ATU49975601&#x20;')])
    variants = ['ATU49975601', 'ATU49975601&#x20;', 'ATU49975601&#32;',
                'ATU49975601&nbsp;', 'ATU49975601\u00a0', 'ATU 49975601',
                'ATU49975601&#xA0;', 'ATU49975601&amp;#x20;', 'atu49975601\t']
    db.executemany('INSERT INTO customers VALUES (?, ?, 7)', enumerate(variants, 1))
    db.executemany('INSERT INTO customers VALUES (?, ?, 7)', [(100, 'ATU49975602'), (101, 'ATU49975601X20'), (102, '&#x20;')])
    db.executescript(match.replace('INSERT IGNORE', 'INSERT OR IGNORE'))
    assert db.execute('SELECT COUNT(*) FROM tmp_ad_match').fetchone()[0] == 2 * len(variants)
    assert sorted(db.execute(selection).fetchall()) == [(i,) for i in range(1, len(variants) + 1)]
    print('PASS: ATU49975601&#x20; and other encoded whitespace match on both sides; different UIDs excluded')
