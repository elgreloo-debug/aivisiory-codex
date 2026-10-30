<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderProfiles.php';
require_once __DIR__.'/../src/Platform/ProviderConnectionResult.php';
require_once __DIR__.'/../src/Platform/ProviderLiveProbe.php';
use AIVisiory\Platform\ProviderLiveProbe as P;
$a=P::plan('groq',['api_key'=>'example-secret-key']);
assert($a['url']==='https://api.groq.com/openai/v1/models');
assert(str_contains($a['headers'][0],'Bearer example-secret-key'));
$b=P::plan('anthropic',['api_key'=>'example-secret-key']);
assert(str_contains($b['url'],'api.anthropic.com'));
try{P::plan('paypal',['client_id'=>'test-id','client_secret'=>'test-secret']);assert(false);}catch(InvalidArgumentException $e){assert($e->getMessage()==='LIVE_PROBE_NOT_SUPPORTED');}
assert(str_contains(file_get_contents(__DIR__.'/../sql/021_provider_live_probe_status.sql'),"'connected'"));
echo "Provider live probe v133 passed\n";
