<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/DecisionLab.php';
use AIVisiory\Research\DecisionLab as Lab;

function verifyDecision(bool $v):void{
    if(!$v)throw new RuntimeException('Decision check failed at line '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);
}
function refusedDecision(int $type,array $rows):void{
    try{Lab::run($type,'example.org',$rows,'ru');}
    catch(InvalidArgumentException){return;}
    throw new RuntimeException("Expected rejection of $type");
}
$examples=fn($id)=>Lab::sample($id,'example.org');
$run=fn($id,$rows)=>Lab::run($id,'example.org',$rows,'ru');
$distinct=[];
$coffee=$examples(22)[0];
$alias='https://EXAMPLE.org/coffee';
refusedDecision(22,[$coffee,['url'=>$alias]+$coffee]);
refusedDecision(22,[['url'=>'https://example.org']+$coffee,['url'=>'https://EXAMPLE.org/']+$coffee]);
foreach([24=>'controlUrl',27=>'linkFrom',28=>'secondUrl'] as $type=>$field)
    refusedDecision($type,[[$field=>$alias]+$examples($type)[0]]);
foreach(['/Coffee','/coffee?A','/coffee?a'] as $path)$distinct[]=['url'=>'https://example.org'.$path]+$coffee;
verifyDecision(count($run(22,[$coffee,...$distinct])['items'])===4);
foreach(Lab::NAMES as $id=>$label){
    $rows=$examples($id);
    foreach(['ru','en','uk'] as $lang){
        $data=Lab::run($id,'example.org',$rows,$lang);
        verifyDecision(count($data['items'])===count($rows)&&$data['items'][0]['action']!=='');
    }
    refusedDecision($id,[$rows[0],$rows[0]]);
    refusedDecision($id,[['url'=>'https://example.org.outside.test/']+$rows[0]]);
    refusedDecision($id,[['date'=>'2026-02-29']+$rows[0]]);
    refusedDecision($id,[['extra'=>1]+$rows[0]]);
}
$leads=$run(22,$examples(22));
verifyDecision($leads['total']===-20&&$leads['items'][0]['score']===-22&&str_contains($leads['items'][0]['fact'],'-12'));
refusedDecision(22,[['sessionsBefore'=>0]+$examples(22)[0]]);
$pages=$examples(23);
verifyDecision($run(23,$pages)['items'][0]['score']===30.0);
refusedDecision(23,[$pages[0],['currency'=>'EUR']+$pages[1]]);
refusedDecision(23,[['targetMinPct'=>101]+$pages[0]]);
verifyDecision(str_contains($run(23,[['marginPerLead'=>null]+$pages[0]])['items'][0]['fact'],'заявок'));
verifyDecision(str_contains($run(23,[['conversionPct'=>null]+$pages[0]])['items'][0]['fact'],'кликов'));
verifyDecision(abs($run(24,$examples(24))['items'][0]['score']-12)<1e-6);
verifyDecision(str_contains($run(24,[['before'=>0]+$examples(24)[0]])['items'][0]['action'],'Нет базы'));
verifyDecision($run(25,$examples(25))['items'][0]['score']===1);
verifyDecision($run(26,[['approved'=>true,'inStock'=>false]+$examples(26)[0]])['items'][0]['score']===2);
refusedDecision(27,[['linkFrom'=>'https://test.example/']+$examples(27)[0]]);
verifyDecision($run(28,$examples(28))['items'][0]['score']===1);
verifyDecision($run(29,$examples(29))['items'][0]['score']===1);
refusedDecision(29,[['rankBefore'=>0]+$examples(29)[0]]);
echo "PASS eight decisions, three locales, scope, date, duplicates, missing costs, controls and rank reversals\n";
verifyDecision($leads['periods']===['2026-02-04 – 2026-03-03','2026-03-04 – 2026-03-31']);
$markup=$run(27,[['topic'=>'</script>']+$examples(27)[0]])['items'][0]['schema'];
verifyDecision(!str_contains($markup,'</script>')&&json_decode($markup,true)['@type']==='WebPage');
verifyDecision($run(25,[['citation'=>'']+$examples(25)[0]])['items'][0]['score']===1);
