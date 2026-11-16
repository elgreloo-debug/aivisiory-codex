<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Text.php';
use AIVisiory\ServiceWorkbench\Text;
$n=0;$reference=array_keys(Text::errors('en'));sort($reference);
foreach(['en','ru','ua'] as $lang){$messages=Text::errors($lang);$keys=array_keys($messages);sort($keys);if($keys!==$reference)throw new RuntimeException('ERROR_KEY_PARITY');$n++;
 foreach($messages as $key=>$value){if(!is_string($value)||trim($value)===''||!mb_check_encoding($value,'UTF-8')||preg_match('/^[A-Z][A-Z0-9_]+$/D',$value))throw new RuntimeException('HUMAN_ERROR_MESSAGE_REQUIRED');$n++;}}
if(Text::errors('ua')!==Text::errors('uk'))throw new RuntimeException('UA_ALIAS_DRIFT');$n++;
echo json_encode(['status'=>'PASS','checks'=>$n,'keys_per_locale'=>count($reference),'scope'=>'Complete ServiceWorkbench client error dictionary EN/RU/UA anduk alias;not all site translations']).PHP_EOL;
