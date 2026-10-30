<?php
declare(strict_types=1);
/** Opt-in destructive test, isolated disposable MySQL schema only. */
if (PHP_SAPI !== 'cli') exit(1);
if (getenv('AIV_TEST_ALLOW_DESTRUCTIVE') !== 'YES') {fwrite(STDERR,"SKIP: set AIV_TEST_ALLOW_DESTRUCTIVE=YES only on an empty disposable database\n");exit(2);}
if (!extension_loaded('pdo_mysql')) {fwrite(STDERR,"SKIP: pdo_mysql extension not installed\n");exit(2);}
$dsn=getenv('AIV_TEST_DSN');$user=getenv('AIV_TEST_USER')?:'';$pass=getenv('AIV_TEST_PASSWORD')?:'';
if (!$dsn || !str_contains($dsn,'dbname=aivisiory_test_')) {fwrite(STDERR,"REFUSED: DSN must target aivisiory_test_* database\n");exit(2);}
$db=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET time_zone = "+00:00"');
foreach (['seo_jobs','seo_check_limits','project_memberships','projects','tenant_memberships','project_urls'] as $t) $db->exec("DROP TABLE IF EXISTS `$t`");
$db->exec('CREATE TABLE project_urls (id BIGINT UNSIGNED PRIMARY KEY, project_id BIGINT UNSIGNED NOT NULL,tenant_id BIGINT UNSIGNED NOT NULL,url VARCHAR(2048) NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE tenant_memberships (tenant_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,revoked_at DATETIME NULL, PRIMARY KEY (tenant_id,user_id)) ENGINE=InnoDB');
$db->exec('CREATE TABLE projects (id BIGINT UNSIGNED PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB');
$db->exec('CREATE TABLE project_memberships (tenant_id BIGINT UNSIGNED NOT NULL,project_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,revoked_at DATETIME NULL,PRIMARY KEY(tenant_id,project_id,user_id)) ENGINE=InnoDB');
$db->exec('CREATE TABLE seo_check_limits (scope_key CHAR(64) NOT NULL,window_start BIGINT UNSIGNED NOT NULL,request_count INT UNSIGNED NOT NULL, PRIMARY KEY(scope_key,window_start)) ENGINE=InnoDB');
$db->exec(file_get_contents(__DIR__.'/../../sql/013_seo_jobs.sql'));
$db->exec("INSERT INTO tenant_memberships (tenant_id,user_id) VALUES(1,1),(2,2)");
$db->exec("INSERT INTO projects VALUES(1,1),(2,2)");
$db->exec("INSERT INTO project_memberships (tenant_id,project_id,user_id) VALUES(1,1,1),(2,2,2)");
$db->exec("INSERT INTO project_urls VALUES(1,1,1,'https://example.com/'),(2,2,2,'https://example.org/')");
require_once __DIR__.'/../../src/Seo/SeoJobQueue.php';
require_once __DIR__.'/../../src/Seo/PageCheckLimiter.php';
use AIVisiory\Seo\SeoJobQueue as Q;
use AIVisiory\Seo\PageCheckLimiter as L;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
$a=Q::enqueue($db,1,1,1,1);$b=Q::enqueue($db,1,1,1,1);check($a===$b,'duplicate enqueue returns same active job');
check(Q::activeJob($db,2,2,1)===null,'tenant isolation on active jobs');
check(Q::summary($db,1,1,1)['queued']===1,'tenant-scoped summary');
$token=bin2hex(random_bytes(32));$job=Q::claim($db,$token);check((int)$job['id']===$a,'claim returns expected job');
check(Q::summary($db,1,1,1)['running']===1,'running summary');
$slot=Q::acquireWorkerSlot($db,1);check($slot!==null,'advisory worker lock');Q::releaseWorkerSlot($db,$slot);
$db->beginTransaction();Q::assertLease($db,$a,$token);Q::finish($db,$a,$token,42,null);$db->commit();
check(Q::status($db,1,1,1,$a)['status']==='completed','completion');
try{Q::finish($db,$a,$token,43,null);throw new RuntimeException('stale worker accepted');}catch(RuntimeException $e){check($e->getMessage()==='JOB_LEASE_LOST','stale worker rejected');}
L::reserve($db,1,1,1);
try{L::reserve($db,1,1,1);throw new RuntimeException('quota bypass');}catch(RuntimeException $e){check($e->getMessage()==='SEO_CHECK_RATE_LIMIT','URL per-minute limit');}
check((int)$db->query('SELECT SUM(request_count) FROM seo_check_limits')->fetchColumn()===3,'rejected limit does not consume quota');
try{Q::enqueue($db,1,1,2,1);throw new RuntimeException('cross tenant enqueue allowed');}catch(RuntimeException $e){check($e->getMessage()==='FORBIDDEN','cross-tenant enqueue blocked');}
// Revocation must deny both new and existing jobs, including the deduplication fast path.
$db->exec("UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=1 AND project_id=1 AND user_id=1");
try{Q::enqueueLimited($db,1,1,1,1);throw new RuntimeException('revoked membership accepted');}catch(RuntimeException $e){check($e->getMessage()==='FORBIDDEN','revoked project membership blocked');}
$db->exec("UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=1 AND project_id=1 AND user_id=1");
$db->exec("UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=1 AND user_id=1");
try{Q::enqueue($db,1,1,1,1);throw new RuntimeException('revoked tenant accepted');}catch(RuntimeException $e){check($e->getMessage()==='FORBIDDEN','revoked tenant membership blocked');}
echo "MySQL integration tests passed\n";
