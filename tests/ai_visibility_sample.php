<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/AIVisibilitySample.php';
use AIVisiory\ServiceWorkbench\AIVisibilitySample as Sample;
function checkSample(bool $ok,string $name):void {
    if(!$ok)throw new RuntimeException($name);
}
$base=['target'=>'https://Shop.test:443/p','entity'=>'Чай','prompts'=>['Чай','Coffee','茶']];
$row=['surface'=>'overview','model'=>'m','prompt'=>'Чай','observed_at'=>'2026-01-01T00:00:00Z',
    'state'=>'reply','answer'=>'Coffee','citations'=>['https://shop.test/p#top','https://shop.test/p']];
$empty=['state'=>'empty','answer'=>'','citations'=>[],'prompt'=>'Coffee']+$row;
$timeout=['state'=>'timeout','prompt'=>'茶']+$empty;
$input=['attempts'=>[$row,$empty,$timeout,['surface'=>'mode','citations'=>['https://shop.test/about']]+$row,
    ['surface'=>'perplexity','citations'=>['https://shop.test/p?different=1']]+$row,
    ['surface'=>'copilot','citations'=>['https://shop.test.other/p']]+$row,['surface'=>'organic']]]+$base;
$r=Sample::report($input);
checkSample($r['G22']===['tested'=>2,'planned'=>3,'percent'=>66.67],'planned denominator');
checkSample($r['G28']===['replies'=>4,'completed'=>5,'percent'=>80.0],'timeout excluded');
checkSample($r['sources']['G03']['citing_replies']===1&&$r['sources']['G04']['cited']===true,'URL normalization and host');
checkSample(array_column($r['sources'],'cited')===[true,true,null,false,false],'unknown and negative');
checkSample($r['excluded']===1&&$r['timeouts']===1&&$r['entity_matches']===0&&!$r['provider_verified'],'source scope');
checkSample(Sample::report(['attempts'=>[$timeout]]+$base)['G28']['percent']===null,'no denominator');
foreach([
    'DUPLICATE_PROMPT'=>['prompts'=>['Чай',' Чай ']],
    'DUPLICATE_ATTEMPT'=>['attempts'=>[$row,$row]],
    'INVALID_ATTEMPT'=>['attempts'=>[['state'=>'timeout']+$row]],
    'UNPLANNED_PROMPT'=>['attempts'=>[['prompt'=>'other']+$row]],
    'UNKNOWN_SURFACE'=>['attempts'=>[['surface'=>'unknown']+$row]],
    'INVALID_TIME'=>['attempts'=>[['observed_at'=>'2026-02-30T00:00:00Z']+$row]],
    'INVALID_REFERENCE'=>['attempts'=>[['citations'=>['https://user:pass@shop.test/']]+$row]],
    'MISSING_CITATIONS'=>['attempts'=>[['citations'=>null]+$row]],
    'INVALID_TEXT'=>['attempts'=>[['answer'=>'  ']+$row]],
] as $code=>$change){
    try{Sample::report($change+$input);throw new RuntimeException("Accepted $code");}
    catch(InvalidArgumentException $e){checkSample($e->getMessage()===$code,$code);}
}
echo "PASS visibility sample, 6 result checks and 9 rejected imports\n";
$mixed=['attempts'=>[
    ['origin'=>'simulation','answer'=>'Чай']+$row,
    ['origin'=>'live','surface'=>'chatgpt','answer'=>'Чай']+$row,
    ['locale_supported'=>false,'answer'=>'Чай']+$row,
    $row,
]]+$base;
$s=Sample::report($mixed);
checkSample($s['declared_live_replies']===1&&$s['unlabelled_replies']===1&&!$s['provider_verified'],'declaration only');
checkSample($s['excluded_simulations']===1&&$s['excluded_unsupported_locales']===1&&$s['G28']['completed']===2,'exclude unobserved');
checkSample($s['sources']['G03']['entity_mentioned']===false&&$s['sources']['G05']['entity_mentioned']===true,'separate surfaces');
foreach([['origin'=>null],['origin'=>'LIVE?'],['locale_supported'=>'false'],['origin'=>'live','observed_at'=>null]] as $bad){
    try{Sample::report(['attempts'=>[$bad+$row]]+$base);throw new RuntimeException('Invalid origin accepted');}
    catch(InvalidArgumentException $e){}
}
echo "PASS declared, simulated, unsupported and unattributed observations\n";
