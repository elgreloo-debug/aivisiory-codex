<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$s=json_decode(file_get_contents('/tmp/aivisiory-metadata-load-20261115.json'),true,32,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();$n=0;$ids=[];$times=[];$sizes=[];
function ml(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);$n++;}
$cases=[
 ['head'=>'<title>Example</title><meta name="description" content="Example description"><link rel="canonical" href="/a">','issues'=>[]],
 ['head'=>'','issues'=>['MISSING_TITLE','MISSING_DESCRIPTION']],
 ['head'=>'<title>A</title><title>B</title><meta name="description" content="X"><meta name="description" content="Y"><link rel="canonical" href="/a"><link rel="canonical" href="/b">','issues'=>['DUPLICATE_TITLE','DUPLICATE_DESCRIPTION','CANONICAL_CONFLICT']]
];
foreach(['en','ru','uk','ua'] as $lang)foreach($cases as $case){
 $data=['html'=>'<!doctype html><html><head>'.$case['head'].'</head><body><!--'.str_repeat('x',400000).'--></body></html>'];$key=bin2hex(random_bytes(16));$start=hrtime(true);$saved=Store::save($db,$s['tenant'],$s['user'],$s['projects'][0],'metadata',$data,$key,$lang,$s['url_id']);$times[]=(hrtime(true)-$start)/1e6;$ids[]=$saved['report_id'];$snapshot=Store::get($db,$s['tenant'],$s['user'],$s['projects'][0],$saved['report_id']);$r=$snapshot['result'];
 $actual=[];foreach($r['checks'] as $check)if($check['status']==='ISSUE')$actual[]=$check['code'];$expected=$case['issues'];sort($actual);sort($expected);ml($actual===$expected,'independent core metadata findings');$rules=array_map(static fn($rec)=>$rec['evidence']['rule'],$r['recommendations']);sort($rules);ml($rules===$expected,'recommendations match literal issue oracle');ml($r['source']==='USER_SUPPLIED_HTML','source remains declared HTML');ml($r['detail']['metadata_input_sha256']===hash('sha256',$data['html']),'exact input fingerprint');
 ml(Store::save($db,$s['tenant'],$s['user'],$s['projects'][0],'metadata',$data,$key,$lang,$s['url_id'])['replayed']===true,'same key replay');ml(Store::get($db,$s['tenant'],$s['user'],$s['projects'][0],$saved['report_id'])===$snapshot,'saved report immutable');$sizes[]=strlen(json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}
echo json_encode(['status'=>'PASS','checks'=>$n,'saved_ids'=>$ids,'save_ms'=>$times,'report_bytes'=>$sizes,'php_peak_bytes'=>memory_get_peak_usage(true),'memory_limit'=>ini_get('memory_limit')]).PHP_EOL;
