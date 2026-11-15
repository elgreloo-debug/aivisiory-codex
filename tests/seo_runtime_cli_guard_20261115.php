<?php
declare(strict_types=1);
$n=0;
foreach(['NO','YES'] as $pilot)foreach([false,true] as $child){
 $env=getenv();unset($env['AIVISIORY_DSN'],$env['AIVISIORY_DB_USER'],$env['AIVISIORY_DB_PASSWORD']);$env['AIVISIORY_PILOT_LIMITS']=$pilot;
 $args=[PHP_BINARY,'-d','disable_functions=curl_init',__DIR__.'/../scripts/seo_worker.php'];if($child)$args=array_merge($args,['--bounded-child',str_repeat('a',64)]);
 $p=proc_open($args,[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);if(!is_resource($p))throw new RuntimeException('SPAWN_FAILED');
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
 if($code!==78||$out!==''||!str_starts_with($err,'SEO_RUNTIME_UNAVAILABLE:')||str_contains($err,'CONFIGURATION_REQUIRED'))throw new RuntimeException('PREFLIGHT_MUST_PRECEDE_DB');$n++;
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'missing curl capability; parent/child and pilot on/off; no DB or network']).PHP_EOL;
