<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/LargeDatasetText.php';
use AIVisiory\ServiceWorkbench\LargeDatasetText as T;
$n=0;$sets=[];foreach(['en','ru','uk','ua'] as $lang){$d=T::dictionary($lang);$sets[]=array_keys($d['ui']);foreach(['LARGE_USER_QUOTA','LARGE_ACTIVE_QUOTA','LARGE_TOTAL_LIMIT','INVALID_DATASET_CURSOR','LARGE_REPLAY_CONFLICT','UNKNOWN_DATASET_FIELD','FORBIDDEN','CSRF_INVALID','LEGAL_HOLD','SERVICE_UNAVAILABLE','UNRECOGNIZED_SYNTHETIC_CODE'] as $code){$message=T::message($code,$lang);if($message===''||str_contains($message,$code)||!preg_match('//u',$message))throw new RuntimeException('untranslated error');$n++;}}if($sets[0]!==$sets[1]||$sets[1]!==$sets[2]||T::dictionary('ua')!==T::dictionary('uk'))throw new RuntimeException('locale parity');$n++;echo json_encode(['status'=>'PASS','assertions'=>$n])."\n";
