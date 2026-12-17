<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/PageCheckLimiter.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Seo\PageCheckLimiter;use AIVisiory\Seo\SeoJobQueue;
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {$db=SessionGuard::touchAndConnect();$i=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
$p=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$u=filter_var($_POST['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$p||!$u)throw new InvalidArgumentException('INVALID_SELECTION');
if(!ProjectRepository::activeProject($db,$i['tenant_id'],$i['user_id'],$p)||!Security::urlAccess($db,$i['tenant_id'],$p,$u))throw new RuntimeException('FORBIDDEN');
// Duplicate enqueues return the existing active job; rate limiting remains enforced
// for new requests. Stable URL-row lock inside enqueue prevents concurrent duplicates.
$id=SeoJobQueue::enqueueLimited($db,$i['tenant_id'],$p,$u,$i['user_id']);
http_response_code(202);echo json_encode(['status'=>'queued','job_id'=>$id,'charged'=>false]);
}catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){$m=$e->getMessage(); $status=in_array($m,['SEO_CHECK_RATE_LIMIT','PROJECT_QUEUE_LIMIT','PROJECT_QUEUE_BUSY'],true)?429:Security::errorCode($e);
 http_response_code($status===500?503:$status);
 echo json_encode(['error'=>match($status){429=>'SEO_CHECK_RATE_LIMIT',401=>'UNAUTHENTICATED',403=>'FORBIDDEN',default=>'QUEUE_UNAVAILABLE'}]);}
