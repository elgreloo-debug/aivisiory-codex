<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/ProviderProfiles.php';
require_once __DIR__.'/../src/Platform/ProviderDiagnostics.php';
use AIVisiory\Platform\ProviderDiagnostics as D;
assert(D::inspect('groq',[])['status']==='incomplete');
assert(D::inspect('groq',['api_key'=>'example-secret-123'])['status']==='not_tested');
assert(D::inspect('google',['client_id'=>'x'])['code']==='MISSING_FIELDS');
assert(D::inspect('paypal',[],false)['code']==='DECRYPT_FAILED');
assert(D::inspect('groq',['api_key'=>'123'])['status']==='error');
foreach(array_keys(AIVisiory\Platform\ProviderProfiles::FIELDS) as $provider){assert(D::inspect($provider,[])['connection_tested']===false);}
assert(is_file(__DIR__.'/../sql/020_platform_provider_diagnostics.sql'));
echo "Provider diagnostics v130 passed\n";
