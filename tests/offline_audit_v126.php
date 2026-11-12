<?php
declare(strict_types=1);
$root=dirname(__DIR__);
foreach (['public/platform-admin/login.php','public/platform-admin/index.php','public/admin.php'] as $path) {
    $html=file_get_contents($root.'/'.$path);
    assert(str_contains($html,'href="/aivisiory/assets/css/dashboard.css"'), 'absolute CSS URL required: '.$path);
    assert(!str_contains($html,'href="../assets/'), 'nested relative CSS forbidden: '.$path);
}
$routes=json_decode((string)file_get_contents($root.'/config/app_clean_routes_v119.json'),true,512,JSON_THROW_ON_ERROR);
$seen=[];
foreach ($routes['routes'] as $route) {
    assert(!isset($seen[$route['path']]), 'duplicate clean route: '.$route['path']);
    $seen[$route['path']]=true;
    assert(!str_contains($route['path'],'.php'), 'visible PHP route: '.$route['path']);
    assert(is_file($root.'/'.$route['script']), 'missing entrypoint: '.$route['script']);
}
assert(count(json_decode((string)file_get_contents($root.'/config/services.json'),true,512,JSON_THROW_ON_ERROR))===35);
$migrations=glob($root.'/sql/[0-9][0-9][0-9]_*.sql');sort($migrations);
assert(array_map(static fn($p)=>(int)substr(basename($p),0,3),$migrations)===array_merge(range(1,32),range(39,56)));
$gate=file_get_contents($root.'/scripts/launch_gate_v116.php');
assert(str_contains($gate,'migration_sequence_001_to_019'));
echo "PASS offline audit v126: assets, unique clean routes, 35 services, 50 migrations with documented 033–038 gap, launch gate\n";

assert(str_contains(file_get_contents(__DIR__.'/../sql/055_groq_execution_jobs.sql'),'uq_groq_request(tenant_id,project_id,user_id,request_key)'));
assert(str_contains(file_get_contents(__DIR__.'/../sql/056_groq_provider_request_identity.sql'),'UNIQUE KEY'));
