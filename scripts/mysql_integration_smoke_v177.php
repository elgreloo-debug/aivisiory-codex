<?php
declare(strict_types=1);
/** Real MySQL-compatible smoke: disposable DB only. All inserted rows rolled back. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$result=['version'=>'v177','status'=>'BLOCKED','checks'=>[]];
$dsn=(string)(getenv('AIVISIORY_DSN')?:'');
if (getenv('AIVISIORY_DISPOSABLE_DB')!=='YES' || !str_starts_with($dsn,'mysql:') || !extension_loaded('pdo_mysql')) {
 $result['reason']='DISPOSABLE_MYSQL_CONNECTION_NOT_CONFIGURED';
 echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n"; exit(77);
}
require_once __DIR__.'/../src/Db.php';
try {
 $db=\AIVisiory\Infrastructure\Db::connect();
 $version=(string)$db->query('SELECT VERSION()')->fetchColumn();
 if (!\AIVisiory\Infrastructure\MySqlServerPolicy::accepts($version,(string)$db->query('SELECT @@version_comment')->fetchColumn())) throw new RuntimeException('MYSQL_SERVER_VERSION_UNSUPPORTED');
 $result['server_version']=$version;
 $result['checks'][]='MYSQL_VENDOR_VERIFIED';
 $dbName=(string)$db->query('SELECT DATABASE()')->fetchColumn();
 if ($dbName!=='aivisiory_integration_test') throw new RuntimeException('UNSAFE_DATABASE_NAME');
 $required=['schema_migrations','tenants','users','tenant_memberships','projects','project_memberships','project_urls','recommendations'];
 $stmt=$db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
 foreach ($required as $table) { $stmt->execute([$table]); if ((int)$stmt->fetchColumn()!==1) throw new RuntimeException('MISSING_TABLE_'.$table); }
 $result['checks'][]='MIGRATION_TABLES_PRESENT';
 $db->beginTransaction();
 try {
  $unique=bin2hex(random_bytes(8));
  $stmt=$db->prepare('INSERT INTO tenants(name) VALUES(?)'); $stmt->execute(['Integration '.$unique]); $tenant=(int)$db->lastInsertId();
  $stmt=$db->prepare('INSERT INTO users(email,password_hash) VALUES(?,?)'); $stmt->execute([$unique.'@example.invalid',password_hash($unique,PASSWORD_DEFAULT)]); $user=(int)$db->lastInsertId();
  $stmt=$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)'); $stmt->execute([$tenant,$user,'owner']);
  $stmt=$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)'); $stmt->execute([$tenant,$unique.'.example.invalid']); $project=(int)$db->lastInsertId();
  $stmt=$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)'); $stmt->execute([$tenant,$project,$user]);
  $url='https://'.$unique.'.example.invalid/';
  $stmt=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,UNHEX(SHA2(?,256)))'); $stmt->execute([$tenant,$project,$url,$url]); $urlId=(int)$db->lastInsertId();
  $stmt=$db->prepare('INSERT INTO recommendations(tenant_id,project_id,url_id,finding_key,check_id,severity,priority_score,content_json) VALUES(?,?,?, ?,?,?,?,?)');
  $stmt->execute([$tenant,$project,$urlId,hash('sha256',$url),'title_missing','high',85,json_encode(['finding'=>'test','action'=>'add title'],JSON_THROW_ON_ERROR)]);
  $query=$db->prepare('SELECT r.content_json FROM recommendations r JOIN project_urls u ON u.id=r.url_id AND u.tenant_id=r.tenant_id AND u.project_id=r.project_id WHERE r.tenant_id=? AND r.project_id=? AND r.url_id=?');
  $query->execute([$tenant,$project,$urlId]); $content=json_decode((string)$query->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
  if (($content['action']??null)!=='add title') throw new RuntimeException('RECOMMENDATION_READBACK_FAILED');
  $result['checks'][]='REGISTRATION_PROJECT_URL_RECOMMENDATION_WRITE_READ';
  $query->execute([$tenant+1,$project,$urlId]); if ($query->fetchColumn()!==false) throw new RuntimeException('TENANT_SCOPE_BROKEN');
  $result['checks'][]='TENANT_SCOPED_READ';
 } finally { $db->rollBack(); }
 $result['checks'][]='ROLLBACK_COMPLETE'; $result['status']='PASS';
} catch (Throwable $e) { $result['status']='FAIL'; $result['reason']=get_class($e); if (isset($db) && $db->inTransaction()) $db->rollBack(); }
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
exit($result['status']==='PASS'?0:1);
