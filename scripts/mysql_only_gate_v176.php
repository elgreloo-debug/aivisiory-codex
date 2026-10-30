<?php
declare(strict_types=1);
/** Fail-closed MySQL-only check: verifies vendor and version, without modifying data. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$dsn = (string)(getenv('AIVISIORY_DSN') ?: '');
$result = ['version'=>'v176','mysql_only'=>true,'configured'=>str_starts_with($dsn,'mysql:'),
 'pdo_mysql'=>extension_loaded('pdo_mysql'),'connected'=>false,'vendor_verified'=>false,
 'server_version'=>null,'error'=>null];
if (!$result['configured'] || !$result['pdo_mysql']) {
 $result['error']='MYSQL_DSN_OR_PDO_MYSQL_MISSING';
} else {
 try {
  require_once __DIR__.'/../src/Db.php';
  $pdo=\AIVisiory\Infrastructure\Db::connect();
  $result['connected']=true;
  $version=(string)$pdo->query('SELECT VERSION()')->fetchColumn();
  $result['server_version']=$version;
  $comment=(string)$pdo->query('SELECT @@version_comment')->fetchColumn();
  $result['vendor_verified']=\AIVisiory\Infrastructure\MySqlServerPolicy::accepts($version,$comment);
  if (!$result['vendor_verified']) $result['error']='MYSQL_SERVER_VERSION_UNSUPPORTED';
  if ($result['vendor_verified'] && (string)$pdo->query('SELECT 1')->fetchColumn()!=='1') {
   $result['vendor_verified']=false; $result['error']='MYSQL_QUERY_FAILED';
  }
 } catch (Throwable $e) { $result['error']=get_class($e); }
}
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
exit($result['vendor_verified']?0:77);
