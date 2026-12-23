<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/TrafficBacktest.php';
require_once __DIR__.'/../src/Research/Study.php';
use AIVisiory\Research\{TrafficBacktest,Study};
$study=new Study('example.org');
$draft=$study->examples(16)[1];
$rows=static fn(array $rows)=>$study->run(16,$rows)['result'];
$plan=$rows([$draft,array_replace($draft,['date'=>'2026-03-03','visits'=>500])]);
$current=$rows([array_replace($draft,['complete'=>true,'actual'=>1100,'visits'=>1100]),
    array_replace($draft,['date'=>'2026-03-03','complete'=>true,'actual'=>400])]);
$accuracy=TrafficBacktest::compare($plan,$current);
if($accuracy!==['pairs'=>2,'excluded'=>0,'inside'=>1,'mae'=>100.0,'bias'=>0.0,'wape'=>13.33])
    throw new RuntimeException(json_encode($accuracy));
$a=$plan[0];$b=$current[0];
foreach([[[$a],[$a]],[[$b],[$b]],[[$a,$a],[$b]],[[$a],[$b,$b]],[[$a],[['currency'=>'EUR']+$b]],
    [[$a],[['actual'=>0.5]+$b]],[[['actual'=>12]+$a],[$b]]] as [$first,$last]){
    $missing=TrafficBacktest::compare($first,$last);
    if($missing['pairs'] || !$missing['excluded'] || $missing['mae']!==null || $missing['wape']!==null)
        throw new RuntimeException('Unmatched observations counted');
}
$zero=TrafficBacktest::compare([$a],[['actual'=>0]+$b]);
if($zero['wape']!==null || $zero['mae']!==1000.0)throw new RuntimeException('Zero denominator');
$normal=$accuracy;$planId=1;$version=2;
foreach([0,1,2] as $index){
    $tr=static fn(string $s)=>explode('|',$s)[$index];
    foreach([$normal,$missing,$zero] as $stats){
        $accuracy=$stats;
        ob_start();require __DIR__.'/../src/Research/TrafficBacktestView.php';$html=ob_get_clean();
        if(!str_contains($html,'#1') || str_contains($html,'|') || substr_count($html,'<dt>')!==($stats['pairs']?4:0))
            throw new RuntimeException('Invalid localized panel');
    }
}
echo "PASS forecast accuracy, duplicate periods, changed currency, incomplete data, zero and 3 locales\n";
