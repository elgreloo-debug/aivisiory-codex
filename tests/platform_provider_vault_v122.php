<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/PlatformAuth.php';require_once __DIR__.'/../src/Platform/ProviderVault.php';
use AIVisiory\Platform\ProviderVault;
putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY='.str_repeat('ab',32));
foreach(ProviderVault::PROVIDERS as $p){$secret='test-secret-123456-'.$p;$cipher=ProviderVault::encrypt($p,$secret);assert(ProviderVault::decrypt($p,$cipher)===$secret);assert($cipher!==ProviderVault::encrypt($p,$secret));$altered=base64_decode($cipher,true);$altered[31]=chr(ord($altered[31])^1);try{ProviderVault::decrypt($p,base64_encode($altered));assert(false);}catch(RuntimeException $e){assert($e->getMessage()==='DECRYPT_FAILED');}}
assert(!ProviderVault::validProvider('unknown'));
try{ProviderVault::encrypt('unknown','123456789');assert(false);}catch(InvalidArgumentException $e){}
try{ProviderVault::decrypt('groq',ProviderVault::encrypt('anthropic','secret-long-123'));assert(false);}catch(RuntimeException $e){}
assert(ProviderVault::fingerprint('abc')!==ProviderVault::fingerprint('def'));
echo "ProviderVault offline tests passed\n";
