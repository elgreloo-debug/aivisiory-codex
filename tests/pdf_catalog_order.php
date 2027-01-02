<?php
declare(strict_types=1);
// Run with a fresh, empty temporary directory. No network or customer records.
require_once __DIR__.'/../src/PageSet/PageSetPdf.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Pdf;
use AIVisiory\PageSet\{PageSetPdf,PageSetText};
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
require_once __DIR__.'/support/PdfOrder.php';
[$split]=\AIVisiory\ServiceWorkbench\PdfPagination::split(["Title","a","b","c"],[0,1,1,1],[1,0],3);
pdfCheck($split===[["Title","a","b"],["c"]],"orphan heading with full-page paragraph");
$dir=$argv[1];
$manifest=json_decode(pdfRead('php tests/support/catalog_pdf_matrix.php',$dir),true,512,JSON_THROW_ON_ERROR);
pdfCheck(count($manifest)===117,'catalog coverage');
foreach(['ru'=>'Важность: критическая','uk'=>'Важливість: критична','en'=>'Severity: critical'] as $lang=>$line){
    $text=pdfRead('pdftotext -enc UTF-8',"$dir/$lang-action_plan.pdf");
    pdfCheck(str_contains($text,$line)&&($lang==='en'||!str_contains($text,'critical')),"Localized action plan severity $lang");
    $priority=['ru'=>'Приоритет: высокий','uk'=>'Пріоритет: високий','en'=>'Priority: high'][$lang];
    $conversions=pdfRead('pdftotext -enc UTF-8',"$dir/$lang-conversion_opportunities.pdf");
    pdfCheck(str_contains($conversions,$priority)&&str_contains($conversions,'NO_RECORDED_CONVERSIONS'),"Localized conversion priority $lang");
    pdfCheck(str_contains($text,'REVIEW_NOINDEX_META'),"Keep technical code $lang");
}
foreach(['en','ru','uk','ua'] as $lang){
    foreach(['critical','high','medium','low'] as $level){
        pdfCheck(\AIVisiory\ServiceWorkbench\PdfText::field('severity',$level,$lang)===\AIVisiory\ServiceWorkbench\PdfText::state($level,$lang),"Consistent severity $level $lang");
    }
    foreach(['P0','vendor_code','0'] as $literal){
        pdfCheck(\AIVisiory\ServiceWorkbench\PdfText::field('priority',$literal,$lang)===$literal,"Keep priority ID $lang");
    }
    pdfCheck(\AIVisiory\ServiceWorkbench\PdfText::field('query','high',$lang)==='high',"Keep query $lang");
    pdfCheck(\AIVisiory\ServiceWorkbench\PdfText::field('severity','vendor_code',$lang)==='vendor_code',"Keep unknown severity $lang");
}
foreach(['en','ru','uk','ua'] as $lang){
    $title='A01';
    $long='https://example.com/'.str_repeat('abc',650);
    $a01=Pdf::a01(['title'=>$title,'lines'=>array_merge(array_fill(0,46,'Line'),['',''])],1,$lang);
    pdfCheck(substr_count($a01,'/Type /Page ')===1,'separator-only page');
    $bytes=Pdf::a01(['title'=>$title,'lines'=>[$long,'Привіт · Ёж · 100%']],5,$lang);
    file_put_contents("$dir/$lang-a01.pdf",$bytes);
    $manifest["$lang-a01"]=[$long,'Привіт · Ёж · 100%'];
    $saved=['id'=>17,'created_at'=>'2026-12-18','result'=>['source'=>'USER_SUPPLIED_PAGE_SET','internal_link_graph'=>['pages'=>2]]];
    file_put_contents("$dir/$lang-graph.pdf",PageSetPdf::render($saved,$lang));
    $manifest["$lang-graph"]=[PageSetText::graphLabels($lang)['graph'],'#17'];
}
$pages=0;
foreach($manifest as $key=>$expected)$pages+=inspectCatalog("$dir/$key.pdf",explode('-',$key)[0],$expected);
echo 'PASS PDF catalog '.count($manifest)." exports, $pages pages, tagged order, bounds, localized footers and content\n";

foreach(['en'=>'Canonical conflicts','ru'=>'Конфликт canonical','uk'=>'Конфлікт canonical'] as $lang=>$title){
    $text=pdfRead('pdftotext',"$dir/$lang-page_seo.pdf");
    pdfCheck(str_contains($text,$title)&&!str_contains($text,'CANONICAL_CONFLICT'),"canonical $lang");
    foreach(\AIVisiory\Audit\RuleBook::codes() as $code){
        $name=\AIVisiory\ServiceWorkbench\PdfText::checkTitle($code,$lang);
        pdfCheck($name!==''&&$name!==$code,"$code $lang");
    }
    foreach(['A01','F04','LEGACY_UNKNOWN'] as $code)
        pdfCheck(\AIVisiory\ServiceWorkbench\PdfText::checkTitle($code,$lang)===$code,"missing $code");
}
echo "PASS localized PDF audit titles and unknown code fallback\n";

