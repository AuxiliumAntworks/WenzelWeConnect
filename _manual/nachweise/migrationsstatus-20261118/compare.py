import json,re,collections
R=json.load(open('replay.json')); final=R['final']; M=R['migrations']
for m in M.values():
    for f in ('added','removed','changed'):
        if isinstance(m[f],list): m[f]={}
prod={}
for r in json.load(open('tables.json'))['rows']: prod['T|'+r['t']]=r['ty']
for r in json.load(open('cols_all.json')): prod['C|%s|%s'%(r['t'],r['c'])]='%s|%s|%s'%(r['ty'],r['n'],r['d'] if r['d'] is not None else '∅')
for r in json.load(open('idx.json'))['rows']: prod['I|%s|%s'%(r['t'],r['i'])]='%s|%s'%(r['u'],r['cs'])
for r in json.load(open('cons.json'))['rows']:
    if r['ty'] in ('FOREIGN KEY','CHECK'): prod['K|%s|%s'%(r['t'],r['k'])]=r['ty']
for r in json.load(open('refs.json'))['rows']: prod['R|%s|%s'%(r['t'],r['k'])]='%s|%s|%s'%(r['d'],r['u'],r['r'])
for r in json.load(open('checks.json'))['rows']: prod['X|%s|%s'%(r['t'],r['k'])]=r['c']
pidx=collections.defaultdict(set)
for k,v in prod.items():
    if k[0]=='I': t=k.split('|')[1]; pidx[t].add(v)
def norm_def(d): return d.replace("'",'') if d else d
res={}
for name,m in M.items():
    items={}
    for k,v in list(m['added'].items()): items[k]=v
    for k,(a,b) in m['changed'].items(): items[k]=b
    # only items that survive unchanged to the final state
    surv={k:v for k,v in items.items() if final.get(k)==v}
    ok=[];miss=[];diff=[]
    for k,v in surv.items():
        if k[0]=='C' and k.split('|')[1] in ('schema_migrations',): continue
        p=prod.get(k)
        if p is None:
            if k[0]=='I':
                t=k.split('|')[1]
                if v in pidx[t]: ok.append(k+' (anderer Indexname)'); continue
            if k[0]=='K':
                # check checks maybe named differently
                pass
            miss.append(k)
        elif k[0]=='C':
            lt,ln,ld=v.split('|',2); pt,pn,pd=p.split('|',2)
            if lt==pt and ln==pn: ok.append(k)
            else: diff.append((k,v,p))
        elif k[0] in 'IRX' and p!=v: diff.append((k,v,p))
        else: ok.append(k)
    # removed items that should not exist in prod
    rem=[k for k in m['removed'] if k not in final and k in prod]
    res[name]=dict(n=len(surv),ok=len(ok),miss=miss,diff=diff,rem=rem,errors=len(m['errors']),kinds=m['kinds'])
json.dump(res,open('compare.json','w'),indent=1,ensure_ascii=False)
full=[k for k,v in res.items() if v['n'] and not v['miss'] and not v['diff'] and not v['rem']]
part=[k for k,v in res.items() if v['n'] and (v['miss'] or v['diff'] or v['rem'])]
none=[k for k,v in res.items() if not v['n'] and not v['rem']]
print('struktur vollständig:',len(full),' mit Abweichung:',len(part),' ohne überlebende Strukturwirkung:',len(none))
for k in part:
    v=res[k]; print('\n##',k,'ok',v['ok'],'/',v['n'])
    for x in v['miss'][:12]: print('  FEHLT',x)
    if len(v['miss'])>12: print('  ... +',len(v['miss'])-12)
    for x in v['diff'][:8]: print('  ABW',x)
    for x in v['rem'][:8]: print('  SOLLTE WEG',x)
