<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/LocalActionView.php';
use AIVisiory\Recommendations\LocalActionView;
$input=[['priority'=>'P2','finding_code'=>'ALT','action_code'=>'ADD_ALT','evidence'=>['count'=>2]],['priority'=>'P0','finding_code'=>'TITLE','action_code'=>'ADD_TITLE'],['priority'=>'P2','finding_code'=>'ALT','action_code'=>'ADD_ALT']];
$out=LocalActionView::build($input);
if($out['total']!==2||$out['priorities']['P2']!==1||$out['next_action']['finding_code']!=='TITLE'||$out['status']!=='UNSAVED_PREVIEW')throw new RuntimeException('Unexpected summary');
if(LocalActionView::build([])['next_action']!==null)throw new RuntimeException('Empty summary incorrect');
try{LocalActionView::build([['priority'=>'INVALID','finding_code'=>'X','action_code'=>'Y']]);throw new RuntimeException('Invalid priority accepted');}catch(InvalidArgumentException $e){}
$diagnostic=LocalActionView::build([['priority'=>'P1','evidence'=>['rule'=>'MISSING_TITLE'],'recommended_fix'=>'Add title']]);
if($diagnostic['total']!==1||$diagnostic['next_action']['finding_code']!=='MISSING_TITLE')throw new RuntimeException('Diagnostic format unsupported');
echo "PASS local action view v297\n";
