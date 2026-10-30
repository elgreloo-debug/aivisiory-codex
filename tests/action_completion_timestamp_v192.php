<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ActionProgress.php';
use AIVisiory\Seo\ActionProgress;
$step=['finding_id'=>'title','priority'=>'HIGH','action'=>'Fix title','evidence'=>'Missing','verification'=>'Fetch HTML','status'=>'NOT_STARTED'];
$report=['action_plan'=>[$step]];
$f=ActionProgress::fingerprint($step);
$saved=['title'=>['status'=>'DONE','fingerprint'=>$f,'updated_at'=>'2026-10-22 09:00:00']];
$applied=ActionProgress::apply($report,$saved);
if($applied['action_plan'][0]['status_updated_at']!=='2026-10-22 09:00:00')exit(1);
$saved['title']['fingerprint']=str_repeat('a',64);
$stale=ActionProgress::apply($report,$saved);
if(isset($stale['action_plan'][0]['status_updated_at'])||$stale['action_plan'][0]['status']==='DONE')exit(2);
$repo=file_get_contents(__DIR__.'/../src/Seo/ActionProgressRepository.php');
$ui=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
if(!str_contains($repo,'ap.updated_at')||!str_contains($ui,'Not independently verified'))exit(3);
echo "PASS: completion date provenance, stale isolation and UI disclaimer\n";
