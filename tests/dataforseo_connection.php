<?php
declare(strict_types=1);
use AIVisiory\Platform\DataForSeoConnection as Connection;
require_once __DIR__.'/../src/Platform/DataForSeoConnection.php';

foreach (['account','languages','locations-us','sandbox-serp'] as $op) {
    [$url,$body]=Connection::request($op);
    $sandbox=$op==='sandbox-serp';
    if (parse_url($url, PHP_URL_HOST)!==($sandbox?'sandbox.dataforseo.com':'api.dataforseo.com')
        || !str_starts_with($url,'https://') || ($body!==null)!==$sandbox) throw new Exception($op);
}
try {
    Connection::request('organic_serp');
    throw new Exception('Paid route allowed');
} catch (InvalidArgumentException) {}
$ok=['status_code'=>20000,'cost'=>0];
$task=$ok+['result'=>[['language_code'=>'en']]];
$data=$ok+['tasks_error'=>0,'tasks'=>[$task]];
if(Connection::validate($data)!==$task['result']) throw new Exception('Invalid result');
foreach ([['tasks_error'=>1],['cost'=>1],['status_code'=>40100],['tasks'=>[$task,$task]],
    ['tasks'=>[['cost'=>0.001]+$task]],['tasks'=>[['status_code'=>40000]+$task]],
    ['tasks'=>[['result'=>[]]+$task]],['tasks'=>[[]]]] as $bad) {
    try {
        Connection::validate($bad+$data);
        throw new Exception('Invalid response accepted');
    } catch (RuntimeException) {}
}
echo "PASS DataForSEO routes, billing isolation and response checks\n";
