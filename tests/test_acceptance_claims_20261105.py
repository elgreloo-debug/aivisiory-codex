from pathlib import Path
import copy,importlib.util,json
p=Path(__file__).resolve().parents[1]/'scripts/acceptance_claims.py';spec=importlib.util.spec_from_file_location('claims',p);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
s={'x':{'local_gates':{'g':'NOT_FULLY_ACCEPTED'}}};f={'A01':{'source_contract':'NOT_FULLY_ACCEPTED'}};base={'sha256':{'e.json':'x','spec.md':'s','review.md':'r'},'criterion_claims':[{'kind':'service','id':'x','gate':'g','status':'PARTIAL','evidence':['e.json']}]};n=0
def check(ok):
 global n
 assert ok
 n+=1
ss=copy.deepcopy(s);m.apply_claims(ss,f,base,False);check(ss==s);m.apply_claims(ss,f,base,True);check(ss['x']['local_gates']['g']=='PARTIAL')
for changes in [{'status':'PASS'},{'evidence':['unhashed']},{'id':'unknown'},{'gate':'unknown'},{'kind':'unknown'}]:
 bad=copy.deepcopy(base);bad['criterion_claims'][0].update(changes)
 try:m.apply_claims(copy.deepcopy(s),copy.deepcopy(f),bad,True);raise AssertionError('invalid accepted')
 except ValueError:check(True)
full=copy.deepcopy(base);full['criterion_claims'][0].update(status='PASS',scope='FULL_LOCAL_GATE',specification='spec.md',independent_review='review.md');ss=copy.deepcopy(s);m.apply_claims(ss,f,full,True);check(ss['x']['local_gates']['g']=='PASS')
factor=copy.deepcopy(base);factor['criterion_claims'][0].update(kind='factor',id='A01',gate='source_contract');ff=copy.deepcopy(f);m.apply_claims(s,ff,factor,True);check(ff['A01']['source_contract']=='PARTIAL')
print(json.dumps({'status':'PASS','assertions':n}))
