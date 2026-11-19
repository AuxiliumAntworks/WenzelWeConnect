import json,re
d=json.load(open('ins.json'))
pref=['setting_key','code','permission_key','key_name','role_key','slug','asset_key','rule_key','status_code']
def tuples(rest):
    out=[];i=0;n=len(rest)
    while i<n:
        while i<n and rest[i] in ' ,\n\t': i+=1
        if i>=n or rest[i]!='(': break
        depth=0;vals=[];cur='';q=False;i0=i
        while i<n:
            ch=rest[i]
            if q:
                if ch=="'" and i+1<n and rest[i+1]=="'": cur+="'";i+=2;continue
                if ch=='\\' and i+1<n: cur+=rest[i+1];i+=2;continue
                if ch=="'": q=False;i+=1;continue
                cur+=ch;i+=1;continue
            if ch=="'": q=True;cur+='\x00';i+=1;continue
            if ch=='(':
                depth+=1
                if depth>1: cur+=ch
                i+=1;continue
            if ch==')':
                depth-=1
                if depth==0: vals.append(cur.strip());i+=1;break
                cur+=ch;i+=1;continue
            if ch==',' and depth==1: vals.append(cur.strip());cur='';i+=1;continue
            cur+=ch;i+=1
        out.append(vals)
    return out
checks=[];manual={}
for mig,sts in d.items():
    for s in sts:
        if s['t'].startswith('#'): manual.setdefault(mig,[]).append(s['t']+' '+s['sql'][:150]); continue
        if s['mode']!='VALUES': manual.setdefault(mig,[]).append('INSERT-SELECT '+s['t']+' '+s['rest'][:150]); continue
        key=[c for c in pref if c in s['cols']]
        tl=tuples(s['rest'])
        ok=False
        for vals in tl:
            if len(vals)!=len(s['cols']) or not key: continue
            conds=[]
            for k in key[:2]:
                v=vals[s['cols'].index(k)]
                if v.startswith('\x00'): v=v[1:].replace("'","''"); conds.append(f"{k}='{v}'")
                elif re.fullmatch(r'-?\d+',v): conds.append(f"{k}={v}")
            if conds: checks.append((mig,s['t'],' AND '.join(conds))); ok=True
        if not ok: manual.setdefault(mig,[]).append('INSERT? '+s['t']+' '+','.join(s['cols'])[:120])
json.dump({'checks':checks,'manual':manual},open('datachecks.json','w'),ensure_ascii=False,indent=1)
print(len(checks),'automatische Prüfungen;',len(manual),'Migrationen mit manuellen Teilen')
chunks=[checks[i:i+150] for i in range(0,len(checks),150)]
for ci,ch in enumerate(chunks):
    q=' UNION ALL '.join(f"SELECT {ci*150+i} i, (SELECT COUNT(*) FROM `{t}` WHERE {c}) n" for i,(m,t,c) in enumerate(ch))
    open(f'ins_check_{ci}.sql','w').write(q)
