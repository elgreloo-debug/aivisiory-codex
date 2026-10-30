<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ActionProgress.php';
use AIVisiory\Seo\ActionProgress;
$steps=[['finding_id'=>'title','priority'=>'high','action'=>'Fix title','evidence'=>'missing','verification'=>'Refetch','status'=>'NOT_STARTED'],['finding_id'=>'h1','priority'=>'high','action'=>'Fix h1','evidence'=>'missing','verification'=>'Refetch','status'=>'NOT_STARTED']];
$r=['action_plan'=>$steps];$saved=ActionProgress::update($r,[],'title','DONE');$out=ActionProgress::apply($r,$saved);
if($out['completion']['completed']!==1||$out['completion']['remaining']!==1||$out['action_plan'][0]['status']!=='DONE')throw new RuntimeException('PROGRESS');
$r['action_plan'][0]['evidence']='changed';$out=ActionProgress::apply($r,$saved);
if($out['completion']['completed']!==0||$out['completion']['stale_progress']!==['title'])throw new RuntimeException('STALE');
foreach([['x','DONE'],['title','INVALID']] as [$id,$status]){try{ActionProgress::update($r,[],$id,$status);throw new RuntimeException('ACCEPTED_INVALID');}catch(InvalidArgumentException $e){}}
try{ActionProgress::apply($r,['title'=>['status'=>'BOGUS','fingerprint'=>'x']]);throw new RuntimeException('INVALID_SAVED_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "PASS: action progress transitions, stale evidence and invalid state guards\n";
