<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;use AIVisiory\ServiceWorkbench\ReportComparison as C;
$csv="\xEF\xBB\xBFDate;Query;Page;Clicks;Impressions;CTR;Position\r\n2026-10-20;\"brake; parts\";https://example.org/a;2;100;2%;4\r\n2026-10-20;other;https://example.org/b;3;300;1%;8\r\n";$a=E::run('gsc',['_csv'=>$csv],1);if($a['metrics']['clicks']!==5||$a['metrics']['position']!=7)throw new RuntimeException('native semicolon csv arithmetic');if(C::compare($a,$a)['not_measured']===[])throw new RuntimeException('context-free CSV comparable');
$csv="Date\tPage location\tSession default channel group\tSessions\tKey events\tTotal revenue\tCurrency\n20261020\thttps://example.org/a\tOrganic Search\t10\t1\t1.234\tKWD\n";$r=E::run('ga4',['_csv'=>$csv],1);if($r['metrics']['revenue_cents']!==1234||$r['metrics']['sessions']!==10)throw new RuntimeException('native tab CSV exact money');
foreach([str_replace('1.234','1.2345',$csv),str_replace('Currency',"Currency\tcurrency",$csv)] as $bad)try{E::run('ga4',['_csv'=>$bad],1);throw new LogicException('malformed currency CSV accepted');}catch(InvalidArgumentException $e){}
echo "PASS BOM/semicolon/tab/quoted headers,GA4 minor units,unknown context and malformed CSV\n";

$head="Date,Query,Page,Clicks,Impressions,Position\n";$lines=[];for($i=0;$i<1000;$i++)$lines[]="2026-10-20,query$i,https://example.org/a,1,2,3";$large=$head.implode("\n",$lines);$r=E::run('gsc',['_csv'=>$large],1);if($r['metrics']['clicks']!==1000||$r['metrics']['impressions']!==2000)throw new RuntimeException('1000row sums');
foreach([$large."\n2026-10-20,extra,https://example.org/a,1,2,3",$head.$lines[0]."\n".$lines[0],str_replace('2026-10-20','2026-02-30',$head.$lines[0])] as $bad)try{E::run('gsc',['_csv'=>$bad],1);throw new LogicException('bad CSV accepted');}catch(InvalidArgumentException $e){}
foreach([['JPY','7',7],['USD','1.25',125],['KWD','1.234',1234]] as [$currency,$money,$expected]){$text="Date,Page,Session default channel group,Sessions,Key events,Total revenue,Currency\n20261020,https://example.org/a,Organic Search,1,0,$money,$currency\n";$r=E::run('ga4',['_csv'=>$text],1);if($r['metrics']['revenue_cents']!==$expected)throw new RuntimeException('exact currency '.$currency);}
$ctx=['source_context'=>['property'=>'sc-domain:example.org','timezone'=>'Europe/Kyiv','sampled'=>false,'complete'=>true,'filters'=>[]]];$r=E::run('gsc',['_csv'=>$head.$lines[0],'_csv_context'=>$ctx],1);if(C::compare($r,$r)['status']!=='COMPARABLE')throw new RuntimeException('complete CSV context');$ctx['source_context']['timezone']='Invalid/Zone';try{E::run('gsc',['_csv'=>$head.$lines[0],'_csv_context'=>$ctx],1);throw new LogicException('invalid timezone accepted');}catch(InvalidArgumentException $e){}
echo "PASS1000row boundary/1001reject,duplicates,dates,JPY/USD/KWD and timezone context\n";

$ua="Дата;Запит;Сторінка;КЛІКИ;Покази;Середня позиція\n2026-01-10;фільтр, олива;https://example.org/;1;50;2,4";
$ru="Дата;Страница;Канал;Сеансы;Ключевые события;Общий доход;Валюта\n20260110;https://example.org/;Organic Search;15;2,25;24,99;UAH";
$search=E::run('gsc',['_csv'=>$ua],1)['metrics'];
$traffic=E::run('ga4',['_csv'=>$ru],1)['metrics'];
if($search['clicks']!==1||$search['position']!=2.4||$traffic['revenue_cents']!==2499||$traffic['conversions']!=2.25)
 throw new RuntimeException('Localized Google CSV changed metrics');
foreach([
 ['ga4',str_replace('24,99','24,999',$ru)],
 ['ga4',str_replace('2,25','2,250',$ru)],
 ['ga4',str_replace('Сеансы','Валюта',$ru)],
 ['gsc',str_replace('КЛІКИ','Показы',$ua)],
 ['gsc',str_replace('2,4','2,400',$ua)],
 ['gsc',str_replace(';50;',';5,0;',$ua)],
] as [$service,$bad]){
 try{E::run($service,['_csv'=>$bad],1);throw new RuntimeException('Accepted ambiguous localized CSV');}
 catch(InvalidArgumentException $e){}
}
echo "PASS localized GA4 and GSC headers, fractional events, exact money, duplicate aliases and ambiguous grouping\n";
