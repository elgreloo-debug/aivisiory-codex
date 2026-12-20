<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$checks=require __DIR__.'/runtime_requirements.php';
foreach($checks as $name=>$ok)echo ($ok?'OK':'MISSING').' '.$name."\n";
echo 'PHP '.PHP_VERSION."\n";
echo 'DSN '.(getenv('AIVISIORY_DSN')?'configured':'not configured')."\n";
if(in_array(false,$checks,true))exit(2);
