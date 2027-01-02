<?php
declare(strict_types=1);
// Invoked by private_export_review.py through pipes. Never print source rows to a terminal.
use AIVisiory\Google\{StandardExport as E,LinkingPages,EmptyGaExport};
use AIVisiory\ServiceWorkbench\{Executor,LighthouseImport};
if(PHP_SAPI!=='cli'||($argv[1]??null)!=='--pipe'||stream_isatty(STDOUT))exit(77);
require_once __DIR__.'/../src/Google/LinkingPages.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/LighthouseImport.php';
$request=json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR);
$host=$request['host'];
$links=$data=[];
foreach($request['files'] as $path){
    $name=basename($path);
    $text=file_get_contents($path);
    $rows=[];
    if(str_contains($name,'links-')){$links[]=compact('name','text');continue;}
    $cb=static function($row)use(&$rows){$rows[]=$row;};
    $kind=str_ends_with($name,'.zip')?'search':(str_starts_with($name,'Целевая')?'landing':'ga4');
    try{
        $result=$kind==='search'?E::search($path,$host):E::$kind($text,$host,$cb);
    }catch(EmptyGaExport $e){$result=['empty'=>true]+$e->period;}
    $data[$name]=compact('kind','result','rows');
}
$data['links']=['result'=>LinkingPages::parse($links,$host)];
$lab=json_decode(file_get_contents($request['lab']),true,16,JSON_THROW_ON_ERROR);
$url="https://$host/";
foreach(['ru','uk','en'] as $lang){
    $report=Executor::run('pagespeed',$lab,7,$lang,['url'=>$url]);
    if($report['billing_status']!=='NOT_BILLABLE')throw new RuntimeException('Unexpected billing');
    $parsed=LighthouseImport::read($lab,$url,$lang);
    unset($parsed['summary']);
    $data['lab'][$lang]=[$parsed,$report['metrics']];
}
try{
    LighthouseImport::read($lab,$url.'different-target','en');
    throw new RuntimeException('Wrong page accepted');
}catch(InvalidArgumentException $e){
    if($e->getMessage()!=='SELECTED_PAGE_MISMATCH')throw $e;
}
echo json_encode($data,JSON_THROW_ON_ERROR);
