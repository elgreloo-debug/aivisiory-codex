<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
require_once __DIR__.'/../src/Seo/ProjectEffectiveness.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\PageCheckHistory;
use AIVisiory\Seo\ProjectEffectiveness;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project)throw new \InvalidArgumentException('INVALID_PROJECT');
 $db=Db::connect();
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project))throw new \RuntimeException('FORBIDDEN');
 // Bounded, scoped selection. Only persisted URL records; no external API requests.
 $q=$db->prepare('SELECT id,url FROM project_urls WHERE tenant_id=:t AND project_id=:p ORDER BY id ASC LIMIT 25');
 $q->execute(['t'=>$identity['tenant_id'],'p'=>$project]);$histories=[];$skipped=0;
 foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row){
  $urlId=(int)$row['id'];
  if(!Security::urlAccess($db,$identity['tenant_id'],$project,$urlId))continue;
  $snapshots=PageCheckHistory::recentSnapshots($db,$identity['tenant_id'],$project,$urlId,20);
  if(!$snapshots)continue;
  $url=(string)$row['url'];
  // Avoid trusting DB URL labels over report identity; skip incompatible records.
  if(!isset($histories[$url]))$histories[$url]=$snapshots;else $skipped++;
 }
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project))throw new \RuntimeException('FORBIDDEN');
 $result=ProjectEffectiveness::summarize($histories);
 $result['scope']=['max_urls'=>25,'max_checks_per_url'=>20,'partial_possible'=>true,'duplicate_url_records_skipped'=>$skipped];
 echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
}catch(\InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(\Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===500?'EFFECTIVENESS_UNAVAILABLE':($code===403?'FORBIDDEN':($code===401?'UNAUTHENTICATED':'INVALID_REQUEST'))]);}
