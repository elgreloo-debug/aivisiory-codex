import sys,copy,json
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'scripts'))
from pilot_go_no_go_20261116 import evaluate
base={'status':'GO','publication_authorized':True,'customer_access_enabled':True,'accepted_services':['decline_detection'],'candidates':[{'service':'decline_detection','blockers':[]}]};n=0
assert evaluate(base)['decision']=='GO';n+=1
for k,v in [('status','NO_GO'),('publication_authorized',False),('customer_access_enabled',False),('accepted_services',[])]:
    c=copy.deepcopy(base);c[k]=v;assert evaluate(c)['decision']=='NO_GO';n+=1
c=copy.deepcopy(base);c['candidates'][0]['blockers']=['NEEDS_MANUAL'];assert evaluate(c)['decision']=='NO_GO';n+=1
for k,v in [('publication_authorized','YES'),('customer_access_enabled',1),('accepted_services',None),('candidates',[])]:
    c=copy.deepcopy(base);c[k]=v
    try:evaluate(c);raise AssertionError('invalid config accepted')
    except ValueError:n+=1
assert base['candidates'][0]['blockers']==[];n+=1
print(json.dumps({'status':'PASS','checks':n,'scope':'Each declared release gate blocks independently,malformed authorization rejected,no mutation'}))
