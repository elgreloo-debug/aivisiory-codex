<?php
declare(strict_types=1);
use AIVisiory\Research\{Study,StudyFocus,GrowthBrief};
require_once __DIR__.'/../src/Research/Study.php';
require_once __DIR__.'/../src/Research/StudyFocus.php';
require_once __DIR__.'/../src/Research/GrowthBrief.php';
$labels=require __DIR__.'/../src/Research/StudyLabels.php';
$study=new Study('example.org');
foreach(range(10,21) as $type){
    $rows=$study->run($type,$study->examples($type))['result'];
    [$focus,$tip]=StudyFocus::select($type,$rows);
    foreach(range(0,2) as $lang){
        $tr=static fn($s)=>explode('|',$s)[$lang];
        $html=GrowthBrief::render($type,$rows,$focus,$tr,$tip,true,$labels);
        if(!str_contains($html,'DEMO')||!str_contains($html,$tr('Как проверить|Як перевірити|How to verify')))throw new RuntimeException("Brief $type");
    }
}
$r=$study->examples(16)[0];
$r['lowVisits']=100;
$r['actual']=$r['seasonal'];
$rows=$study->run(16,[$r])['result'];
[$focus]=StudyFocus::select(16,$rows);
if($rows[0]['action']!=='monitor'||$rows[0]['lowProfit']!==-52.0||$rows[0]['highProfit']!==704.0||count($focus)!==1)throw new RuntimeException('Loss missing');
$rows=[['date'=>'2026-01-01','query'=>'before'],['date'=>'2026-01-02','query'=>'</textarea><script>']];
$html=GrowthBrief::render(10,$rows,[],$tr,'',false,$labels);
if(str_contains($html,'<script>')||str_contains($html,'before')||!str_contains($html,'&lt;script&gt;'))throw new RuntimeException('Unsafe or stale brief');
echo "PASS 36 briefs, downside loss, escaped latest row\n";
require_once __DIR__.'/../src/Research/PageProfit.php';
$rows=$study->run(15,$study->examples(15))['result'];
$form=AIVisiory\Research\PageProfit::render($rows,$tr,true);
if(substr_count($form,'<option')!==1||!str_contains($form,'data-amount="120.00"'))throw new RuntimeException('Duplicate attribution');
if(Study::precision('JPY')!==0||Study::precision('KWD')!==3)throw new RuntimeException('Currency precision');
echo "PASS single revenue row across attribution models\n";
