<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{Executor,HtmlServiceInput};
$n=0;$html='<html><head><title>Atlas</title></head><body><h1>Atlas</h1></body></html>';
function policyCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$invalid=[
 [['html'=>null],'INVALID_HTML'],[['html'=>false],'INVALID_HTML'],[['html'=>[]],'INVALID_HTML'],[['url'=>'https://example.org/a'],'INVALID_HTML'],
 [['html'=>$html,'unknown'=>1],'INVALID_HTML_INPUT'],[['html'=>$html,'unknown'=>null],'INVALID_HTML_INPUT'],
 [['html'=>$html,'url'=>null],'INVALID_HTML_INPUT'],[['html'=>$html,'url'=>12],'INVALID_HTML_INPUT'],
 [['html'=>$html,'_input_origin'=>null],'INVALID_HTML_INPUT'],[['html'=>$html,'_input_origin'=>'LIVE'],'INVALID_HTML_INPUT'],
 [['html'=>$html,'http_evidence'=>null],'INVALID_HTML_INPUT'],[['html'=>$html,'crawl_evidence'=>false],'INVALID_HTML_INPUT'],
 [['html'=>$html,'http_evidence'=>['headers'=>null]],'INVALID_HTML_INPUT'],[['html'=>$html,'crawl_evidence'=>['robots'=>null]],'INVALID_HTML_INPUT'],
 [['html'=>$html,'http_evidence'=>['extra'=>1]],'INVALID_HTTP_EVIDENCE'],[['html'=>$html,'crawl_evidence'=>['extra'=>1]],'INVALID_CRAWL_EVIDENCE'],
 [['html'=>$html,'url'=>'https://example.org/other'],'INVALID_HTML_INPUT']
];
foreach(['metadata','content'] as $service){
 foreach($invalid as [$data,$expected])try{Executor::run($service,$data,7,'en',['url'=>'https://example.org/a']);throw new LogicException('accepted invalid input');}catch(InvalidArgumentException $e){policyCheck($e->getMessage()===$expected,$service.' expected '.$expected.' got '.$e->getMessage());}
 $empty=Executor::run($service,[],7);policyCheck($empty['status']==='NEEDS_DATA'&&$empty['metrics']===[],'empty is not a fake measurement');
 foreach([['html'=>$html],['html'=>$html,'url'=>'https://example.org/a','http_evidence'=>[],'crawl_evidence'=>[],'_input_origin'=>'USER_IMPORTED']] as $data){$r=Executor::run($service,$data,7,'en',['url'=>'https://example.org/a']);policyCheck($r['detail']['input_contract_version']===HtmlServiceInput::VERSION,'contract version');policyCheck($r['metrics']['checks']===8,'calculation unchanged');}
}
echo "PASS $n strict HTML-envelope assertions\n";
