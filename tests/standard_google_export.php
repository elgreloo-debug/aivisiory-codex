<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/ExportReport.php';
use AIVisiory\Google\{StandardExport as Export,ExportReport};

function verifyExport(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected Google export result');
}
function rejectedExport(callable $parse): void {
    try { $parse(); } catch (InvalidArgumentException) { return; }
    throw new RuntimeException('Accepted invalid export');
}
$ga="# Property: large.example – GA4\n# Start date: 20261201\n# End date: 20261214\n".
    "Page title and screen class,Views,Event count,Key events\n\"<script>,tea\",7,19,1.5\nCoffee,8,23,0\n";
$data=Export::ga4($ga,'large.example');
$landing="# Property: large.example\n# Start date: 20261201\n# End date: 20261214\n".
    "Landing page,Sessions,Key events,Session key event rate\n/tea,100,0,0\n/<script>,200,0,0\n(not set),5,2,0.4\n(not set),3,1,0\n";
$preview=Export::landing($landing,'large.example');
verifyExport($preview['unknown']===8 && $preview['sessions']===308 && $preview['converted']===2 &&
    $preview['zero']===['/<script>'=>200,'/tea'=>100]);
verifyExport(Export::landing(str_replace('5,2,0.4','5,2,0.8',$landing),'large.example')['converted']===null);
rejectedExport(fn()=>Export::landing($landing,'other.example'));
rejectedExport(fn()=>Export::landing($landing."/tea,100,0,0\n",'large.example'));
rejectedExport(fn()=>Export::landing($landing."/test,100,1,1.4\n",'large.example'));
rejectedExport(fn()=>Export::landing($ga,'large.example'));
rejectedExport(fn()=>Export::ga4($landing,'large.example'));
ob_start();
ExportReport::render(['landing'=>$preview],'large.example','en',true);
$landingHtml=ob_get_clean();
verifyExport(str_contains($landingHtml,'/&lt;script&gt;') && !str_contains($landingHtml,'<script'));
echo "PASS landing totals, duplicate unassigned buckets, inconsistent rates, escaped paths\n";
verifyExport($data['views']===15 && $data['events']===42 && $data['keys']===1.5);
rejectedExport(fn()=>Export::ga4($ga,'other.example'));
rejectedExport(fn()=>Export::ga4(str_replace('20261201','20261301',$ga),'large.example'));
rejectedExport(fn()=>Export::ga4($ga."Coffee,5,30,0\n",'large.example'));
foreach (['# Property: other.example','# Ресурс: large.example','# Дата початку: 20260101','# End date: broken'] as $conflict)
    rejectedExport(fn()=>Export::ga4($conflict."\n".$ga,'large.example'));
$days="Date,Clicks,Impressions,CTR,Position\n";
for ($i=1;$i<=14;$i++) {
    $days.=sprintf('2026-12-%02d,',$i).($i<=7?"10,100,10%,5\n":"5,100,5%,10\n");
}
$tables=['chart'=>$days,'pages'=>"Top pages,Clicks,Impressions,CTR,Position\nhttps://large.example/,1,10,10%,1\n",
    'queries'=>"Top queries,Clicks,Impressions,CTR,Position\ncoffee,1,100,1%,4\n"];
function parseExport(array $tables): array {
    $path=tempnam(sys_get_temp_dir(),'gsc');
    try {
        $zip=new ZipArchive;
        verifyExport($zip->open($path,ZipArchive::OVERWRITE)===true);
        foreach ($tables as $name=>$csv) $zip->addFromString($name.'.csv',$csv);
        $zip->close();
        return Export::search($path,'large.example');
    } finally { unlink($path); }
}
$s=parseExport($tables);
$zeroDay=str_replace('2026-12-08,5,100,5%,10','2026-12-08,0,0,0%,0',$days);
$zero=parseExport(['chart'=>$zeroDay]+$tables);
verifyExport($zero['days']['2026-12-08']['position']===null && $zero['impressions']===1300
    && $zero['clicks']===100 && $zero['position']===9500/1300 && $zero['windows'][1]['clicks']===30);
foreach (['1,0,0%,0','0,0,0%,2','0,0,3%,0'] as $invalid)
    rejectedExport(fn()=>parseExport(['chart'=>str_replace('0,0,0%,0',$invalid,$zeroDay)]+$tables));