foreach(['en'=>'Upper limit for good results','ru'=>'Верхняя граница хорошего результата','uk'=>'Верхня межа доброго результату'] as $lang=>$label){
    $input=['assessment'=>['thresholds'=>['good_max'=>0.1]],'keyword_volumes'=>['date'=>50,'some_query'=>200],
        'candidates'=>[['source_index'=>0,'query'=>'my_date']],'distinct'=>2,'invalid_targets'=>0];
    $before=$input;
    $lines=\AIVisiory\ServiceWorkbench\PdfText::evidence($input,$lang);
    pdfCheck($input===$before&&count($lines)===7&&str_ends_with($lines[0],"$label: 0.1"),"nested labels $lang");
    pdfCheck(str_ends_with($lines[1],' · date: 50')&&str_ends_with($lines[2],' · some_query: 200'),"literal terms $lang");
    pdfCheck(str_contains($lines[3],' #1 · ')&&str_ends_with($lines[3],': 0')&&str_ends_with($lines[4],': my_date'),"list values $lang");
    pdfCheck(!preg_match('/good_max|source_index|invalid_targets|\[0\]/',implode("\n",$lines)),"raw keys $lang");
    $file="$dir/$lang-page_seo.pdf";
    $tree=pdfRead('pdfinfo -struct-text',$file);
    $fixture=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
    $report=\AIVisiory\ServiceWorkbench\Executor::run('page_seo',$fixture['inputs']['page_seo'],7,$lang,['url'=>$fixture['url']]);
    $codes=array_column($report['checks'],'code');
    pdfCheck(count(array_unique($codes))===90&&!array_diff(['C11','C12','C19','E14'],$codes),"SEO checks $lang");
    pdfCheck(substr_count($tree,'H3 (block)')===count($codes),"check headings $lang");
    foreach($codes as $id){
        $name=preg_quote(\AIVisiory\ServiceWorkbench\PdfText::checkTitle($id,$lang),'~');
        pdfCheck(preg_match_all('~H3 \(block\)\s+"'.$name.' — ~u',$tree)===1,"$id heading $lang");
    }
    pdfCheck(preg_match('/^Pages:\s+(\d+)/m',pdfRead('pdfinfo',$file),$match)&&$match[1]<=12,"compact SEO $lang");
}
echo "PASS nested labels, literal search terms, SEO page budget and 90 unique headings per language\n";
$rec=['service'=>'page_seo','data_source'=>'USER_SUPPLIED_HTML'];
foreach([0,99] as $amount){
    $cost=['status'=>'UNKNOWN_NOT_ZERO','currency'=>'EUR','amount'=>$amount,'source'=>'supplier'];
    $actual=\AIVisiory\ServiceWorkbench\RecommendationValueText::value($rec,'cost',$cost,'ru',true);
    pdfCheck(str_contains($actual,"Сумма: $amount")&&str_contains($actual,"EUR")&&str_contains($actual,"supplier"),'preserve supplied costs and source');
}

foreach(['en','ru','uk'] as $locale){
    foreach(['rank_tracking','competitor_analysis','content_gaps','cannibalization','search_intent','seo_copilot','pagespeed'] as $service){
        $visible=pdfRead('pdftotext -raw',"$dir/$locale-$service.pdf");
        foreach(['queries_with_same_context_overlap','referenced_actions','reviewable_suggestions','gap_evidence','USER_IMPORTED','ranked_urls','field_samples','lcp_ms'] as $key){
            pdfCheck(!str_contains($visible,$key),"$locale $service exposed $key");
        }
        if($service==='rank_tracking'){
            $heading=\AIVisiory\ServiceWorkbench\Text::get($locale)["evidence"];
            pdfCheck(!str_contains($visible,$heading),"empty evidence heading $locale");
            pdfCheck(substr_count($visible,'https://example.org/page')===1&&!str_contains($visible,'· ·'),"duplicate URL or empty separator $locale");
        }
    }
    $row=['position'=>1,'url'=>'https://example.org/','title'=>'0','snippet'=>'field_samples','features'=>['reviewable_suggestions']];
    $rank=\AIVisiory\ServiceWorkbench\PdfText::rankLines(['observations'=>[$row],'method'=>'Custom method'],['SERP','Source','Position'],$locale);
    pdfCheck($rank[2]==='Position 1 — 0 · https://example.org/ · field_samples · reviewable_suggestions'&&$rank[3]==='Custom method','literal SERP input');
}
echo "PASS system labels in 21 exports and literal SERP inputs\n";
