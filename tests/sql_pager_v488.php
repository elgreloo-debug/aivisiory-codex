<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Pagination/SqlPager.php';

use AIVisiory\Pagination\SqlPager;

if(!in_array('sqlite',PDO::getAvailableDrivers(),true))throw new RuntimeException('PDO_SQLITE_REQUIRED');
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE projects(id INTEGER PRIMARY KEY,tenant_id INTEGER NOT NULL,hostname TEXT NOT NULL,created_at TEXT NOT NULL)');
$db->exec('CREATE TABLE tenant_memberships(tenant_id INTEGER NOT NULL,user_id INTEGER NOT NULL,revoked_at TEXT NULL,PRIMARY KEY(tenant_id,user_id))');
$db->exec('CREATE TABLE project_memberships(tenant_id INTEGER NOT NULL,project_id INTEGER NOT NULL,user_id INTEGER NOT NULL,revoked_at TEXT NULL,PRIMARY KEY(tenant_id,project_id,user_id))');
$db->exec("INSERT INTO tenant_memberships VALUES (1,10,NULL),(1,11,NULL),(1,12,'2026-01-01'),(2,10,NULL)");
$db->exec("INSERT INTO projects VALUES (101,1,'alpha.example','2026-01-01'),(102,1,'beta.example','2026-02-01'),(103,1,'other-member.example','2026-03-01'),(104,1,'revoked-member.example','2026-04-01'),(201,2,'other-tenant.example','2026-05-01')");
$db->exec("INSERT INTO project_memberships VALUES (1,101,10,NULL),(1,102,10,NULL),(1,103,11,NULL),(1,104,12,NULL),(2,201,10,NULL)");
$checks=0;$page=SqlPager::fetch($db,'projects',1,10,1,1,'newest');
if($page['total']!==2||$page['pages']!==2||count($page['rows'])!==1||$page['rows'][0]['hostname']!=='beta.example'||!$page['has_more'])throw new RuntimeException('USER_TENANT_PAGE_SCOPE_OR_ORDER_FAILED');$checks++;
$older=SqlPager::fetch($db,'projects',1,10,2,1,'oldest');
if($older['rows'][0]['hostname']!=='beta.example'||$older['has_more'])throw new RuntimeException('PAGINATION_OR_SORT_FAILED');$checks++;
$firstOldest=SqlPager::fetch($db,'projects',1,10,1,1,'oldest');
if($firstOldest['rows'][0]['hostname']!=='alpha.example')throw new RuntimeException('OLDEST_SORT_FAILED');$checks++;
$empty=SqlPager::fetch($db,'projects',1,11,1,20,'newest');
if($empty['total']!==1||$empty['rows'][0]['hostname']!=='other-member.example')throw new RuntimeException('MEMBER_SCOPE_FAILED');$checks++;
$none=SqlPager::fetch($db,'projects',1,10,1,20,'newest');
if(in_array('other-tenant.example',array_column($none['rows'],'hostname'),true)||in_array('revoked-member.example',array_column($none['rows'],'hostname'),true))throw new RuntimeException('CROSS_TENANT_OR_REVOKED_MEMBER_LEAK');$checks++;
$outOfRange=SqlPager::fetch($db,'projects',1,10,3,1,'newest');
if($outOfRange['rows']!==[]||$outOfRange['has_more']||$outOfRange['total']!==2)throw new RuntimeException('EMPTY_PAGE_FAILED');$checks++;
foreach([
 static fn()=>SqlPager::fetch($db,'gsc_queries_2026',1,10),
 static fn()=>SqlPager::fetch($db,'projects',0,10),
 static fn()=>SqlPager::fetch($db,'projects',1,0),
 static fn()=>SqlPager::fetch($db,'projects',1,10,1001),
 static fn()=>SqlPager::fetch($db,'projects',1,10,1,101),
 static fn()=>SqlPager::fetch($db,'projects',1,10,1,20,'hostname')
] as $i=>$call){$thrown=false;try{$call();}catch(\DomainException|\InvalidArgumentException){$thrown=true;}if(!$thrown)throw new RuntimeException('INPUT_GUARD_FAILED_'.$i);$checks++;}
echo 'PASS SqlPager v488 assertions='.$checks.PHP_EOL;
