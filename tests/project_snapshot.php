<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectSnapshot.php';
use AIVisiory\Dashboard\ProjectSnapshot;
function expectSeries(int $kind,array $rows,array $expected):void {
    if(ProjectSnapshot::daily($kind,'shop.test',$rows)!==$expected)throw new RuntimeException("Bad series $kind");
}
$a=['date'=>'2025-01-03','url'=>'https://shop.test/a','market'=>'US'];
$b=array_replace($a,['date'=>'2025-01-02']);
expectSeries(109,[$a+['visits'=>0],$b+['visits'=>28],$b+['visits'=>28]],['2025-01-03'=>0.0,'2025-01-02'=>28.0]);
expectSeries(109,[$a+['visits'=>45],array_replace($b,['market'=>'CA','visits'=>12])],['2025-01-03'=>45.0]);
expectSeries(109,[$a+['visits'=>45],array_replace($b,['date'=>'2025-01-01','visits'=>42])],['2025-01-03'=>45.0]);
$geo=$a+['engine'=>'Answer','tone'=>'neutral','evidence'=>'https://evidence.test/x'];
expectSeries(105,[$geo+['query'=>'red','mentioned'=>1],$geo+['query'=>'blue','mentioned'=>0]],['2025-01-03'=>50.0]);
expectSeries(107,[$a+['query'=>'red','landing'=>$a['url'],'rank'=>4],$a+['query'=>'blue','landing'=>$a['url'],'rank'=>7]],['2025-01-03'=>5.5]);
$examples=(new AIVisiory\Research\Study('shop.test'))->examples(15);
expectSeries(15,$examples,[]);
$examples[0]['transaction']='order-A';
$examples[1]['transaction']='order-A';
expectSeries(15,$examples,['2026-03-01'=>1.0]);
try{ProjectSnapshot::daily(109,'another.test',[$a+['visits'=>1]]);throw new RuntimeException('Wrong host allowed');}catch(InvalidArgumentException){}
echo "PASS project metrics, zero, duplicates, cohort, gaps, demo, host\n";
