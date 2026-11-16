"""Exact admission boundaries and invalid-sample rejection;no Docker/DB needed."""
import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'scripts'))
from local_capacity_budget_20261116 import load,assess
p=load();n=0
for profile in p['profiles']:
    sample={'total_bytes':8*1073741824,'free_bytes':8*1073741824,'free_inodes':10000}
    r=assess(p,profile,sample);assert r['admitted'];n+=1
    sample.update(free_bytes=r['required_bytes'],free_inodes=r['required_inodes']);assert assess(p,profile,sample)['admitted'];n+=1
    sample['free_bytes']-=1;assert not assess(p,profile,sample)['admitted'];n+=1
    sample['free_bytes']+=1;sample['free_inodes']-=1;assert not assess(p,profile,sample)['admitted'];n+=1
for sample in [{},{'total_bytes':0,'free_bytes':0,'free_inodes':10},{'total_bytes':10,'free_bytes':11,'free_inodes':10},{'total_bytes':10,'free_bytes':True,'free_inodes':10},{'total_bytes':10,'free_bytes':1,'free_inodes':-1},{'total_bytes':10,'free_bytes':1}]:
    r=assess(p,'apache_smoke',sample);assert not r['admitted'] and r['state']=='UNKNOWN';n+=1
sample={'total_bytes':100*1073741824,'free_bytes':100*1073741824,'free_inodes':10000};assert assess(p,'apache_smoke',sample)['reserve_bytes']==10*1073741824;n+=1
try:assess(p,'arbitrary_command',sample);raise AssertionError('unknown profile accepted')
except ValueError:n+=1
import copy
for key,value in [('reserve_bytes',1),('reserve_percent',9),('reserve_inodes',True),('version',True),('profiles',[])]:
    invalid=copy.deepcopy(p);invalid[key]=value
    try:load(invalid);raise AssertionError('invalid policy accepted')
    except ValueError:n+=1
invalid=copy.deepcopy(p);invalid['unexpected']='command'
try:load(invalid);raise AssertionError('unknown policy field accepted')
except ValueError:n+=1
import json
print(json.dumps({'status':'PASS','checks':n,'scope':'Pure local admission byte/inode boundaries,unknown samples,percentage reserve and profile allowlist'}))