try {
    parseExport(['chart'=>str_replace("2026-12-08,0,0,0%,0\n",'',$zeroDay)]+$tables);
    throw new RuntimeException('Missing observation included in daily changes');
} catch (InvalidArgumentException $e) {
    verifyExport($e->getMessage()===Export::MISSING_DATES);
}
foreach (['ru'=>'пропущены даты','uk'=>'пропущено дати','en'=>'Dates are missing'] as $lang=>$notice) {
    ob_start();
    ExportReport::render(['gsc'=>$zero],'large.example',$lang);
    verifyExport(str_contains(ob_get_clean(),'2026-12-08</td><td>0</td><td>0</td><td>—</td><td>—</td>'));
    ob_start();
    ExportReport::render(['gsc'=>false,'ga4'=>$data],'large.example',$lang,missingDates:true);
    $warning=ob_get_clean();
    verifyExport(str_contains($warning,$notice) && str_contains($warning,'Coffee'));
}
echo "PASS missing days distinguished from zero impressions in RU/UK/EN\n";
verifyExport($s['clicks']===105 && $s['impressions']===1400 && $s['position']===7.5);
verifyExport($s['growth']['clicks']['percent_change']===-50.0 && count($s['alerts'])===1);
verifyExport(count($s['ctr_opportunities'])===1 && count($s['ranking_opportunities'])===1);
rejectedExport(fn()=>parseExport(['chart'=>$days]));
rejectedExport(fn()=>parseExport($tables+['copy'=>$days]));
rejectedExport(fn()=>parseExport(['pages'=>str_replace('large.example','notlarge.example',$tables['pages'])]+$tables));
rejectedExport(fn()=>parseExport(['chart'=>str_replace('10%','17%',$days)]+$tables));
rejectedExport(fn()=>parseExport($tables+['oversize'=>str_repeat('x',2097153)]));
ob_start();
ExportReport::render(['ga4'=>$data,'gsc'=>$s],'large.example','ru');
$html=ob_get_clean();
verifyExport(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>'));
echo "PASS scoped GA4, independent GSC dimensions, growth, drops, invalid archives, escaped titles\n";

require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Csv,Pdf,ReportBudget,PdfBudget};
$metrics=[];
for ($i=0;$i<1000;$i++) {
    $metrics[]=['query'=>'запрос '.$i,'clicks'=>1,'impressions'=>$i<250?100:2,'position'=>5];
}
foreach (['ctr_opportunities','ranking_opportunities'] as $service) {
    $report=Executor::run($service,['gsc_metrics'=>$metrics],1,'ru');
    $encoded=json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    verifyExport(strlen($encoded)>1048576 && count($report['recommendations'])===250);
    ReportBudget::assertFits($service,$report,$encoded);
    verifyExport(ReportBudget::limit($service,$report,true)===ReportBudget::DEFAULT_BYTES);
    $other=$report;
    $other['detail']['provider_execution']=['status'=>'test'];
    verifyExport(ReportBudget::limit($service,$other)===ReportBudget::DEFAULT_BYTES);
    verifyExport(PdfBudget::limit($other)===PdfBudget::DEFAULT_LINES);
    $other=$report;
    $other['detail']['rows_checked']=1001;
    verifyExport(ReportBudget::limit($service,$other)===ReportBudget::DEFAULT_BYTES);
    rejectedExport(fn()=>ReportBudget::assertFits($service,$report,str_repeat('x',ReportBudget::SEARCH_BYTES+1)));
    $record=['id'=>1,'result'=>$report,'created_at'=>'2026-12-31 00:00:00','page_url'=>null,'service_id'=>$service];
    $csv=Csv::render($record);
    verifyExport(str_contains($csv,'result.detail.opportunities.249.query'));
    $pdf=Pdf::render($record,'ru');
    verifyExport(str_starts_with($pdf,'%PDF-') && str_ends_with(trim($pdf),'%%EOF'));
}
echo "PASS bounded storage and exports for 250 matching queries out of 1000\n";

