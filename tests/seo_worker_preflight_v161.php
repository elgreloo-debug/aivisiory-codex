<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$worker=file_get_contents($root.'/scripts/seo_worker.php');
$gate=strpos($worker,'SeoRuntimeGate::assertReady()');
$db=strpos($worker,'Db::connect()');
$claim=strpos($worker,'SeoJobQueue::claim(');
if($gate===false||$db===false||$claim===false||!($gate<$db&&$db<$claim))throw new RuntimeException('Worker must check extensions before DB or claim');
$proc=proc_open([PHP_BINARY,$root.'/scripts/seo_worker.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($proc))throw new RuntimeException('Unable to launch worker');
$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);
if(!class_exists('DOMDocument')||!function_exists('mb_strlen')||!function_exists('curl_init')){
 if($code!==78||!str_contains($err,'SEO_RUNTIME_UNAVAILABLE'))throw new RuntimeException('Expected fail-closed worker without extensions; exit='.$code.' stderr='.$err);
 echo "PASS: worker refuses to claim jobs when PHP extensions are missing\n";
}else{
 echo "PASS: worker preflight ordering; integration requires configured MySQL\n";
}
