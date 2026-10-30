"""Populated026 ->027, passwords/wallets/old reports unchanged, exact disposable fixture only."""
import json,os,pathlib,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2];dsn=os.getenv('AIV_TEST_UPGRADE_DSN','')
if os.getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!='YES' or not re.search(r'^mysql:.*(?:^|;)dbname=aivisiory_test_upgrade(?:;|$)',dsn):
 print('SKIP: explicit disposable upgrade schema required');raise SystemExit(77)
env=os.environ.copy();env.update(AIVISIORY_DSN=dsn,AIVISIORY_DB_USER=os.getenv('AIV_TEST_USER',''),AIVISIORY_DB_PASSWORD=os.getenv('AIV_TEST_PASSWORD',''))
def php(code):
 p=subprocess.run(['php'],cwd=ROOT,env=env,input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,text=True,capture_output=True,check=True);return json.loads(p.stdout)
query='echo json_encode(["hashes"=>$db->query("SELECT id,password_hash FROM users ORDER BY id")->fetchAll(),"wallets"=>$db->query("SELECT id,available_cents,reserved_cents FROM wallet_accounts ORDER BY id")->fetchAll(),"reports"=>$db->query("SELECT id,report_json FROM local_page_reports ORDER BY id")->fetchAll(),"network"=>(int)$db->query("SELECT COUNT(*) FROM network_analysis_runs")->fetchColumn()]);'
before=php(query);assert php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn());')==26
for _ in range(2):subprocess.run(['php','scripts/migrate.php','--apply','--to=027'],cwd=ROOT,env=env,text=True,capture_output=True,check=True)
after=php(query);rows=[{'test':'027 applied and repeat skipped','status':'PASS' if php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn());')==27 else 'FAIL'},{'test':'existing passwords wallets and local/network records preserved','status':'PASS' if before==after and before['reports'] else 'FAIL'},{'test':'page-set table initially empty, no fabricated observations','status':'PASS' if php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM page_set_reports")->fetchColumn());')==0 else 'FAIL'}]
out=ROOT/'audit/v275';out.mkdir(parents=True,exist_ok=True);(out/'page_set_upgrade.json').write_text(json.dumps({'cases':rows},indent=2));print(json.dumps(rows));raise SystemExit(any(x['status']!='PASS' for x in rows))
