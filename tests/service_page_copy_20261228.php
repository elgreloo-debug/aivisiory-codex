<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ServicePageCopy.php';
require_once __DIR__.'/../src/ServiceWorkbench/FormSchemas.php';
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportLocale.php';
require_once __DIR__.'/../src/ApprovedHome.php';

use AIVisiory\ServiceWorkbench\{Catalog,ServicePageCopy,FormSchemas,ServiceJourney,ReportLocale};
use AIVisiory\Audit\RuleBook;
use AIVisiory\PublicSite\ApprovedHome;

function checkCopy(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
$catalog=Catalog::all();$forms=FormSchemas::all();
checkCopy(count($catalog)===39,'catalog size');
checkCopy(!array_diff_key($catalog,$forms),'all forms');
$count=0;
foreach(['en','ru','uk'] as $lang){
    $copy=ServicePageCopy::all($lang);$labels=ServicePageCopy::labels($lang);
    checkCopy(array_diff_key($catalog,$copy)===[]&&array_diff_key($copy,$catalog)===[],'copy coverage');
    checkCopy(count(array_unique(array_column($copy,'about')))===39,'unique descriptions '.$lang);
    foreach($copy as $id=>$row){
        foreach(['about','purpose','input','next'] as $field)checkCopy(is_string($row[$field])&&trim($row[$field])!=='',"$lang $id $field");
        $intro=ServicePageCopy::intro($id,7,$lang);
        checkCopy(str_contains($intro,Catalog::title($id,$lang))&&str_contains($intro,$labels['input'])&&str_contains($intro,$row['about'])&&str_contains($intro,htmlspecialchars($row['purpose'],ENT_QUOTES,'UTF-8')),"intro $id $lang");
        foreach($row['related'] as $other){
            checkCopy(isset($catalog[$other])&&$other!==$id,"related $id");
            $link=ServicePageCopy::serviceUrl(7,$lang,$other,11);
            parse_str((string)parse_url($link,PHP_URL_QUERY),$params);
            checkCopy($params===['project_id'=>'7','lang'=>$lang,'focus_service'=>$other,'url_id'=>'11'],"related scope $id");
        }
        $related=ServicePageCopy::related($id,7,$lang,11);
        checkCopy(str_contains($related,$labels['related'])&&str_contains($related,$labels['next']),"related html $id");
        checkCopy(ServiceJourney::group($id)!==null,"journey group $id");
        $r=['service'=>$id,'status'=>'NEEDS_DATA','recommendations'=>[],'detail'=>[]];
        $guide=ServiceJourney::guide($r,$lang);
        checkCopy($guide['needs_data']&&$guide['tip']===$row['next'],"guide $id $lang");
        checkCopy(str_contains(ServicePageCopy::conclusion($r,$lang),$labels['needs']),"missing data $id");
        checkCopy(str_contains(ServicePageCopy::journey($guide,7,$lang,1),$labels['recheck']),"journey $id");
        $count++;
    }
    foreach(['gsc'=>'PROJECT_DAILY_TOTALS','gsc_queries'=>'PROJECT_DISCLOSED_QUERIES','ga4'=>'PROJECT_TITLE_TOTALS'] as $id=>$method){
        $result=['service'=>$id,'status'=>'PARTIAL','recommendations'=>[],'detail'=>['method'=>$method]];
        $guide=ServiceJourney::guide($result,$lang);
        $guide['previous']=22;
        $html=ServicePageCopy::journey($guide,7,$lang,23);
        checkCopy(str_contains($html,"project_id=7&amp;lang=$lang#standard-google-export"),"upload route $lang $id");
        checkCopy(str_contains($html,'service_report_id=22#service-content')&&!str_contains($html,'service_report_id=23'),"previous report $lang $id");
        checkCopy(str_contains($html,['ru'=>'Загрузить новый отчёт','uk'=>'Завантажити новий звіт','en'=>'Upload a new report'][$lang]),"upload text $lang $id");
        checkCopy(str_contains($html,['ru'=>'сравнение по страницам','uk'=>'порівняння за сторінками','en'=>'page comparison'][$lang]),"comparison limits $lang $id");
        $result['detail']['method']='PAGE_DATA';
        $regular=ServicePageCopy::journey(ServiceJourney::guide($result,$lang),7,$lang,23);
        checkCopy(str_contains($regular,'service_report_id=23#service-workbench')&&!str_contains($regular,'#standard-google-export'),"page run $lang $id");
    }
}
$ru=RuleBook::rule('MISSING_TITLE','ru');$en=RuleBook::rule('MISSING_TITLE','en');
$rec=['evidence'=>['rule'=>'MISSING_TITLE'],'problem'=>$ru['title'],'recommended_fix'=>$ru['fix'],'implementation_steps'=>$ru['steps'],'verification_method'=>$ru['verification'],'suggested_code_or_content'=>'<title>Текст автора</title>'];
$r=['recommendations'=>[$rec],'checks'=>[],'limits'=>[]];$localized=ReportLocale::result($r,'en');
checkCopy($localized['recommendations'][0]['problem']===$en['title']&&$localized['recommendations'][0]['recommended_fix']===$en['fix'],'cross-language deterministic advice');
checkCopy($r['recommendations'][0]===$rec&&$localized['recommendations'][0]['suggested_code_or_content']===$rec['suggested_code_or_content'],'historical evidence unchanged');
$custom=$rec;$custom['recommended_fix']='Текст автора';
checkCopy(ReportLocale::recommendation($custom,'en')['recommended_fix']==='Текст автора','unknown source text preserved');
$custom['evidence']['rule']='IMPORTED_AI_SUGGESTION';
checkCopy(ReportLocale::recommendation($custom,'en')===$custom,'imported AI original preserved');
$pages=json_decode(file_get_contents(__DIR__.'/../content/public/pages.json'),true,32,JSON_THROW_ON_ERROR);
foreach(['en','ua','ru'] as $lang){
    $html=ApprovedHome::render($lang,'/aivisiory',$pages['home'][$lang],'');
    preg_match_all('~<div class="process-outcome">.*?<span>(.*?)</span></div>~s',$html,$matches);
    checkCopy(count($matches[1])===6,'six outcomes '.$lang);
    $expected=match($lang){'en'=>'Outcome:','ua'=>'Результат:','ru'=>'Результат:'};
    foreach($matches[1] as $line)checkCopy(str_starts_with($line,$expected),'outcome prefix '.$lang);
    if($lang!=='ru')checkCopy(!str_contains($html,'Результат: страница выбрана для проверки.'),'Russian outcome leak '.$lang);
}
echo "PASS $count service/locale briefs, forms, scoped links, journey states, original-text preservation and home outcome blocks\n";
