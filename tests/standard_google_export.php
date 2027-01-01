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

$header=substr($landing,0,strpos($landing,'/tea,'));
foreach (['landing'=>$header,'ga4'=>substr($ga,0,strpos($ga,'"<script>'))] as $dimension=>$empty) {
    try {
        Export::$dimension($empty,'large.example');
        throw new LogicException('Empty export accepted');
    } catch (AIVisiory\Google\EmptyGaExport $e) {
        verifyExport($e->source===$dimension && $e->period===['start'=>'2026-12-01','end'=>'2026-12-14']);
        foreach (['ru'=>'нет строк данных','uk'=>'немає рядків даних','en'=>'no data rows'] as $locale=>$message) {
            ob_start();
            ExportReport::render([$dimension=>false],'large.example',$locale,true,emptyGa:[$dimension=>$e->period]);
            $rendered=ob_get_clean();
            verifyExport(str_contains($rendered,$message) && str_contains($rendered,'datetime="2026-12-14"')
                && str_contains($rendered,'data-empty-ga="'.$dimension.'"'));
        }
    }
    foreach (['large.example','wrong.example'] as $domain) {
        try {
            Export::$dimension($domain==='large.example'?str_replace('Key events','Missing',$empty):$empty,$domain);
            throw new LogicException('Invalid report accepted');
        } catch (InvalidArgumentException $error) {
            verifyExport(!($error instanceof AIVisiory\Google\EmptyGaExport));
        }
    }
}
verifyExport(Export::landing($header."/no-events,4,0,0\n",'large.example')['events']===0);
echo "PASS empty GA4 period, both report kinds, three languages, missing columns, wrong host and measured zero\n";
$split=Export::landing($header."/home,80,30,0.25\n/info,120,0,0\n(not set),10,3,0.4\n(not set),4,2,0.5\n",'large.example');
verifyExport($split['sessions']===214 && $split['events']===35 && $split['converted']===null && $split['unknown']===14);
verifyExport($split['assigned']===['rows'=>2,'sessions'=>200,'events'=>30,'converted'=>20,'rate'=>0.1]
    && $split['zero']===['/info'=>120] && $split['inconsistent']['examples']===[3]
    && $split['inconsistent']['unassigned']===1 && $split['inconsistent']['assigned']===0
    && $split['inconsistent']['excess']===1);
$renderLanding=static function(array $result,string $lang):string {
    ob_start();
    ExportReport::render(['landing'=>$result],'large.example',$lang,true);
    return ob_get_clean();
};
foreach (['en'=>['Identified landing pages','more sessions with a key event','10.00%'],
          'ru'=>['Страницы с известным адресом','превышает число самих событий','10,00%'],
          'uk'=>['Сторінки з відомою адресою','перевищує кількість самих подій','10,00%']] as $lang=>[$heading,$warning,$rate]) {
    $result=$renderLanding($split,$lang);
    verifyExport(str_contains($result,$heading) && str_contains($result,$warning) && str_contains($result,'(not set) · 1')
        && substr_count($result,'role="alert"')===1 && str_contains($result,'<strong>—</strong>')
        && str_contains($result,'<b>20</b>') && str_contains($result,'<b>'.$rate.'</b>'));
}
// Invalid rows do not provide false zero-event opportunities, but their file totals remain visible.
$badRows="/private,120,0,0.25\n/rounding,3,2,0.33\n/missing,0,1,0\n/tiny,1,0,0.0000001\n";
$mixed=Export::landing($header.$badRows."/ok,3,2,0.3333333333333333\n",'large.example');
verifyExport($mixed['converted']===null && $mixed['sessions']===127 && $mixed['zero']===[]
    && $mixed['assigned']['rows']===1 && $mixed['assigned']['converted']===1
    && $mixed['inconsistent']['assigned']===4 && $mixed['inconsistent']['fractional']===2
    && $mixed['inconsistent']['no_sessions']===1 && !str_contains($renderLanding($mixed,'ru'),'/private'));
rejectedExport(fn()=>Export::landing($header.$badRows."/private,10,2,0.1\n",'large.example'));
rejectedExport(fn()=>Export::landing($header."/bad,1,1,1.000000000000000001\n",'large.example'));
$unassigned=Export::landing($header.str_repeat("(not set),10,0,0.1\n",7),'large.example');
verifyExport($unassigned['assigned']===null && $unassigned['converted']===null
    && $unassigned['inconsistent']['unassigned']===7 && $unassigned['inconsistent']['examples']===[1,2,3,4,5]
    && !str_contains($renderLanding($unassigned,'en'),'id="ga4-assigned"'));
