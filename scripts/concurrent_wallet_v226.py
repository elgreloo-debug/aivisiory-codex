#!/usr/bin/env python3
"""Run only against a seeded disposable test DB; no fixture auto-create."""
import json,os,subprocess,sys
from pathlib import Path
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or 'dbname=aivisiory_integration_test' not in os.getenv('AIVISIORY_DSN',''):
 print('SKIP: disposable MySQL database required');sys.exit(77)
user=os.getenv('AIVISIORY_TEST_WALLET_USER_ID','')
if not user.isdigit() or int(user)<1:
 print('SKIP: seed wallet with >=1000 cents and set AIVISIORY_TEST_WALLET_USER_ID');sys.exit(77)
root=Path(__file__).resolve().parents[1]
snapshot=json.dumps({'currency':'USD','service_id':'seo_audit','client_price_cents':400,'price_status':'ESTIMATE_VERIFIED_INPUTS'})
# Each process opens its own PDO connection. Two requests use identical idempotency key.
key='race:'+os.urandom(12).hex()
cmd=['php',str(root/'scripts/concurrent_wallet_worker_v226.php'),user,key,'400',snapshot]
procs=[subprocess.Popen(cmd,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) for _ in range(2)]
results=[]
for p in procs:
 out,err=p.communicate(timeout=20)
 try: results.append(json.loads(out.strip()))
 except Exception:results.append({'ok':False,'error':'non-json worker response'})
print(json.dumps({'workers':results}))
if not all(r.get('ok') for r in results) or len({r.get('operation_id') for r in results})!=1 or sum(not r.get('replayed') for r in results)!=1:
 print('FAIL: expected one new reservation and one idempotent replay');sys.exit(1)
print('PASS: two concurrent connections produced one operation; verify ledger and wallet balances separately')
