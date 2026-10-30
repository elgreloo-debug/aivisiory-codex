<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/ScopedActionWorkspace.php';
use AIVisiory\Recommendations\ScopedActionWorkspace as W;
use AIVisiory\Recommendations\LocalActionView as V;
function reject(callable $f):void {try{$f();}catch(\InvalidArgumentException|\RuntimeException $e){return;}throw new \RuntimeException('Expected rejection');}
$view=V::build([['priority'=>'P0','finding_code'=>'TITLE','action_code'=>'ADD','evidence'=>['missing'=>1]]]);
$w=W::initialize(1,7,'https://example.com/a');
$overlay=W::overlay($w,$view,1,7,'https://example.com/a');
$id=$overlay['tasks'][0]['id'];
$w=W::transition($w,$view,1,7,'https://example.com/a',0,$id,'IN_PROGRESS');
if($w['revision']!==1||W::overlay($w,$view,1,7,'https://example.com/a')['statuses']['IN_PROGRESS']!==1)throw new \RuntimeException('Transition failed');
reject(fn()=>W::overlay($w,$view,2,7,'https://example.com/a'));
reject(fn()=>W::overlay($w,$view,1,8,'https://example.com/a'));
reject(fn()=>W::overlay($w,$view,1,7,'https://example.com/b'));
reject(fn()=>W::transition($w,$view,1,7,'https://example.com/a',0,$id,'OPEN'));
reject(fn()=>W::transition($w,$view,1,7,'https://example.com/a',1,$id,'VERIFIED_FIXED'));
$changed=V::build([['priority'=>'P0','finding_code'=>'TITLE','action_code'=>'ADD','evidence'=>['missing'=>2]]]);
reject(fn()=>W::transition($w,$changed,1,7,'https://example.com/a',1,$id,'USER_MARKED_FIXED'));
reject(fn()=>W::initialize(0,7,'https://example.com/a'));
reject(fn()=>W::initialize(1,7,'file:///etc/passwd'));
echo "PASS scoped action workspace v299\n";