$noVisits=Export::landing($header."/empty,0,0,0\n(not set),1,0,0\n",'large.example');
verifyExport($noVisits['assigned']['rate']===null && !str_contains($renderLanding($noVisits,'uk'),'0,00%'));
foreach (['1,0.00001'=>'&lt;0.01%','99999,0.99999'=>'&gt;99.99%'] as $input=>$formatted) {
    $edge=Export::landing($header."/edge,100000,$input\n",'large.example');
    verifyExport(str_contains($renderLanding($edge,'en'),'<b>'.$formatted.'</b>'));
}
// The preview evaluates two project factors without assigning sessions to inferred URLs or days.
$observed=$split['factors'];
verifyExport(array_keys($observed)===['H25','O11']);
foreach ($observed as $id=>$record) {
    $evidence=$record['evidence'];
    verifyExport($record['status']==='OBSERVED' && $record['source']==='USER_IMPORTED_DATA'
        && $evidence['groups']===2 && $evidence['excluded_rows']===2
        && $evidence['sessions']===200 && $evidence['converted_sessions']===20
        && $evidence['session_conversion_rate']===0.1 && $evidence['provider_verified']===false
        && $evidence['period']['start']==='2026-12-01' && $evidence['period']['end']==='2026-12-14'
        && !isset($evidence['revenue_cents']) && !str_contains(json_encode($record,JSON_THROW_ON_ERROR),'/home'));
}
verifyExport($observed['O11']['evidence']['landing_groups']===[[120,0,0],[80,20,30]]
    && array_keys($split['leaders'])===['/info','/home'] && !$unassigned['factors'] && !$noVisits['factors']);
$anonymous=Export::landing($header."/ok,30,30,1\n//foreign.example,102,0,0\n/path?secret=private,101,0,0\n",'large.example');
foreach (['en','uk','ru'] as $language) {
    $out=$renderLanding($anonymous,$language);
    verifyExport(str_contains($out,'H25') && str_contains($out,'O11') && str_contains($out,'/ok')
        && !str_contains($out,'foreign.example') && !str_contains($out,'private'));
}
$largeRows=[];
for ($i=1;$i<=10000;$i++) $largeRows[]="/item-$i,$i,0,0";
$many=Export::landing($header.implode("\n",$largeRows)."\n",'large.example');
verifyExport(count($many['leaders'])===25 && array_key_first($many['leaders'])==='/item-10000'
    && count($many['factors']['O11']['evidence']['landing_groups'])===10000
    && $many['factors']['H25']['evidence']['session_conversion_rate']==0
    && strlen(json_encode($many['factors'],JSON_THROW_ON_ERROR))<500000);
unset($largeRows,$many);
echo "PASS scoped H25 and O11, missing data, anonymous groups, leaders, privacy, 10000 rows\n";
$legacy=array_diff_key($split,['assigned'=>1,'inconsistent'=>1]);
verifyExport(str_contains($renderLanding($legacy,'en'),'role="alert"')
    && !str_contains($renderLanding($legacy,'en'),'id="ga4-assigned"'));
echo "PASS separate GA4 landing-page totals, weighted rate, anomaly scope and localized warnings\n";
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

// The chart dates define the period even if the source rows are not sorted.
$yearBoundary="Date,Clicks,Impressions,CTR,Position\n2027-01-01,1,10,10%,2\n2026-12-31,9,10,90%,1\n";
$newYear=parseExport(['chart'=>$yearBoundary]+$tables);
verifyExport($newYear['start']==='2026-12-31' && $newYear['end']==='2027-01-01' &&
    array_keys($newYear['days'])===['2026-12-31','2027-01-01']);
