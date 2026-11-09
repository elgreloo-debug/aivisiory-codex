<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';require_once __DIR__.'/../../src/Security.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
[$script,$mode,$file]=$argv;if(!preg_match('~^/tmp/aivisiory-account-race-[a-f0-9]{12}\.json$~D',$file))exit(2);$s=json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();
if($mode==='monitor'){$db->beginTransaction();AIVisiory\Security\Security::lockProjectAccess($db,$s['tenant'],$s['user'],$s['project']);$db->prepare("INSERT INTO service_monitor_rules(tenant_id,project_id,user_id,rule_key,source_service,rules_json,interval_seconds,is_active,next_due_at) VALUES(?,?,?,?,?,'[]',60,1,UTC_TIMESTAMP())")->execute([$s['tenant'],$s['project'],$s['user'],'account-race','metadata']);echo "LOCKED\n";flush();fgets(STDIN);$db->commit();echo "COMMITTED\n";exit;}
if($mode==='close'){try{AIVisiory\DataLifecycle\AccountErasure::close($db,$s['user'],$s['email'],'LocalAccountRace-Only!',$s['hash'],bin2hex(random_bytes(16)));echo "CLOSED\n";}catch(DomainException $e){echo $e->getMessage()."\n";}exit;}
exit(2);
