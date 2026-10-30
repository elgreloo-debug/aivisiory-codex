<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/LocalActionProgress.php';
use AIVisiory\Recommendations\LocalActionProgress as Progress;
use AIVisiory\Recommendations\LocalActionView as View;
$view=View::build([['priority'=>'P0','finding_code'=>'TITLE','action_code'=>'ADD','evidence'=>['missing'=>1]],['priority'=>'P1','finding_code'=>'ALT','action_code'=>'FIX']]);
$base=Progress::apply($view,[]);
if($base['pending']!==2||$base['statuses']['OPEN']!==2)throw new RuntimeException('Baseline');
$id=$base['tasks'][0]['id'];$saved=Progress::update($view,[],$id,'IN_PROGRESS');
$applied=Progress::apply($view,$saved);
if($applied['statuses']['IN_PROGRESS']!==1||$applied['pending']!==2)throw new RuntimeException('Overlay');
$changed=View::build([['priority'=>'P0','finding_code'=>'TITLE','action_code'=>'ADD','evidence'=>['missing'=>2]],['priority'=>'P1','finding_code'=>'ALT','action_code'=>'FIX']]);
$stale=Progress::apply($changed,$saved);
if(count($stale['stale_progress'])!==1||$stale['statuses']['OPEN']!==2)throw new RuntimeException('Stale evidence accepted');
try{Progress::update($view,[],$id,'VERIFIED_FIXED');throw new RuntimeException('Unverified fix accepted');}catch(InvalidArgumentException $e){}
try{Progress::update($view,[],'unknown','IN_PROGRESS');throw new RuntimeException('Unknown task accepted');}catch(InvalidArgumentException $e){}
echo "PASS local action progress v298\n";
