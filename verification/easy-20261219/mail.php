<?php
declare(strict_types=1);
use AIVisiory\Account\AccountText;
require_once __DIR__.'/../../src/Account/AccountText.php';
if(PHP_SAPI!=='cli')exit(77);
$seen=[];
foreach(['en'=>['24 hours','one hour'],'ru'=>['24 часа','один час'],'uk'=>['24 години','одну годину']] as $locale=>$times){
 $t=AccountText::get($locale);
 foreach(['verify','reset'] as $index=>$name){
  $message=$t["mail_{$name}_text"];
  if(!str_contains($message,$times[$index]))throw new RuntimeException($locale.' '.$name);
  foreach([$message,$t["mail_{$name}_subject"]] as $s){
   if(trim($s)===''||isset($seen[$s]))throw new RuntimeException('Missing or repeated translated text');
   $seen[$s]=true;
  }
 }
}
if(AccountText::get(AccountText::locale('ua'))!==AccountText::get('uk'))throw new RuntimeException('ua alias');
echo "PASS 6 mail templates, subject and expiry text, UA alias, no delivery\n";
