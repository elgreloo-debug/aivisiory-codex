<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$db=AIVisiory\Infrastructure\Db::connect();if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
$path=getenv('AIVISIORY_BROWSER_FIXTURE_PATH');if($path!=='/tmp/aivisiory-browser-upload-web-budget.json'||is_link($path))throw new RuntimeException('PRIVATE_FIXTURE_REQUIRED');
$s=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$user=(int)$s['user'];$project=(int)$s['projects'][0];$counts=[];
foreach(['wallet_accounts'=>'user_id','billable_operations'=>'wallet_id','wallet_ledger'=>'wallet_id'] as $table=>$field){$where=$field==='user_id'?'user_id=?':'wallet_id IN(SELECT id FROM wallet_accounts WHERE user_id=?)';$q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE '.$where);$q->execute([$user]);$counts[$table]=(int)$q->fetchColumn();}
$q=$db->prepare('SELECT COUNT(*) FROM offline_analysis_jobs WHERE user_id=? AND project_id=?');$q->execute([$user,$project]);$counts['jobs']=(int)$q->fetchColumn();
if(($argv[1]??'')==='counts'){echo json_encode($counts);exit;}
if(($argv[1]??'')!=='cleanup')throw new RuntimeException('FIXTURE_ACTION');
if($counts['wallet_accounts']||$counts['billable_operations']||$counts['wallet_ledger'])throw new RuntimeException('UNEXPECTED_FINANCIAL_SIDE_EFFECT_REQUIRES_REVIEW');
foreach(['offline_job_billing_links','offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=?')->execute([$user,$project]);
echo '{"cleaned":true}';
