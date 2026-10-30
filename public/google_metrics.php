<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleConnections.php';require_once __DIR__.'/../src/Google/GoogleMetrics.php';require_once __DIR__.'/../src/Google/PageMetricsScope.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Google\GoogleMetrics;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 SessionGuard::touch();$id=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$type=$_POST['source']??null;
 if(!$project||!is_string($type)||!in_array($type,['GSC','GA4'],true))throw new \RuntimeException('INVALID_REQUEST');
 $days=filter_var($_POST['days']??28,FILTER_VALIDATE_INT);if(!in_array($days,[7,28,90],true))throw new \RuntimeException('INVALID_RANGE');
 $compare=($_POST['compare']??'')==='1';
 $organicFlag=$_POST['organic_only']??'0';
 if(!is_string($organicFlag)||!in_array($organicFlag,['0','1'],true))throw new \RuntimeException('INVALID_ORGANIC_FLAG');
 $organic=$organicFlag==='1';
 if($organic&&$type!=='GA4')throw new \RuntimeException('INVALID_ORGANIC_SOURCE');
 $urlId=isset($_POST['url_id'])?filter_var($_POST['url_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):null;
 if(isset($_POST['url_id'])&&$urlId===false)throw new \RuntimeException('INVALID_URL_ID');
 // Organic Search is a page-scoped GA4 filter, never a project-wide metric.
 if($organic&&$urlId===null)throw new \RuntimeException('ORGANIC_REQUIRES_PAGE');
 $data=$urlId===null?GoogleMetrics::fetch(Db::connect(),$id['tenant_id'],$id['user_id'],$project,$type,$days,$compare):GoogleMetrics::fetchPage(Db::connect(),$id['tenant_id'],$id['user_id'],$project,$urlId,$type,$days,$compare,$organic);
 echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(\Throwable $e){error_log('Google metrics: '.get_class($e).' '.$e->getMessage());http_response_code(400);echo json_encode(['status'=>'NEEDS_CONNECTION','error'=>'Данные недоступны. Проверьте подключение и разрешения Google.'],JSON_UNESCAPED_UNICODE);}
