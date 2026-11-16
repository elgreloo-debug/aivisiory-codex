<?php
declare(strict_types=1);
namespace AIVisiory\Http;
require_once __DIR__.'/../Operations/WebTemporaryStorageHealth.php';
require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';
require_once __DIR__.'/../ServiceWorkbench/BatchImportText.php';
use AIVisiory\Operations\WebTemporaryStorageHealth;
use AIVisiory\ServiceWorkbench\{PilotLimits,BatchImportText};
/** Pre-session refusal for selected write routes only. No deletion or capacity reservation. */
final class TemporaryStorageGate {
 public static function check(mixed $locale='en'):void {
  try{if(!PilotLimits::enabled()||!WebTemporaryStorageHealth::inspect()['requires_attention'])return;}catch(\Throwable $e){/* Invalid policy must fail closed without exposing configuration. */}
  $lang=BatchImportText::locale($locale);http_response_code(503);header('Retry-After: 60');
  echo json_encode(['error'=>'SERVICE_UNAVAILABLE','message'=>BatchImportText::message('SERVICE_UNAVAILABLE',$lang),'language'=>$lang],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  exit;
 }
}
