<?php
declare(strict_types=1);
use AIVisiory\Dashboard\ProjectComparisonView;

require_once __DIR__.'/../src/Dashboard/ProjectComparisonView.php';

function comparisonResultCheck(bool $condition,string $message):void {
    if(!$condition)throw new RuntimeException($message);
}
function comparisonPanel(array $saved,string $lang,?array $previous=null):string {
    $page=ProjectComparisonView::render([],[],'',$lang,42,$saved,false,[],$previous);
    $start=strpos($page,'<section id="comparison-result"');
    if($start===false)throw new RuntimeException('Missing comparison result');
    $html=substr($page,$start,strpos($page,'</main>',$start)-$start);
    $text=strip_tags($html);
    comparisonResultCheck(!preg_match('/A19|B26|B27|NEEDS_REVIEW|NOT_MEASURED|OBSERVED|USER_SUPPLIED|factor_|candidate_count/',$text),
        "Raw labels in $lang");
    comparisonResultCheck(!str_contains($html,'raw-source-text')&&!str_contains($html,'<img'),"Unsafe data in $lang");
    comparisonResultCheck(!str_contains($text,'Сырые советы')&&!str_contains($text,'Raw instructions'),"Wrong language in $lang");
    if($lang==='en')comparisonResultCheck(!preg_match('/\p{Cyrillic}/u',$text),'Cyrillic in English report');
    return $html;
}
$base=['id'=>62,'target_url_id'=>84,'base_report_id'=>179,'report'=>[
    'url'=>'https://example.org/p?q=<img onerror=alert(1)>',
    'actionable_summary'=>['findings'=>[
        ['id'=>'factor_A19','evidence'=>'raw-source-text','recommendation'=>'Raw instructions'],
        ['id'=>'factor_B26','evidence'=>'raw-source-text','recommendation'=>'Сырые советы'],
    ]],
    'canonical_factor_report'=>['factors'=>[
        'A19'=>['status'=>'NEEDS_REVIEW','evidence'=>['selected_sample_incoming_links'=>0,
            'selected_sample_page_count'=>6,'link_snapshot_provenance'=>[
                'earliest_captured_at'=>'2026-06-01 01:00:00','latest_captured_at'=>'2026-06-02 02:00:00']]],
        'B26'=>['status'=>'NEEDS_REVIEW','evidence'=>['candidate_count'=>4]],
        'B27'=>['status'=>'NEEDS_REVIEW','evidence'=>['candidate_count'=>7]],
    ]],
    'keyword_comparison_scope'=>['page_count'=>5],
]];
$links=$base+['comparison_mode'=>'links','source'=>'USER_SUPPLIED_PROJECT_PAGE_LINKS'];
$keywords=$base+['comparison_mode'=>'keywords','source'=>'USER_SUPPLIED_KEYWORD_TARGETS'];
$previous=$base;
$previous['id']=55;
$previous['report']['canonical_factor_report']['factors']=[
    'A19'=>['status'=>'OBSERVED','evidence'=>['selected_sample_incoming_links'=>2]],
    'B26'=>['status'=>'OBSERVED','evidence'=>['candidate_count'=>0]],
    'B27'=>['status'=>'NEEDS_REVIEW','evidence'=>['candidate_count'=>8]],
];
$versions=[
    'ru'=>['Общие фразы','Фразы конкурентов','Проверьте спрос','Недостаточно данных','Требует внимания','Проверьте, с каких страниц','Позиции и показы в поиске не измерялись.'],
    'uk'=>['Спільні фрази','Фрази конкурентів','Перевірте попит','Недостатньо даних','Потребує уваги','Перевірте, з яких сторінок','Позиції та покази в пошуку не вимірювалися.'],
    'en'=>['Phrases shared','Competitor phrases','Check demand','Insufficient data','Review needed','Review links','Search positions and impressions were not measured.'],
];
foreach($versions as $language=>[$overlap,$gap,$tip,$missing,$review,$linkTip,$limit]){
    $html=comparisonPanel($keywords,$language,$previous+['comparison_mode'=>'keywords']);
    foreach([$overlap,$gap,$tip,$review,$limit,'0 → 4','8 → 7','#55','data-factor="B26"','data-factor="B27"',
        'focus_service=cannibalization','focus_service=content_gaps','url_id=84','check_id=179','&lt;img'] as $needle){
        comparisonResultCheck(str_contains($html,$needle),"Missing $needle in $language");
    }
    comparisonResultCheck(!str_contains($html,'A19')&&!str_contains($html,$linkTip),'Keywords rendered link evidence');
    $without=$keywords;
    unset($without['report']['canonical_factor_report']['factors']['B27']);
    $html=comparisonPanel($without,$language,$links);
    comparisonResultCheck(str_contains($html,$missing)&&str_contains($html,'<strong>—</strong>')
        &&!str_contains($html,'comparison-delta')&&!str_contains($html,$tip),'Missing competitor evidence must stay unmeasured');
    $zero=$keywords;
    $zero['report']['canonical_factor_report']['factors']['B27']=['status'=>'OBSERVED','evidence'=>['candidate_count'=>0]];
    $html=comparisonPanel($zero,$language);
    comparisonResultCheck(str_contains($html,'<strong>0</strong>')&&!str_contains($html,$missing)&&!str_contains($html,$tip),'Zero treated as missing');
    $oldLinks=$previous+['comparison_mode'=>'links'];
    $html=comparisonPanel($links,$language,$oldLinks);
    foreach([$linkTip,$review,'data-status-change="OBSERVED → NEEDS_REVIEW"','2 → 0','2026-06-02 02:00:00','report_id=55'] as $needle)
        comparisonResultCheck(str_contains($html,$needle),"Missing link evidence in $language");
    comparisonResultCheck(!str_contains($html,'B26')&&!str_contains($html,'B27'),'Links rendered keyword evidence');
    $oldLinks['target_url_id']=85;
    comparisonResultCheck(!str_contains(comparisonPanel($links,$language,$oldLinks),'comparison-delta'),'Cross-page comparison');
}
$oldSet=$previous;
$oldSet['comparison_mode']='links';
$oldSet['report']['canonical_factor_report']['factors']['A19']['evidence']['link_snapshot_provenance']['captured_at_by_url']=['https://example.org/a'=>1];
$newSet=$links;
$newSet['report']['canonical_factor_report']['factors']['A19']['evidence']['link_snapshot_provenance']['captured_at_by_url']=['https://example.org/b'=>2];
$changed=comparisonPanel($newSet,'en',$oldSet);
comparisonResultCheck(str_contains($changed,'The page selection changed')&&!str_contains($changed,'2 → 0'),'no misleading delta after scope change');
$fresh=$links;
$fresh['report']['canonical_factor_report']['factors']['A19']['evidence']['self_links_excluded']=true;
foreach(['ru'=>'Способ подсчёта','uk'=>'Спосіб підрахунку','en'=>'The counting method'] as $lang=>$message){
    $mixed=comparisonPanel($fresh,$lang,$previous+['comparison_mode'=>'links']);
    comparisonResultCheck(str_contains($mixed,$message)&&!str_contains($mixed,'2 → 0'),'Comparing incompatible methods '.$lang);
}
echo "PASS comparison results in RU, UK and EN, distinct evidence, previous report and missing data\n";
