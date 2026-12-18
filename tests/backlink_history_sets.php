<?php
require __DIR__.'/backlink_history.php';
$d=historyCases()['changed'][0];
$rows=$d['rows']; $sets=[];
for($mask=0;$mask<8;$mask++){
 $sets[$mask]=[];
 for($i=0;$i<3;$i++)if($mask&(1<<$i))$sets[$mask][]=$rows[$i];
}
$bits=static fn($n)=>substr_count(decbin($n),'1');
foreach($sets as $a=>$first)foreach($sets as $b=>$second)foreach($sets as $c=>$last){
 $d['link_history']['baseline']['rows']=$first;
 $d['link_history']['previous']['rows']=$second;
 $d['rows']=$last;
 $r=AIVisiory\ServiceWorkbench\Executor::run('backlinks',$d,7,'en');
 checkHistoryLinks(['result'=>$r],[$d,$bits($b&~$c),$bits($c&~$b),$bits($c&~$b)-$bits($b&~$a)],false);
}
echo "PASS 512 three-pair snapshot histories against bitmask oracle\n";
