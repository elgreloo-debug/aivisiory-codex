<?php
declare(strict_types=1);
/** Non-destructive environment gate: does not execute migrations or call external APIs. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$extensions=['pdo_mysql','dom','mbstring','curl'];
$ext=[];
foreach ($extensions as $name) $ext[$name]=extension_loaded($name);
$dsn=getenv('AIVISIORY_DSN') ?: '';
$database=['configured'=>str_starts_with($dsn,'mysql:'),'connected'=>false,'query_ok'=>false];
if ($ext['pdo_mysql'] && $database['configured']) {
 try {
  require_once __DIR__.'/../src/Db.php';
  $pdo=\AIVisiory\Infrastructure\Db::connect();
  $database['connected']=true;
  $database['query_ok']=(string)$pdo->query('SELECT 1')->fetchColumn()==='1';
 } catch (Throwable $e) { $database['error_class']=get_class($e); }
}
$groq=['key_configured'=>is_string(getenv('GROQ_API_KEY')) && getenv('GROQ_API_KEY')!=='','curl_ready'=>$ext['curl'],'live_request_executed'=>false];
$ready=!in_array(false,$ext,true) && $database['query_ok'];
echo json_encode(['version'=>'v175','php'=>PHP_VERSION,'extensions'=>$ext,'database'=>$database,'groq'=>$groq,'integration_environment_ready'=>$ready,'note'=>'Live Groq is never called by this gate. Run separate opt-in smoke only with secure key.'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
exit($ready?0:77);
