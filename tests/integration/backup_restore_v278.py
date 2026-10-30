"""Actual dump/restore drill on explicitly authorized disposable databases only."""
import json,os,pathlib,re,subprocess,tempfile
ROOT=pathlib.Path(__file__).resolve().parents[2]
dsn=os.getenv('AIVISIORY_DSN','')
if os.getenv('AIVISIORY_DISPOSABLE_DB')!='YES' or os.getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!='YES' or os.getenv('AIV_TEST_RESTORE_DATABASE')!='aivisiory_integration_restore_test' or not re.search(r'(?:^|;)dbname=aivisiory_integration_test(?:;|$)',dsn.removeprefix('mysql:')):
 print('SKIP: explicit disposable source and restore schema required');raise SystemExit(77)
parts=dict(p.split('=',1) for p in dsn.removeprefix('mysql:').split(';') if '=' in p)
if parts.get('host') not in ['127.0.0.1','localhost']:raise SystemExit('Disposable loopback database required')
client=os.getenv('AIV_TEST_MYSQL_CLIENT_BIN','mysql');dump=os.getenv('AIV_TEST_MYSQL_DUMP_BIN','mysqldump')
env=os.environ.copy();env['MYSQL_PWD']=os.getenv('AIVISIORY_DB_PASSWORD','')
args=['--no-defaults','-h'+parts['host'],'-P'+parts.get('port','3306'),'-u'+os.getenv('AIVISIORY_DB_USER','')]
target='aivisiory_integration_restore_test';created=False;canary=False;rows=[]
def sql(text):return subprocess.run([client,*args,'-e',text],env=env,capture_output=True,check=True)
def check(test,ok):
 rows.append({'test':test,'status':'PASS' if ok else 'FAIL'})
 if not ok:raise AssertionError(test)
def snapshot(database):
 e=env.copy();e['AIVISIORY_DSN']=dsn.replace('dbname=aivisiory_integration_test','dbname='+database)
 code='''<?php require "src/Db.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();$out=[];foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){$encoded=[];foreach($db->query('SELECT * FROM `'.str_replace('`','``',$table).'`')->fetchAll(PDO::FETCH_ASSOC) as $row){foreach($row as &$v)$v=$v===null?null:base64_encode((string)$v);unset($v);$encoded[]=json_encode($row,JSON_THROW_ON_ERROR);}sort($encoded,SORT_STRING);$out[$table]=['rows'=>count($encoded),'sha256'=>hash('sha256',implode("\\n",$encoded))];}ksort($out);echo json_encode($out,JSON_THROW_ON_ERROR);'''
 p=subprocess.run(['php'],cwd=ROOT,env=e,input=code,capture_output=True,text=True,check=True);return json.loads(p.stdout)
try:
 # Refuse to overwrite a pre-existing target or a colliding canary.
 existing=sql("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='"+target+"'").stdout
 check('restore target does not pre-exist',target.encode() not in existing)
 exists=sql("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='aivisiory_integration_test' AND TABLE_NAME='_aiv_restore_probe'").stdout
 check('canary name does not pre-exist',b'_aiv_restore_probe' not in exists)
 sql("CREATE TABLE aivisiory_integration_test._aiv_restore_probe(id INT PRIMARY KEY,cents BIGINT NOT NULL,label VARCHAR(80) CHARACTER SET utf8mb4 NOT NULL,raw_bytes VARBINARY(16)); INSERT INTO aivisiory_integration_test._aiv_restore_probe VALUES(1,101,'Перевірка восстановления',UNHEX('00FF0A'))");canary=True
 before=snapshot('aivisiory_integration_test');sql('CREATE DATABASE '+target+' CHARACTER SET utf8mb4');created=True
 with tempfile.TemporaryDirectory(prefix='aiv-backup-') as temp:
  path=pathlib.Path(temp)/'snapshot.sql'
  with path.open('wb') as f:subprocess.run([dump,*args,'--single-transaction','--skip-comments','aivisiory_integration_test'],env=env,stdout=f,stderr=subprocess.PIPE,check=True)
  check('actual transactional dump created',path.stat().st_size>0)
  with path.open('rb') as f:subprocess.run([client,*args,target],env=env,stdin=f,stdout=subprocess.PIPE,stderr=subprocess.PIPE,check=True)
  after=snapshot(target);check('all table row counts and canonical row hashes restored',before==after);check('cents unicode and binary canary restored',before['_aiv_restore_probe']==after['_aiv_restore_probe'])
 check('source database unchanged by restore',before==snapshot('aivisiory_integration_test'))
finally:
 if created:sql('DROP DATABASE '+target)
 if canary:sql('DROP TABLE aivisiory_integration_test._aiv_restore_probe')
 out=ROOT/os.getenv('AIVISIORY_AUDIT_DIR','audit/v278');out.mkdir(parents=True,exist_ok=True);(out/'backup_restore.json').write_text(json.dumps({'scope':'actual local disposable database dump and restore; target production MySQL and offsite recovery not certified','cases':rows},indent=2))
print(json.dumps(rows))
