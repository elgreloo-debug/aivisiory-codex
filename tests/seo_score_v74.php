<?php
require_once __DIR__.'/../src/Seo/PageScore.php';
use AIVisiory\Seo\PageScore;
$checks=[];foreach(PageScore::WEIGHTS as $id=>$w)$checks[]=['id'=>$id,'status'=>'PASS'];
$r=PageScore::calculate(['source'=>'LIVE_HTML','checks'=>$checks]);if($r['score']!==100||$r['score_status']!=='CALCULATED')exit(1);
$checks[0]['status']='ISSUE';$r=PageScore::calculate(['source'=>'LIVE_HTML','checks'=>$checks]);if($r['score']!==80)exit(2);
array_pop($checks);$r=PageScore::calculate(['source'=>'LIVE_HTML','checks'=>$checks]);if($r['score']!==null||$r['score_status']!=='INCOMPLETE')exit(3);
$checks[]=$checks[0];try{PageScore::calculate(['source'=>'LIVE_HTML','checks'=>$checks]);exit(4);}catch(InvalidArgumentException $e){}
echo "seo_score_v74 OK\n";
