<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Security\Security;
$security=file_get_contents(__DIR__.'/../src/Security.php');
$google=file_get_contents(__DIR__.'/../src/Google/GoogleConnections.php');
foreach(['tenant_memberships','project_memberships','FOR UPDATE','TRANSACTION_REQUIRED'] as $needle){if(!str_contains($security,$needle)){fwrite(STDERR,"Missing lock contract: $needle\n");exit(1);}}
foreach(['save','storeSelections','disconnect'] as $method){
 if(!preg_match('/function '.preg_quote($method,'/').'\([^)]*\):'.($method==='save'?'int':'void').'\s*\{(.*?)(?=\n public static function |\n\})/s',$google,$m)||!str_contains($m[1],'Security::lockProjectAccess(')){fwrite(STDERR,"Missing membership lock: $method\n");exit(1);}
}
foreach(['bind','bindPair'] as $method){
 if(!preg_match('/function '.$method.'\(.*?\):void \{(.*?)(?=\n (?:public|private) static function )/s',$google,$m)
    ||!str_contains($m[1],'self::storeSelections('))throw new LogicException('Missing locked write: '.$method);
}
echo "Google membership transaction lock contract: PASS (static only)\n";
