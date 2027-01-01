<?php
declare(strict_types=1);
use AIVisiory\Google\{LinkingPages,LinkInventory};
use AIVisiory\ServiceWorkbench\{Executor,ReportBudget,ReportDetailGrid,CompactServiceResponse};
require_once __DIR__.'/../src/Google/LinkingPages.php';
require_once __DIR__.'/../src/Google/LinkInventory.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';

$assert=static function(bool $value,string $why):void{if(!$value)throw new RuntimeException($why);};
$reject=static function(callable $fn):void{
    try{$fn();}catch(InvalidArgumentException){return;}
    throw new RuntimeException('Expected invalid inventory or budget');
};
$a=['name'=>'large.example-Latest links-2026-12-31.csv','text'=>"Linking page,Last crawled\nhttps://one.example/secret-marker,2026-12-01\n"];
$b=['name'=>'large.example-More sample links-2026-12-31.csv','text'=>"Linking page\nhttps://two.example/b\nhttps://one.example/secret-marker#same\n"];
$parse=static fn($files)=>LinkingPages::parse($files,'large.example');
$links=$parse([$a,$b]);
$inv=LinkInventory::fromParsed($links);
$assert($inv->digest===LinkInventory::fromParsed($parse([$b,$a]))->digest,'unstable identity');
$assert($inv->lists['pages']===[['https://one.example/secret-marker','2026-12-01',3],['https://two.example/b',null,1]],'source masks');
$assert(!str_contains(json_encode($inv->summary),'secret-marker'),'summary URL exposure');
foreach(['dated','presence','pages','overlap','hosts','rows'] as $field){
    $invalid=$links;
    unset($invalid[$field]);
    $reject(static fn()=>LinkInventory::fromParsed($invalid));
}
$r=Executor::run('backlinks',$inv->summary,1);
$reject(static fn()=>Executor::run('backlinks',$inv->summary+['source_inventory'=>$inv->lists],1));
$assert(!LinkInventory::eligible($r),'summary projection');
$r['detail']['source_inventory']=$inv->lists;
$saved=['id'=>9,'service_id'=>'backlinks','result'=>$r];
$ui=CompactServiceResponse::prepare($saved,'compact');
$assert(ReportDetailGrid::eligible($saved)&&$ui['detail_grid']['count']===2
    &&!str_contains(json_encode($ui),'secret-marker'),'compact');
$assert(CompactServiceResponse::prepare($saved,null)===$saved,'full JSON');
$raw=str_repeat('x',ReportBudget::DEFAULT_BYTES+$inv->bytes);
ReportBudget::assertFits('backlinks',$r,$raw,false,$inv);
$reject(static fn()=>ReportBudget::assertFits('backlinks',$r,$raw.'x',false,$inv));
$reject(static fn()=>ReportBudget::assertFits('backlinks',$r,$raw));
$reject(static fn()=>ReportBudget::assertFits('backlinks',$r,$raw,true,$inv));
$reject(static fn()=>ReportBudget::assertFits('backlinks',$r,$raw,false,LinkInventory::fromParsed($parse([$a]))));
foreach(['source','billing','count','method','structure','provider','targets','version','fixture'] as $case){
    $v=$r;
    switch($case){
        case 'source':$v['source']='USER_SUPPLIED_DATA';break;
        case 'billing':$v['billing_status']='CHARGED';break;
        case 'count':$v['metrics']['source_hosts']=0;break;
        case 'method':$v['detail']['method']='foreign';break;
        case 'structure':unset($v['detail']['source_inventory']['pages']);break;
        case 'provider':$v['detail']['provider_execution']=[];break;
        case 'targets':$v['detail']['links']=[];break;
        case 'version':$v['detail']['source_inventory']['version']='unknown';break;
        case 'fixture':$v['input_provenance']['fixture_is_demo']=true;break;
    }
    $bad=['result'=>$v]+$saved;
    $assert(!ReportDetailGrid::eligible($bad)&&CompactServiceResponse::prepare($bad,'compact')===$bad,'scope '.$case);
}
echo "PASS GSC summary isolation, stable file order, private URLs, exact storage limit, 9 mismatches\n";
