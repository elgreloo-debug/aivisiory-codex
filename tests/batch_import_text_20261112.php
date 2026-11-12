<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\ServiceWorkbench\BatchImportText as T;
$n=0;$keys=null;
foreach(['en','ru','uk','ua'] as $lang){
 $d=T::dictionary($lang);if($keys!==null&&array_keys($d)!==$keys)throw new RuntimeException('locale key mismatch');$keys=array_keys($d);$n++;
 foreach(['UNAUTHENTICATED','FORBIDDEN','NOT_FOUND','INVALID_JSON','REQUEST_TOO_LARGE','IMPORT_NOT_FOUND','IMPORT_EXPIRED','IMPORT_NOT_OPEN','IMPORT_ACTIVE_LIMIT','IMPORT_REPLAY_CONFLICT','IMPORT_SEQUENCE_CONFLICT','IMPORT_COMPLETION_CONFLICT','DUPLICATE_IMPORT_ROW','IMPORT_TOTAL_LIMIT','RATE_LIMIT','METHOD_NOT_ALLOWED','UNKNOWN_IMPORT_FIELD','SERVICE_UNAVAILABLE','SYNTHETIC_UNRECOGNIZED_CODE'] as $code){
  $m=T::message($code,$lang);if(trim($m)===''||preg_match('//u',$m)!==1||str_contains($m,$code))throw new RuntimeException('untranslated '.$code);$n++;
 }
}
if(T::dictionary('ua')!==T::dictionary('uk')||T::locale(['ru'])!=='en')throw new RuntimeException('locale normalization');$n++;
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Import error messages and locale parity, unknown-code fallback']).PHP_EOL;
