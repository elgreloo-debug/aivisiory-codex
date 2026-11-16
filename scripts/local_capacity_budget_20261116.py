"""Conservative local-test admission,not a disk reservation or production quota."""
from pathlib import Path
import json,os
ROOT=Path(__file__).resolve().parents[1]
def integer(value,minimum,maximum):
    if type(value) is not int or not minimum<=value<=maximum:raise ValueError('INVALID_CAPACITY_POLICY')
    return value

def load(policy=None):
    if policy is None:policy=json.loads((ROOT/'config/local_capacity_budget_20261116.json').read_text())
    if not isinstance(policy,dict) or set(policy)!={'version','reserve_bytes','reserve_percent','reserve_inodes','profiles'} or type(policy['version']) is not int or policy['version']!=1:raise ValueError('INVALID_CAPACITY_POLICY')
    integer(policy['reserve_bytes'],1073741824,8589934592);integer(policy['reserve_percent'],10,50);integer(policy['reserve_inodes'],2048,1000000)
    if not isinstance(policy['profiles'],dict) or set(policy['profiles'])!={'apache_smoke','fresh_maximum','parallel_fresh_maximum','existing_worker_probe'}:raise ValueError('INVALID_CAPACITY_POLICY')
    for p in policy['profiles'].values():
        if not isinstance(p,dict) or set(p)!={'temporary_bytes','retained_bytes','journal_bytes','temporary_inodes'}:raise ValueError('INVALID_CAPACITY_POLICY')
        for key,value in p.items():integer(value,0,1000000 if key=='temporary_inodes' else 8589934592)
    return policy

def assess(policy,profile,sample):
    # Pure assessor also rejects impossible/unknown measurements and bool-as-integer.
    if profile not in policy['profiles']:raise ValueError('UNKNOWN_CAPACITY_PROFILE')
    try:
        total=integer(sample['total_bytes'],1,2**63-1);free=integer(sample['free_bytes'],0,total)
        inodes=integer(sample['free_inodes'],0,2**63-1)
    except (KeyError,ValueError,TypeError):return {'state':'UNKNOWN','admitted':False,'reason':'INVALID_CAPACITY_SAMPLE'}
    p=policy['profiles'][profile];reserve=max(policy['reserve_bytes'],(total*policy['reserve_percent']+99)//100)
    required=reserve+p['temporary_bytes']+p['retained_bytes']+p['journal_bytes'];required_inodes=policy['reserve_inodes']+p['temporary_inodes']
    return {'state':'READY' if free>=required and inodes>=required_inodes else 'INSUFFICIENT_CAPACITY','admitted':free>=required and inodes>=required_inodes,'profile':profile,'free_bytes':free,'required_bytes':required,'reserve_bytes':reserve,'free_inodes':inodes,'required_inodes':required_inodes,'policy':'Conservative bounded local test budget;no allocation,cleanup or production guarantee'}

def inspect(profile):
    p=load()
    try:
        s=os.statvfs(ROOT);sample={'free_bytes':s.f_bavail*s.f_frsize,'total_bytes':s.f_blocks*s.f_frsize,'free_inodes':s.f_favail}
    except OSError:sample={}
    return assess(p,profile,sample)

if __name__=='__main__':
    import argparse
    parser=argparse.ArgumentParser();parser.add_argument('--profile',choices=['apache_smoke','fresh_maximum','parallel_fresh_maximum','existing_worker_probe'],default='apache_smoke');args=parser.parse_args()
    result=inspect(args.profile);print(json.dumps(result,indent=2));raise SystemExit(0 if result['admitted'] else 2)
