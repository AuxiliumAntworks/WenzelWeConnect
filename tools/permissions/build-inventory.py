#!/usr/bin/env python3
"""Offline evidence inventory: routes + literal form actions; no runtime/DB access."""
import json,re,subprocess,hashlib
from pathlib import Path
from datetime import date
root=Path(__file__).resolve().parents[2]
rows=json.loads(subprocess.check_output(['php',str(root/'tools/permissions/read-routes.php')],cwd=root))
functions={}
for row in rows:
    key=row['controller'].split('\\')[-1]+'.'+row['handler']
    if key not in functions:
        path=Path('app/Http/Controller')/(row['controller'].split('\\')[-1]+'.php')
        source=(root/path).read_text(); match=re.search(r'function\s+'+re.escape(row['handler'])+r'\s*\(',source)
        functions[key]={'id':key,'source':str(path),'line':source[:match.start()].count('\n')+1 if match else None,'routes':[]}
    functions[key]['routes'].append(row)
actions=[]
for path in sorted((root/'app/Views').rglob('*.php')):
    source=path.read_text();seen=set()
    for match in re.finditer(r'<(?:input|button)\b[^>]*>',source):
        tag=match.group()
        name=re.search(r'''name=["'](action|[a-z_]+_action)["']''',tag)
        value=re.search(r'''value=["']([a-zA-Z][a-zA-Z0-9_.-]*)["']''',tag)
        if not name or not value or (name[1],value[1]) in seen:continue
        seen.add((name[1],value[1]))
        actions.append({'source':str(path.relative_to(root)),'line':source[:match.start()].count('\n')+1,'field':name[1],'value':value[1]})
branches=[]
for directory in ['app/Http/Controller','app/Services','app/Http']:
    paths=(root/directory).glob('*.php') if directory=='app/Http' else (root/directory).rglob('*.php')
    for path in sorted(paths):
        source=path.read_text();seen=set()
        for match in re.finditer(r"\$action\s*(?:===|==)\s*['\"]([a-zA-Z][a-zA-Z0-9_.-]*)['\"]",source):
            if match[1] in seen:continue
            seen.add(match[1]);branches.append({'source':str(path.relative_to(root)),'line':source[:match.start()].count('\n')+1,'value':match[1]})
output={'backend_action_branches':branches,'schema_version':1,'captured_date':date.today().isoformat(),'route_source_sha256':hashlib.sha256((root/'app/Http/routes.php').read_bytes()).hexdigest(),'route_registrations':len(rows),'handler_count':len(functions),'literal_form_actions':len(actions),'functions':sorted(functions.values(),key=lambda x:x['id']),'form_actions':actions,'limits':['Router access is not the full controller/service authorization.','Literal form actions are evidence, not proof of reachability; dynamic actions and view/service branches require the linked review.','No user grants, role defaults or production changes are applied.']}
dest=root/'_docs/mandantenfaehigkeit/funktionsinventar.json'
dest.write_text(json.dumps(output,ensure_ascii=False,indent=2)+'\n')
print(f'{len(rows)} routes; {len(functions)} handlers; {len(actions)} literal form actions -> {dest.relative_to(root)}')
