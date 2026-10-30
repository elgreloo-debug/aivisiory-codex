<?php
declare(strict_types=1);
$checks=['PHP >= 8.1'=>PHP_VERSION_ID>=80100,'PDO'=>extension_loaded('pdo'),'PDO MySQL'=>extension_loaded('pdo_mysql'),'curl'=>extension_loaded('curl'),'openssl'=>extension_loaded('openssl'),'json'=>extension_loaded('json'),'mbstring'=>extension_loaded('mbstring')];
foreach($checks as $name=>$ok)echo ($ok?'OK':'MISSING').' '.$name."\n";
echo 'PHP '.PHP_VERSION."\n";
echo 'DSN '.(getenv('AIVISIORY_DSN')?'configured':'not configured')."\n";
if(in_array(false,$checks,true))exit(2);
