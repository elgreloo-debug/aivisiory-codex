<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleConnections.php';require_once __DIR__.'/../src/Google/GoogleMetrics.php';require_once __DIR__.'/../src/Google/PageMetricsScope.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Google\GoogleMetrics;
use AIVisiory\Google\GoogleReadFailure;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 $db=SessionGuard::touchAndConnect();$id=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);session_write_close();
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
 $data=$urlId===null?GoogleMetrics::fetch($db,$id['tenant_id'],$id['user_id'],$project,$type,$days,$compare):GoogleMetrics::fetchPage($db,$id['tenant_id'],$id['user_id'],$project,$urlId,$type,$days,$compare,$organic);
 echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(\Throwable $e){
 $code=match($e->getMessage()){
  'UNAUTHENTICATED','SESSION_EXPIRED'=>401,
  'FORBIDDEN','CSRF_INVALID'=>403,
  'METHOD_NOT_ALLOWED'=>405,
  'INVALID_REQUEST','INVALID_RANGE','INVALID_ORGANIC_FLAG','INVALID_ORGANIC_SOURCE','INVALID_URL_ID','ORGANIC_REQUIRES_PAGE'=>400,
  default=>GoogleReadFailure::status($e->getMessage()),
 };
 if($code===405)header('Allow: POST');
 if($code===503)error_log('Google metrics: '.get_class($e));
 http_response_code($code);
 echo json_encode(['status'=>$code===409?'NEEDS_CONNECTION':'ERROR','error'=>match($code){
  401=>'SESSION_EXPIRED',403=>'FORBIDDEN',405=>'METHOD_NOT_ALLOWED',400=>'INVALID_REQUEST',
  409=>'NEEDS_CONNECTION',429=>'GOOGLE_QUOTA',default=>'METRICS_UNAVAILABLE',
 }],JSON_THROW_ON_ERROR);
}