$oneDay=Export::ga4(str_replace(['20261201','20261214'],'20240229',$ga),'large.example');
$cross=Export::landing(str_replace(['20261201','20261214'],['20261231','20270101'],$landing),'large.example');
$renderDates=static function(array $reports,string $lang):string {
    ob_start();
    ExportReport::render($reports,'large.example',$lang,true);
    return ob_get_clean();
};
foreach (['ru'=>['31 декабря 2026 г.','1 января 2027 г.','29 февраля 2024 г.','разные периоды'],
          'uk'=>['31 грудня 2026 р.','1 січня 2027 р.','29 лютого 2024 р.','різні періоди'],
          'en'=>['December 31, 2026','January 1, 2027','February 29, 2024','different periods']] as $lang=>[$last,$first,$leap,$notice]){
    $startTag='<time datetime="2026-12-31">'.$last.'</time>';
    $endTag='<time datetime="2027-01-01">'.$first.'</time>';
    $html=$renderDates(['gsc'=>$newYear,'landing'=>$cross],$lang);
    verifyExport(substr_count($html,$startTag.' — '.$endTag)===2 && !str_contains($html,'role="alert"')
        && str_contains($html,$startTag.' → '.$endTag) && str_contains($html,'title="'.$first.'"')
        && str_contains($html,'2027-01-01</td>'));
    $different=$renderDates(['ga4'=>$oneDay,'landing'=>$cross],$lang);
    verifyExport(str_contains($different,$notice) && substr_count($different,'<time datetime="2024-02-29">'.$leap.'</time>')===1);
    $links=['pages'=>['https://large.example/a'=>'2027-01-01','https://large.example/b'=>null,
        'https://large.example/c'=>'2026-12-31'],'hosts'=>['large.example'=>3],'overlap'=>0,'dated'=>2];
    $out=$renderDates(['links'=>$links],$lang);
    verifyExport(str_contains($out,$startTag.' — '.$endTag) && str_contains($out,'<td>—</td>'));
    $weeks=$renderDates(['gsc'=>$s],$lang);
    verifyExport(str_contains($weeks,'<time datetime="2026-12-07">') && str_contains($weeks,'<time datetime="2026-12-08">'));
}
echo "PASS localized report periods, year boundaries, leap day, weekly comparison and crawl dates\n";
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

// A page row alone does not bind the daily or query tabs to that page.
verifyExport($s['scope']['kind']==='unspecified');
$onlyPage="Top pages,Clicks,Impressions,CTR,Position\nhttps://large.example/Tea,105,1400,7.5%,7.5\n";
$scoped=['pages'=>$onlyPage]+$tables;
foreach (['en'=>['Filter,Value','Search type,Web','Page','Page filter.'],
          'ru'=>['Фильтр,Значение','Тип поиска,Веб-поиск (текст)','Страница','Фильтр по странице.'],
          'uk'=>['Фільтр,Значення','Тип пошуку,Веб-пошук','Сторінка','Фільтр за сторінкою.']] as $lang=>[$title,$web,$pageName,$copy]) {
    $meta="$title\n$web\n";
    verifyExport(parseExport(['filters'=>$meta]+$scoped)['scope']['kind']==='project');
    $filter=$meta.$pageName.",https://large.example/Tea\n";
    $limited=parseExport(['filters'=>$filter]+$scoped);
    verifyExport($limited['scope']===['kind'=>'page','url'=>'https://large.example/Tea']);
    verifyExport(str_contains($renderDates(['gsc'=>$limited],$lang),$copy));
    foreach ([$filter."Country,Ukraine\n",$filter.$web."\n",str_replace('/Tea','/tea',$filter),
        str_replace('https://','contains https://',$filter),"Filter,Value\nSearch type,Video\n"] as $bad)
        verifyExport(parseExport(['filters'=>$bad]+$scoped)['scope']['kind']==='filtered');
    foreach ([str_replace('105,1400,7.5%,7.5','104,1400,7.43%,7.5',$onlyPage),
        str_replace('7.5%,7.5','7.5%,5',$onlyPage),$onlyPage."https://large.example/tea,1,10,10%,1\n"] as $bad)
        verifyExport(parseExport(['filters'=>$filter,'pages'=>$bad]+$scoped)['scope']['kind']==='filtered');
}
$chart="Date,Clicks,Impressions,CTR,Position\n";
for ($day=1;$day<=31;$day++) {
    $chart.=sprintf('2026-12-%02d,',$day).($day<21?'1,10,10%,4':($day===21?'0,0,0%,0':'3,15,20%,1'))."\n";
}
$cal=parseExport(['chart'=>$chart,'appearance'=>"Search appearance,Clicks,Impressions,CTR,Position\n<script>,1,20,5%,2\n"]+$tables);
[$first,$last]=$cal['calendar_weeks'];
verifyExport($first['start']==='2026-12-14' && $first['end']==='2026-12-20' && $first['clicks']===7 &&
    $last['start']==='2026-12-21' && $last['end']==='2026-12-27' && $last['clicks']===18 &&
    $last['impressions']===90 && $last['ctr']==20 && $last['position']==1);
