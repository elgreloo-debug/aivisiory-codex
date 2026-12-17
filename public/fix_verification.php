<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
require_once __DIR__.'/../src/Seo/FixVerification.php';
require_once __DIR__.'/../src/Seo/RecommendationTimeline.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\PageCheckHistory;
use AIVisiory\Seo\FixVerification;
use AIVisiory\Seo\RecommendationTimeline;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $urlId=filter_var($_GET['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project||!$urlId)throw new \InvalidArgumentException('INVALID_SELECTION');
 $db=Db::connect();
 if(!Security::projectAccess($db,$identity['tenant_id'],$identity['user_id'],$project)||!Security::urlAccess($db,$identity['tenant_id'],$project,$urlId))throw new \RuntimeException('FORBIDDEN');
 $active=$db->prepare('SELECT id FROM projects WHERE tenant_id=? AND id=? AND archived_at IS NULL');
 $active->execute([$identity['tenant_id'],$project]);
 if(!$active->fetchColumn())throw new \RuntimeException('FORBIDDEN');
 $pair=PageCheckHistory::latestPair($db,$identity['tenant_id'],$project,$urlId);
 if(count($pair)<2){echo json_encode(['status'=>'INSUFFICIENT_HISTORY','verified'=>[],'unresolved'=>[]]);exit;}
 $result=FixVerification::verify($pair[0],$pair[1]);
 $history=PageCheckHistory::recentSnapshots($db,$identity['tenant_id'],$project,$urlId,20);
 $timeline=RecommendationTimeline::build($history);
 // Check authorization again before emitting potentially sensitive report metadata.
 if(!Security::projectAccess($db,$identity['tenant_id'],$identity['user_id'],$project)||!Security::urlAccess($db,$identity['tenant_id'],$project,$urlId))throw new \RuntimeException('FORBIDDEN');
 echo json_encode(['status'=>'COMPARABLE','verification'=>$result,'timeline'=>$timeline],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
}catch(\InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(\Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===500?'VERIFICATION_UNAVAILABLE':($code===403?'FORBIDDEN':($code===401?'UNAUTHENTICATED':'INVALID_REQUEST'))]);}
