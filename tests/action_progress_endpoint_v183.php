<?php
declare(strict_types=1);
$endpoint=file_get_contents(__DIR__.'/../public/action_progress.php');
foreach(['Security::requireIdentity','Security::requireCsrf','Security::projectAccess','Security::urlAccess','PageCheckHistory::reportById','ActionProgressRepository','->save(','->load(','ACTION_PLAN_NOT_AVAILABLE','REPORT_NOT_FOUND','ACTION_PROGRESS_UNAVAILABLE'] as $required){
 if(!str_contains($endpoint,$required))throw new RuntimeException('MISSING_ENDPOINT_GUARD: '.$required);
}
if(str_contains($endpoint,'$_REQUEST'))throw new RuntimeException('UNSAFE_REQUEST_MERGE');
if(!str_contains($endpoint,"['GET','POST']"))throw new RuntimeException('METHOD_SCOPE_MISSING');
if(!str_contains($endpoint,'JSON_THROW_ON_ERROR'))throw new RuntimeException('JSON_ERROR_HANDLING_MISSING');
echo "PASS: action progress authenticated GET/POST endpoint contracts\n";
