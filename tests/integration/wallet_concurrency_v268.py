#!/usr/bin/env python3
"""Real multi-process reserve races; exact wallet/ledger state, no external requests."""
import json,os,pathlib,re,secrets,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):
 print('SKIP: disposable database required');raise SystemExit(77)
def php(code):
 p=subprocess.run(['php'],input='<?php require "src/Db.php"; require "src/Finance/WalletReservationRepository.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,cwd=ROOT,text=True,capture_output=True,check=True);return json.loads(p.stdout)
email='wallet-race-'+secrets.token_hex(12)+'@example.invalid'
uid=php('$db->prepare("INSERT INTO users(email) VALUES(?)")->execute(['+json.dumps(email)+']);echo json_encode((int)$db->lastInsertId());')
wid=php(f'$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,\'USD\',1000)")->execute([{uid}]);echo json_encode((int)$db->lastInsertId());')
snapshot=json.dumps({'currency':'USD','service_id':'seo_audit','client_price_cents':400,'price_status':'ESTIMATE_VERIFIED_INPUTS'})
def race(keys):
 ps=[subprocess.Popen(['php',str(ROOT/'scripts/concurrent_wallet_worker_v226.php'),str(uid),key,'400',snapshot],cwd=ROOT,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) for key in keys]
 out=[]
 for p in ps:
  stdout,stderr=p.communicate(timeout=20)
  try: result=json.loads(stdout)
  except json.JSONDecodeError: result={'ok':False,'error':'INVALID_WORKER_OUTPUT','stdout':stdout,'stderr':stderr,'exit_code':p.returncode}
  if p.returncode and 'exit_code' not in result: result['exit_code']=p.returncode
  out.append(result)
 return out
rows=[]
def check(name,ok,details=None):rows.append({'test':name,'status':'PASS' if ok else 'FAIL',**({'details':details} if details is not None else {})})
try:
 same=race(['race:'+secrets.token_hex(16)]*8)
 same_ok=all(x.get('ok') for x in same) and len({x.get('operation_id') for x in same})==1 and sum(not x.get('replayed') for x in same)==1
 check('8 connections: one reservation and 7 replays',same_ok,None if same_ok else same)
 successful=next((x for x in same if x.get('ok') and x.get('operation_id')),None)
 if successful:
  op=successful['operation_id'];php(f'echo json_encode(\\AIVisiory\\Finance\\WalletReservationRepository::cancel($db,{uid},{op}));')
 distinct=race(['race:'+secrets.token_hex(16) for _ in range(4)])
 check('overspend race: exactly 2 successful reservations',sum(x.get('ok',False) for x in distinct)==2)
 check('overspend race: only insufficient balance errors',all(x.get('ok') or x.get('error')=='INSUFFICIENT_FUNDS' for x in distinct))
 state=php(f'echo json_encode($db->query("SELECT available_cents,reserved_cents,(SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id={wid}) AS ledger_events FROM wallet_accounts WHERE id={wid}")->fetch());')
 check('exact balances and ledger after races',int(state['available_cents'])==200 and int(state['reserved_cents'])==800 and int(state['ledger_events'])==4)
finally:
 php(f'$db->beginTransaction();$db->prepare("DELETE FROM wallet_ledger WHERE wallet_id=?")->execute([{wid}]);$db->prepare("DELETE FROM billable_operations WHERE wallet_id=?")->execute([{wid}]);$db->prepare("DELETE FROM wallet_accounts WHERE id=?")->execute([{wid}]);$db->prepare("DELETE FROM users WHERE id=?")->execute([{uid}]);$db->commit();echo "null";')
p=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v268');p.mkdir(parents=True,exist_ok=True);(p/'wallet_concurrency.json').write_text(json.dumps({'cases':rows},indent=2)+'\n');print(json.dumps(rows));raise SystemExit(any(x['status']=='FAIL' for x in rows))