$base=['_input_origin'=>'USER_IMPORTED','start'=>'2026-12-01','end'=>'2026-12-14'];
$projectionRows=[];
foreach ($s['days'] as $date=>$row) $projectionRows[]=['date'=>$date]+$row;
$projectDate=$base+['gsc_export'=>'project_date','rows'=>$projectionRows];
verifyExport(array_keys($s['projections'])===['page']);
$pagesOnly=Executor::run('gsc',$projectDate+['projections'=>$s['projections']],1);
verifyExport(array_keys($pagesOnly['detail']['dataset_factor_observations'])===['K01','K02','K03','K04','K06']);
foreach ([['Country','Device'],['Страна','Устройство'],['Країна','Пристрій']] as [$country,$device]) {
    $deviceCsv="$device,Clicks,Impressions,CTR,Position\nMobile,2,20,10%,5\nDesktop,0,80,0%,10\n";
    $tabs=['pages'=>"Top pages,Clicks,Impressions,CTR,Position\nhttps://large.example/private?key=confidential,1,2000,0.05%,1\n",
        'countries'=>"$country,Clicks,Impressions,CTR,Position\nPrivate Country,4,10,40%,12\n",
        'devices'=>$deviceCsv]+$tables;
    $report=parseExport($tabs);
    verifyExport($report['devices']['Mobile']['clicks']===2 && $report['countries']['Private Country']['clicks']===4);
    $input=$projectDate+['projections'=>$report['projections']];
    $output=Executor::run('gsc',$input,1);
    $facts=$output['detail']['dataset_factor_observations'];
    verifyExport($output['metrics']['clicks']===105 && $output['metrics']['impressions']===1400
        && $facts['K06']['evidence']['impressions']===2000 && $facts['K07']['evidence']['rows']===2
        && $facts['K07']['evidence']['position']==9 && $facts['K07']['evidence']['groups_without_clicks']===1
        && $facts['K08']['evidence']['clicks']===4 && $facts['K08']['evidence']['labels_retained']===false
        && !isset($facts['K05']));
    foreach (['Private Country','confidential','Mobile'] as $private)
        verifyExport(!str_contains(json_encode([$input,$output],JSON_THROW_ON_ERROR),$private));
    rejectedExport(fn()=>parseExport($tabs+['device-copy'=>$deviceCsv]));
    rejectedExport(fn()=>parseExport(['devices'=>$deviceCsv." MOBILE ,1,10,10%,4\n"]+$tabs));
    rejectedExport(fn()=>parseExport(['devices'=>str_replace('Mobile','all',$deviceCsv)]+$tabs));
}
$group=['clicks'=>1,'impressions'=>10,'position'=>4];
foreach ([null,[],['date'=>[$group]],['page'=>[]],['page'=>[['url'=>'https://large.example/']+$group]],
    ['country'=>[['country'=>'all']+$group]],['device'=>[['clicks'=>11]+$group]],
    ['device'=>[['position'=>0]+$group]],['page'=>array_fill(0,1001,$group)]] as $invalid)
    rejectedExport(fn()=>Executor::run('gsc',$projectDate+['projections'=>$invalid],1));
rejectedExport(fn()=>Executor::run('gsc_queries',$base+['gsc_export'=>'project_query',
    'rows'=>[['query'=>'tea']+$group],'projections'=>$s['projections']],1));
echo "PASS independent and anonymous Search Console page, device and country projections\n";
$daily=$base+['gsc_export'=>'project_date','rows'=>[['date'=>'2026-12-01','clicks'=>1,'impressions'=>10,'position'=>4]]];
$totals=$base+['ga4_export'=>'title_totals','views'=>12,'event_count'=>8,'key_events'=>1.25,'title_count'=>3];
foreach (['gsc'=>$daily,'ga4'=>$totals] as $service=>$payload) {
    rejectedExport(fn()=>Executor::run($service,$payload,1,'en',['url'=>'https://large.example/']));
    rejectedExport(fn()=>Executor::run($service,$payload+['factor_context'=>[]],1));
    rejectedExport(fn()=>Executor::run($service,array_diff_key($payload,['_input_origin'=>true]),1));
    rejectedExport(fn()=>Executor::run('gsc_queries',$payload,1));
}
rejectedExport(fn()=>Executor::run('ga4',$totals+['sessions'=>8],1));
rejectedExport(fn()=>Executor::run('gsc',['rows'=>[['url'=>'https://large.example/']+$daily['rows'][0]]]+$daily,1));
rejectedExport(fn()=>Executor::run('gsc',['rows'=>[['query'=>'tea']+$daily['rows'][0]]]+$daily,1));
echo "PASS project totals reject page association, mixed dimensions and missing import origin\n";
