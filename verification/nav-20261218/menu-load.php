<?php
declare(strict_types=1);
require 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};
require 'tests/support/Navigation33.php';
$t=hrtime(true);$worst=0;
$inputs=navigation33();
$items='';
for($i=0;$i<500;$i++)$items.='<li><a href="/product/'.$i.'">Чай '.$i.'</a></li>';
$inputs['wide']=['html'=>'<nav><ul>'.$items.'</ul></nav>'];
$inputs['repeat']=['html'=>'<nav><ul>'.str_repeat('<li><a href="/tea">Tea</a></li>',500).'</ul></nav>'];
$inputs['branches']=['html'=>'<nav><ul><li><a href="/a">A</a><ul><li><a href="/tea">Tea</a></li></ul></li><li><a href="/b">B</a><ul><li><a href="/tea">Tea</a></li></ul></li></ul></nav>'];
foreach(['en','ru','ua'] as $lang)foreach($inputs as $name=>$data){
 $start=hrtime(true);
 $r=Executor::run('internal_links',ServiceInputProtocol::normalize('internal_links',$data),7,$lang,['url'=>'https://example.org/page']);
 $rows=array_column($r['checks'],'evidence','code');
 $n=$rows['E04']['menu_issues'];
 if($n!==match($name){'nav_before'=>1,'nav_unknown'=>null,'repeat'=>499,default=>0})throw new Exception($name);
 if(in_array($name,['wide','repeat'])&&$rows['E04']['menu_entries']!==500)throw new Exception('count');
 if($name==='branches'&&$rows['E04']['menu_depth']!==2)throw new Exception('depth');
 $worst=max($worst,hrtime(true)-$start);
 echo "PASS $lang $name ",json_encode($n),"\n";
}
echo 'peak_bytes=',memory_get_peak_usage(true),' worst_seconds=',$worst/1e9,' total_seconds=',(hrtime(true)-$t)/1e9,"\n";
