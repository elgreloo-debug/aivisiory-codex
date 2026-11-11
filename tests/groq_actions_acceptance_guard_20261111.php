<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/AI/GroqTransport.php';
use AIVisiory\AI\GroqTransport;use AIVisiory\Infrastructure\Db;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);$db=Db::connect();if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
$valid=['GITHUB_ACTIONS'=>'true','GITHUB_REPOSITORY'=>'elgreloo-debug/aivisiory-codex','AIVISIORY_GROQ_ACCEPTANCE_REQUESTS'=>'AUTHORIZED','AIVISIORY_ENV'=>'test','AIVISIORY_DISPOSABLE_DB'=>'YES'];$old=[];foreach($valid as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}$n=0;
try{GroqTransport::assertAcceptanceContext($db);$n++;foreach($valid as $k=>$v){putenv($k.'=invalid');try{GroqTransport::assertAcceptanceContext($db);throw new RuntimeException('unsafe acceptance context allowed');}catch(LogicException $e){if($e->getMessage()!=='GROQ_ACTIONS_ACCEPTANCE_REQUIRED')throw $e;$n++;}finally{putenv($k.'='.$v);}}}
finally{foreach($old as $k=>$v)$v===false?putenv($k):putenv($k.'='.$v);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Explicit isolated Actions acceptance guards;read-only DB;no transport call or production enablement'])."\n";
