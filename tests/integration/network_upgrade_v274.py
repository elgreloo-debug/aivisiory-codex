"""Populated025 ->026, preserving credentials/wallet/local results; exact disposable fixture only."""
import json,os,pathlib,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2];dsn=os.getenv('AIV_TEST_UPGRADE_DSN','')
if os.getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!='YES' or not re.search(r'^mysql:.*(?:^|;)dbname=aivisiory_test_upgrade(?:;|$)',dsn):
 print('SKIP: explicit disposable upgrade schema required');raise SystemExit(77)
env=os.environ.copy();env.update(AIVISIORY_DSN=dsn,AIVISIORY_DB_USER=os.getenv('AIV_TEST_USER',''),AIVISIORY_DB_PASSWORD=os.getenv('AIV_TEST_PASSWORD',''))
def php(code):
 p=subprocess.run(['php'],cwd=ROOT,env=env,input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,text=True,capture_output=True,check=True);return json.loads(p.stdout)
query='echo json_encode(["hashes"=>$db->query("SELECT id,password_hash FROM users ORDER BY id")->fetchAll(),"wallets"=>$db->query("SELECT id,available_cents,reserved_cents FROM wallet_accounts ORDER BY id")->fetchAll(),"reports"=>$db->query("SELECT id,report_json FROM local_page_reports ORDER BY id")->fetchAll()]);'
before=php(query)
assert php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn());')==25
for _ in range(2):subprocess.run(['php','scripts/migrate.php','--apply','--to=026'],cwd=ROOT,env=env,text=True,capture_output=True,check=True)
after=php(query)
rows=[{'test':'026 applied and repeat skipped','status':'PASS' if php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn());')==26 else 'FAIL'},{'test':'existing passwords balances and local reports byte-for-byte preserved','status':'PASS' if before==after and before['reports'] else 'FAIL'},{'test':'network table starts empty, no fabricated results','status':'PASS' if php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM network_analysis_runs")->fetchColumn());')==0 else 'FAIL'}]
out=ROOT/'audit/v274';out.mkdir(parents=True,exist_ok=True);(out/'network_upgrade.json').write_text(json.dumps({'cases':rows},indent=2));print(json.dumps(rows));raise SystemExit(any(x['status']!='PASS' for x in rows))
