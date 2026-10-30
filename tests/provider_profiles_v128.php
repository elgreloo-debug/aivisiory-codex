<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../src/Platform/ProviderVault.php';
require_once __DIR__.'/../src/Platform/ProviderProfiles.php';
use AIVisiory\Platform\ProviderProfiles as P;
use AIVisiory\Platform\ProviderVault as V;
putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY='.str_repeat('cd',32));
assert(count(P::FIELDS)===5);
foreach(P::FIELDS as $provider=>$fields){
 $input=[];foreach($fields as $field=>$type)$input[$field]=match($type){'secret'=>'example-secret-123','url'=>($field==='base_url'?['groq'=>'https://api.groq.com/openai/v1','anthropic'=>'https://api.anthropic.com','dataforseo'=>'https://api.dataforseo.com'][$provider]:'https://app.example.com/oauth/callback'),'environment'=>'sandbox',default=>'example-id'};
 $valid=P::validate($provider,$input);
 $cipher=P::seal($provider,$valid);assert(P::unseal($provider,$cipher)===$valid);
 assert(!str_contains($cipher,'example-secret'));
 $updates=[];foreach($fields as $field=>$type)if($type==='secret')$updates[$field]='';if(isset($fields['model']))$updates['model']='new-model';
 $updated=P::validate($provider,$updates,$valid);
 foreach($fields as $field=>$type)if($type==='secret')assert($updated[$field]==='example-secret-123');
}
assert(V::decrypt('groq',V::encrypt('groq','12345678'))==='12345678');
foreach([['google',['redirect_uri'=>'http://insecure.example'] ],['paypal',['environment'=>'production']],['groq',['api_key'=>['nested']]]] as [$p,$input]){
 try{P::validate($p,$input);assert(false);}catch(InvalidArgumentException $e){}
}
try{P::fields('unknown');assert(false);}catch(InvalidArgumentException $e){}
assert(is_file(__DIR__.'/../sql/019_platform_provider_profiles.sql'));
echo "Provider profiles offline tests passed\n";
