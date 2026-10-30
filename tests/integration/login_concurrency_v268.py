#!/usr/bin/env python3
"""Concurrent failed-password attempts must not exceed the shared database limit."""
import json,os,pathlib,re,secrets,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2]
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',os.getenv('AIVISIORY_DSN','')[6:]):
 print('SKIP: disposable database required');raise SystemExit(77)
digest=secrets.token_hex(32)
setup='require "src/Db.php";require "src/LoginGuard.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();$digest=hex2bin($argv[1]);'
worker=setup+'try{\\AIVisiory\\Security\\LoginGuard::attempt($db,$digest,static function():array{usleep(100000);throw new RuntimeException("WRONG_PASSWORD");});}catch(Throwable $e){echo json_encode(["error"=>$e->getMessage()]);}'
ps=[subprocess.Popen(['php','-r',worker,digest],cwd=ROOT,text=True,stdout=subprocess.PIPE,stderr=subprocess.PIPE) for _ in range(8)]
results=[json.loads(p.communicate(timeout=15)[0]) for p in ps]
verify=setup+'$q=$db->prepare("SELECT COUNT(*) FROM login_attempts WHERE identity_digest=?");$q->execute([$digest]);$count=(int)$q->fetchColumn();$db->prepare("DELETE FROM login_attempts WHERE identity_digest=?")->execute([$digest]);echo json_encode(["count"=>$count]);'
p=subprocess.run(['php','-r',verify,digest],cwd=ROOT,text=True,capture_output=True,check=True);count=json.loads(p.stdout)['count']
rows=[{'test':'8 concurrent attempts: exactly 5 password checks and 3 throttled','status':'PASS' if sum(x['error']=='WRONG_PASSWORD' for x in results)==5 and sum(x['error']=='TOO_MANY_ATTEMPTS' for x in results)==3 else 'FAIL'},{'test':'exactly 5 failed attempts persisted','status':'PASS' if count==5 else 'FAIL'}]
out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v268');out.mkdir(parents=True,exist_ok=True);(out/'login_concurrency.json').write_text(json.dumps({'cases':rows},indent=2)+'\n');print(json.dumps(rows));raise SystemExit(any(x['status']=='FAIL' for x in rows))
