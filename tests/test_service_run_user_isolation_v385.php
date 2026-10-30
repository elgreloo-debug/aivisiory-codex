<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../src/ServiceWorkbench/Store.php');
if(!is_string($source))throw new RuntimeException('SOURCE_MISSING');
$checks=[
 'single report is user-scoped'=>"FROM service_runs WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? LIMIT 1",
 'single report binds requesting user'=>'$q->execute([$id,$tenant,$project,$user])',
 'list is user-scoped'=>"\$where=' WHERE tenant_id=? AND project_id=? AND user_id=?'",
 'list binds requesting user'=>'$params=[$tenant,$project,$user]',
 'idempotent insert already scoped'=>'WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=?',
];
foreach($checks as $name=>$needle){if(!str_contains($source,$needle))throw new RuntimeException('FAILED: '.$name);}
echo "PASS service run user isolation static contracts\n";
