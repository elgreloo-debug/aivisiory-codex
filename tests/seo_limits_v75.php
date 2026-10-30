<?php
require_once __DIR__.'/../src/Seo/PageCheckLimiter.php';
use AIVisiory\Seo\PageCheckLimiter;
$a=PageCheckLimiter::dimensions(2,3,4,1000);
if(count($a)!==3||$a[0]['max']!==12||$a[1]['max']!==6||$a[2]['max']!==1)exit(1);
if($a[0]['start']!==900||$a[2]['start']!==960)exit(2);
$b=PageCheckLimiter::dimensions(2,3,5,1000);
if($a[0]['key']!==$b[0]['key']||$a[2]['key']===$b[2]['key'])exit(3);
$c=PageCheckLimiter::dimensions(3,3,4,1000);
if($a[0]['key']===$c[0]['key']||$a[1]['key']===$c[1]['key'])exit(4);
try{PageCheckLimiter::dimensions(0,3,4,1000);exit(5);}catch(InvalidArgumentException $e){}
echo "seo_limits_v75 OK\n";
