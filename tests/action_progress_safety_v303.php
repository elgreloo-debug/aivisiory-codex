<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ActionProgress.php';
require_once __DIR__.'/../src/Recommendations/StoredReportActionBridge.php';
use AIVisiory\Seo\ActionProgress;
use AIVisiory\Recommendations\StoredReportActionBridge;
$step=['finding_id'=>'title','priority'=>'high','action'=>'Fix title','evidence'=>'missing title','verification'=>'Inspect HTML'];
$report=['source'=>'LIVE_HTML','action_plan'=>[$step]];
$initial=ActionProgress::apply($report,[]);
if($initial['action_plan'][0]['status']!=='NOT_STARTED'||$initial['completion']['remaining']!==1)throw new RuntimeException('Missing default status');
$dirty=$step+['status'=>'DONE','status_updated_at'=>'2026-10-01 01:00:00'];
$clean=ActionProgress::apply(['action_plan'=>[$dirty]],[]);
if($clean['action_plan'][0]['status']!=='NOT_STARTED'||isset($clean['action_plan'][0]['status_updated_at']))throw new RuntimeException('Untrusted report status leaked');
$saved=['title'=>['status'=>'DONE','fingerprint'=>str_repeat('0',64)]];
$stale=ActionProgress::apply(['action_plan'=>[$dirty]],$saved);
if($stale['completion']['completed']!==0||$stale['completion']['stale_progress']!==['title'])throw new RuntimeException('Stale status retained');
$saved['title']['fingerprint']=ActionProgress::fingerprint($step);
$valid=StoredReportActionBridge::build($report,$saved);
if($valid['completion']['completed']!==1||$valid['next_action']!==null)throw new RuntimeException('Valid state lost');
foreach(['x',str_repeat('g',64)] as $bad){try{ActionProgress::apply($report,['title'=>['status'=>'DONE','fingerprint'=>$bad]]);throw new RuntimeException('Invalid fingerprint accepted');}catch(InvalidArgumentException $e){}}
echo "PASS: action progress default, untrusted status reset, stale fingerprints and bridge\n";
