<?php
declare(strict_types=1);
// Test-only bridge. No application server command execution or arbitrary external URLs.
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$url=$argv[1]??'';
if(!preg_match('~^http://127\.0\.0\.1:8123/aivisiory/login(?:\?lang=(?:en|ru|ua))?$~D',$url))exit(64);
require_once __DIR__.'/../backlink_chain.php';
$proc=proc_open(['node',__DIR__.'/iphone15.cjs',$url],[['pipe','r'],['pipe','w'],STDERR],$pipes,dirname(__DIR__,2));
if(!is_resource($proc))throw new RuntimeException('Browser unavailable');
fwrite($pipes[0],json_encode(linkChain(0),JSON_THROW_ON_ERROR));
fclose($pipes[0]);
$output=stream_get_contents($pipes[1]);
fclose($pipes[1]);
if(proc_close($proc)!==0)throw new RuntimeException('WebKit failed');
$report=json_decode($output,true,32,JSON_THROW_ON_ERROR);
if(($report['ok']??false)!==true||array_column($report['checks'],'lang')!==['ru','en','ua'])throw new RuntimeException('Incomplete browser report');
echo json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
