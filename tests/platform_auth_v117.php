<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/PlatformAuth.php';
use AIVisiory\Platform\PlatformAuth;
$secret='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
assert(PlatformAuth::totp($secret,1)==='287082');
assert(PlatformAuth::verifyTotp($secret,'287082',30));
assert(!PlatformAuth::verifyTotp($secret,'287083',30));
assert(!PlatformAuth::verifyTotp($secret,'287082',3000));
assert(!PlatformAuth::verifyTotp($secret,'abc',30));
putenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY='.str_repeat('ab',32));
assert(PlatformAuth::decryptSecret(PlatformAuth::encryptSecret($secret))===$secret);
try{PlatformAuth::requireSession(['user_id'=>1,'tenant_id'=>1]);assert(false);}catch(RuntimeException $e){assert($e->getMessage()==='PLATFORM_UNAUTHENTICATED');}
assert(PlatformAuth::requireSession(['platform_2fa'=>true,'platform_admin_id'=>1,'platform_role'=>'owner','platform_authenticated_at'=>time()])['role']==='owner');
echo "platform auth v117 OK\n";
