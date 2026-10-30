<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderProtocolContracts.php';
use AIVisiory\Platform\ProviderProtocolContracts as C;
$n=0;
foreach(C::CONTRACTS as $id=>$c){
 if(!str_contains($c['host'],'.') || $c['method']==='' || $c['path'][0]!=='/')throw new RuntimeException('bad contract '.$id);$n++;
 $body=array_fill_keys($c['request'],'x');C::validateRequest($id,$body);$n++;
 $resp=array_fill_keys($c['response'],'x');C::validateResponse($id,$resp);$n++;
 try{C::validateRequest($id,[]);throw new RuntimeException('missing request accepted');}catch(InvalidArgumentException $e){$n++;}
 if($c['response']===[]){C::validateResponse($id,[]);$n++;}else{try{C::validateResponse($id,[]);throw new RuntimeException('missing response accepted');}catch(InvalidArgumentException $e){$n++;}}
 if(C::retryDecision($id,429,false,false))throw new RuntimeException('unsafe retry');$n++;
 $safeReadOnly=in_array($id,['google_gsc','google_ga4','pagespeed'],true);
 if(C::retryDecision($id,429,true,false)!==$safeReadOnly)throw new RuntimeException('provider retry policy mismatch');$n++;
 if(C::retryDecision($id,401,true,true))throw new RuntimeException('auth retry accepted');$n++;
}
echo "PASS {$n} offline protocol checks across ".count(C::CONTRACTS)." provider APIs\n";
