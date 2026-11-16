<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$dir=$argv[1]??'';
if(PHP_SAPI!=='cli'||!preg_match('~^/var/www/html/\.local/pilot-pdf-regression-[a-f0-9]{16}$~D',$dir)||!is_dir($dir)||is_link($dir))exit(2);
function freezePdfClock(array $value):array{foreach($value as $k=>&$v){if(is_array($v))$v=freezePdfClock($v);elseif(is_string($k)&&str_ends_with($k,'_at')&&is_string($v))$v='2026-01-03 12:00:00';}return $value;}
foreach(['en','ru','ua'] as $lang){$data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]],'content_context'=>['page_url'=>'https://example.com/pdf-regression','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];$result=freezePdfClock(Executor::run('decline_detection',$data,7,$lang));foreach($result['recommendations'] as $i=>&$rec){$rec['id']=$rec['recommendation_id']=substr(hash('sha256','fixed-pdf-fixture:'.$lang.':'.$i),0,32);}unset($rec);$saved=['id'=>101,'created_at'=>'2026-01-03 12:00:00','result'=>$result];$path=$dir.'/'.$lang.'.pdf';$f=fopen($path,'xb');if(!$f)exit(2);fwrite($f,Pdf::render($saved,$lang));fclose($f);chmod($path,0600);}
echo json_encode(['status'=>'PASS','locales'=>3,'provider_calls'=>0,'database_writes'=>0]).PHP_EOL;
