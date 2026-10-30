<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderProfiles.php';
use AIVisiory\Platform\ProviderProfiles as P;
function reject129(callable $f):void {try{$f();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Expected rejection');}
assert(P::validate('groq',['api_key'=>'12345678','base_url'=>'https://api.groq.com/openai/v1'])['api_key']==='12345678');
assert(P::validate('groq',['api_key'=>''],['api_key'=>'abcdefgh'])['api_key']==='abcdefgh');
reject129(fn()=>P::validate('groq',['extra'=>'bad']));
reject129(fn()=>P::validate('groq',['api_key'=>'short']));
reject129(fn()=>P::validate('groq',['base_url'=>'https://127.0.0.1/']));
reject129(fn()=>P::validate('groq',['base_url'=>'https://localhost/']));
reject129(fn()=>P::validate('groq',['base_url'=>'https://api.groq.com.evil.net/']));
reject129(fn()=>P::validate('groq',['base_url'=>'https://api.groq.com:8443/']));
reject129(fn()=>P::validate('groq',['base_url'=>'http://api.groq.com/']));
reject129(fn()=>P::validate('paypal',['environment'=>'production']));
assert(P::completeness('paypal',['client_id'=>'id','client_secret'=>'abcdefgh','environment'=>'sandbox'])['configured']===true);
assert(P::completeness('google',['client_id'=>'id'])['missing']===['client_secret','redirect_uri']);
assert(P::completeness('groq',['api_key'=>'abcdefgh'])['connection_tested']===false);
echo "provider_profile_hardening_v129 OK\n";
