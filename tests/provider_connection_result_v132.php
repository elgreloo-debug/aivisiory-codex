<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderProfiles.php';
require_once __DIR__.'/../src/Platform/ProviderConnectionResult.php';
use AIVisiory\Platform\ProviderConnectionResult as R;
foreach(['groq','anthropic','dataforseo','google','paypal'] as $provider){
 foreach([401=>'AUTH_INVALID',403=>'ACCESS_DENIED',429=>'RATE_LIMITED',402=>'PAYMENT_REQUIRED',500=>'PROVIDER_UNAVAILABLE',302=>'UNEXPECTED_REDIRECT',400=>'PROBE_REJECTED'] as $status=>$code){
  $r=R::fromHttp($provider,$status);assert($r['status']==='error');assert($r['code']===$code);assert($r['authenticated']===false);
 }
 foreach([200,201,204] as $status){$r=R::fromHttp($provider,$status);assert($r['status']==='not_tested');assert($r['authenticated']===false);}
 foreach(['timeout','dns','tls','connection','arbitrary injected secret'] as $err){$r=R::fromHttp($provider,0,$err);assert($r['connection_tested']===false);assert(!str_contains($r['message'],'injected'));}
}
try{R::fromHttp('unknown',200);assert(false);}catch(InvalidArgumentException $e){assert($e->getMessage()==='UNKNOWN_PROVIDER');}
try{R::fromHttp('groq',700);assert(false);}catch(InvalidArgumentException $e){assert($e->getMessage()==='INVALID_HTTP_STATUS');}
echo "Provider HTTP classification v132 passed\n";