verifyExport(!isset($cal['projections']['appearance']) && !$s['calendar_weeks']);
foreach (['en','ru','uk'] as $lang) {
    $html=$renderDates(['gsc'=>$cal],$lang);
    verifyExport(str_contains($html,'id="ge-calendar"') && str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>'));
}
$decline=Executor::run('decline_detection',['history'=>[['date'=>'2026-12-01','value'=>100],['date'=>'2026-12-02','value'=>80]],'_input_origin'=>'USER_IMPORTED'],1);
verifyExport(count($decline['recommendations'])===1 && $decline['recommendations'][0]['factor']===[]
    && $decline['checks'][0]['factors']===[]);
echo "PASS GSC filters, separate page and project totals, adjacent calendar weeks, scoped decline alerts\n";

require_once __DIR__.'/../src/Google/ConfirmedPageDays.php';
use AIVisiory\Google\ConfirmedPageDays;
use AIVisiory\ServiceWorkbench\ServiceInputProtocol;
$pageUrl='https://large.example/Tea';
$pageFilter="Filter,Value\nSearch type,Web\nPage,$pageUrl\n";
$pageZip=static function(array $counts,string $start='2020-03-06')use($tables,$pageFilter,$pageUrl):array {
    $chart="Date,Clicks,Impressions,CTR,Position\n";
    $date=new DateTimeImmutable($start,new DateTimeZone('UTC'));
    foreach($counts as $count){
        $chart.=$date->format('Y-m-d').",$count,100,$count%,5\n";
        $date=$date->modify('+1 day');
    }
    $sum=array_sum($counts);
    $total=100*count($counts);
    $ctr=round(100*$sum/$total,2);
    return ['chart'=>$chart,'filters'=>$pageFilter,
        'pages'=>"Top pages,Clicks,Impressions,CTR,Position\n$pageUrl,$sum,$total,$ctr%,5\n"]+$tables;
};
$confirmed=static fn(array $search)=>ConfirmedPageDays::fromExport($search,'large.example');
$counts=[3,100,95,90,85,80];
$archive=$pageZip($counts);
$exact=parseExport($archive);
foreach(['en','ru','uk'] as $language){
    foreach([[80,'NEEDS_REVIEW'],[81,'OBSERVED'],[0,'NOT_MEASURED']] as [$end,$status]){
        $days=$counts;
        if(!$end)$days[1]=0;
        else $days[5]=$end;
        $bound=$confirmed(parseExport($pageZip($days)));
        $input=ServiceInputProtocol::normalize('decline_detection',$bound->input);
        $report=Executor::run('decline_detection',$input,7,$language,['url'=>$pageUrl]);
        verifyExport($report['url']===null && $report['scope']==='SUPPLIED_DATASET');
        $result=$bound->bind($report,$pageUrl,$input,$language);
        $factor=array_column($result['checks'],null,'code')['P05'];
        verifyExport($result['scope']==='SELECTED_SUPPLIED_PAGE' && $result['url']===$pageUrl
            && $result['source']==='USER_IMPORTED' && $result['billing_status']==='NOT_BILLABLE'
            && $factor['status']===$status && $factor['evidence']['source']==='USER_DECLARED'
            && $factor['evidence']['values']===array_slice($days,-5)
            && $factor['evidence']['period']['start']==='2020-03-07' && $factor['evidence']['period']['end']==='2020-03-11'
            && $factor['evidence']['timezone']==='America/Los_Angeles' && !$factor['evidence']['independently_verified']
            && $result['recommendations']===[] && $result['detail']['alerts']===[]
            && isset($result['detail']['sustained_decline'])===($end===80));
        rejectedExport(fn()=>$bound->bind($report,strtolower($pageUrl),$input,$language));
        $unknown=$report;
        unset($unknown['detail']['data_quality']['declared_contexts']['dataset']['sampled']);
        rejectedExport(fn()=>$bound->bind($unknown,$pageUrl,$input,$language));
    }
}
foreach(["Filter,Value\nSearch type,Web\n",$pageFilter."Device,Mobile\n",$pageFilter."Page,$pageUrl\n"] as $bad)
    rejectedExport(fn()=>$confirmed(parseExport(['filters'=>$bad]+$archive)));
rejectedExport(fn()=>$confirmed($s));
rejectedExport(fn()=>$confirmed(parseExport($pageZip([90,80,70,60]))));
rejectedExport(fn()=>ConfirmedPageDays::fromExport($exact,'arge.example'));
rejectedExport(fn()=>parseExport(['chart'=>$archive['chart']."2020-03-08,95,100,95%,5\n"]+$archive));
$gap=$exact;
unset($gap['days']['2020-03-07']);
rejectedExport(fn()=>$confirmed($gap));
foreach(['-5 days','-4 days','-3 days'] as $delta){
    $start=(new DateTimeImmutable('today',new DateTimeZone('America/Los_Angeles')))->modify($delta);
    $recent=parseExport($pageZip([100,95,90,85,80],$start->format('Y-m-d')));
    if($delta==='-5 days')$confirmed($recent);
    else rejectedExport(fn()=>$confirmed($recent));
}
echo "PASS P05 exact URL, latest five closed Pacific days, DST, mixed filters, duplicates, unknown quality and zero baseline\n";
