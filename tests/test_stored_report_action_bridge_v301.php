<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/StoredReportActionBridge.php';
use AIVisiory\Recommendations\StoredReportActionBridge as Bridge;
use AIVisiory\Seo\ActionProgress;
$step=static fn($id,$priority)=>['finding_id'=>$id,'priority'=>$priority,'action'=>'Fix '.$id,'evidence'=>'HTML evidence','verification'=>'Recheck HTML','status'=>'NOT_STARTED'];
$report=['source'=>'LIVE_HTML','action_plan'=>[$step('low','low'),$step('high','high')]];
$view=Bridge::build($report);
if($view['tasks'][0]['finding_id']!=='high'||$view['completion']['remaining']!==2)throw new RuntimeException('Sort/count failed');
$saved=['high'=>['status'=>'DONE','fingerprint'=>ActionProgress::fingerprint($report['action_plan'][1])]];
$view=Bridge::build($report,$saved);
if($view['next_action']['finding_id']!=='low'||$view['completion']['completed']!==1)throw new RuntimeException('Overlay failed');
$stale=['high'=>['status'=>'DONE','fingerprint'=>str_repeat('0',64)]];
$view=Bridge::build($report,$stale);
if($view['completion']['completed']!==0||$view['completion']['stale_progress']!==['high'])throw new RuntimeException('Stale status not rejected');
try{Bridge::build(['source'=>'HTML_ONLY','action_plan'=>[]]);throw new RuntimeException('Wrong source accepted');}catch(InvalidArgumentException $e){}
echo "PASS: stored report action bridge v301\n";
