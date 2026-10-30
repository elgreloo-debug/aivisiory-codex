#!/usr/bin/env python3
"""Upgrade populated v268 schema (001..023) to 024 without losing existing accounts."""
import json,os,pathlib,re,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2];dsn=os.getenv('AIV_TEST_UPGRADE_DSN','')
if os.getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!='YES' or not dsn.startswith('mysql:') or not re.search(r'(?:^|;)dbname=aivisiory_test_upgrade(?:;|$)',dsn[6:]):
 print('SKIP: separate empty aivisiory_test_upgrade database and destructive test opt-in required');raise SystemExit(77)
env=os.environ.copy();env['AIVISIORY_DSN']=dsn;env['AIVISIORY_DB_USER']=os.getenv('AIV_TEST_USER','');env['AIVISIORY_DB_PASSWORD']=os.getenv('AIV_TEST_PASSWORD','');env['AIV_UPGRADE_PASSWORD']='Upgrade-'+os.urandom(16).hex()
def php(code):
 p=subprocess.run(['php'],cwd=ROOT,env=env,input='<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();'+code,text=True,capture_output=True,check=True);return json.loads(p.stdout)
if php('echo json_encode((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn());')!=0:raise RuntimeError('Upgrade test requires EMPTY disposable schema')
def migrate(*args):subprocess.run(['php','scripts/migrate.php',*args],cwd=ROOT,env=env,capture_output=True,text=True,check=True)
migrate('--apply','--to=023')
before=php('$db->prepare("INSERT INTO tenants(name) VALUES(?)")->execute(["Upgrade fixture"]);$t=(int)$db->lastInsertId();$hash=password_hash(getenv("AIV_UPGRADE_PASSWORD"),PASSWORD_DEFAULT);$db->prepare("INSERT INTO users(email,password_hash) VALUES(?,?)")->execute(["upgrade@example.invalid",$hash]);$u=(int)$db->lastInsertId();$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)")->execute([$t,$u,"owner"]);$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,?,1234)")->execute([$u,"USD"]);echo json_encode(["hash"=>$hash,"user"=>$u,"tenant"=>$t]);')
migrate('--apply','--to=024');migrate('--apply','--to=024')
after=php('require "src/Auth.php";$identity=\\AIVisiory\\Auth\\Auth::login($db,"upgrade@example.invalid",getenv("AIV_UPGRADE_PASSWORD"));$q=$db->query("SELECT password_hash,email_verification_required,email_verified_at,credentials_version FROM users WHERE email=\'upgrade@example.invalid\'");$r=$q->fetch();$r["balance"]=(int)$db->query("SELECT available_cents FROM wallet_accounts WHERE user_id=".$identity["user_id"])->fetchColumn();$r["identity"]=$identity;$r["migrations"]=(int)$db->query("SELECT COUNT(*) FROM schema_migrations")->fetchColumn();echo json_encode($r);')
checks=[('existing password hash preserved',before['hash']==after['password_hash']),('existing account can log in without forced email verification',int(after['email_verification_required'])==0 and after['identity']['user_id']==before['user']),('existing wallet balance preserved',after['balance']==1234),('session credentials version initialized',int(after['credentials_version'])==1),('24 migrations and repeat application',after['migrations']==24)]
rows=[{'test':n,'status':'PASS' if ok else 'FAIL'} for n,ok in checks];p=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v269');p.mkdir(parents=True,exist_ok=True);(p/'account_upgrade.json').write_text(json.dumps({'cases':rows},indent=2)+'\n');print(json.dumps(rows));raise SystemExit(any(not ok for _,ok in checks))
