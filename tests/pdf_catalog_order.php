<?php
declare(strict_types=1);
// Run with a fresh, empty temporary directory. No network or customer records.
require_once __DIR__.'/../src/PageSet/PageSetPdf.php';
use AIVisiory\ServiceWorkbench\Pdf;
use AIVisiory\PageSet\{PageSetPdf,PageSetText};
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
function pdfCheck(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
}
function pdfRead(string $command,string $file):string{
    exec($command.' '.escapeshellarg($file).(str_starts_with($command,'pdftotext')?' -':''),$lines,$status);
    pdfCheck($status===0,$command.' '.$file);
    return implode("\n",$lines);
}
function pdfCompact(string $text):string{return preg_replace('/\s+/u','',$text);}
function inspectCatalog(string $file,string $lang,array $fields):int{
    $bytes=file_get_contents($file);
    $locale=$lang==='ua'?'uk':$lang;
    pdfCheck(str_contains($bytes,"/Lang ($locale)")&&!str_contains($bytes,'pdfuaid:'),"$file metadata");
    $xml=new DOMDocument();
    pdfCheck($xml->loadXML(pdfRead('pdftotext -bbox-layout -enc UTF-8',$file).' ',LIBXML_NONET),"$file bbox");
    $pages=$xml->getElementsByTagName('page');
    pdfCheck($pages->length>0,"$file pages");
    $visible='';
    foreach($pages as $index=>$page){
        $bottom=0;$body='';$footer='';
        foreach($page->getElementsByTagName('line') as $line){
            $top=(float)$line->getAttribute('yMin');
            pdfCheck($top>=$bottom-0.1&&$top>20&&(float)$line->getAttribute('xMin')>=45&&(float)$line->getAttribute('xMax')<=550,"$file $index overlap or overflow");
            $bottom=(float)$line->getAttribute('yMax');
            pdfCheck($bottom<826,"$file $index bottom");
            if($top>60&&$bottom<800)$body.=pdfCompact($line->textContent);
            if($bottom>=800)$footer.=pdfCompact($line->textContent);
        }
        $label=['en'=>'Page','ru'=>'Страница','uk'=>'Сторінка'][$locale];
        pdfCheck($body!==''&&$footer===$label.($index+1).'/'.$pages->length,"$file $index empty or footer");
        $visible.=$body;
    }
    pdfCheck(!str_contains($visible,'{"'),"$file raw recommendation object");
    pdfCheck(!preg_match("/(?:Status|Состояние|Стан):(?:PASS|ISSUE|NOT_APPLICABLE|SAMPLE_ONLY)/u",$visible),"$file untranslated status");
    $tree=pdfRead('pdfinfo -struct-text',$file);
    preg_match_all('/^\s*"(.*)"$/mu',$tree,$parts);
    pdfCheck(substr_count($tree,'H1 (block)')===1&&pdfCompact(implode('',$parts[1]))===$visible,"$file reading order");
    foreach($fields as $field)pdfCheck(str_contains($visible,pdfCompact($field)),"$file missing $field");
    return $pages->length;
}
[$split]=\AIVisiory\ServiceWorkbench\PdfPagination::split(["Title","a","b","c"],[0,1,1,1],[1,0],3);
pdfCheck($split===[["Title","a","b"],["c"]],"orphan heading with full-page paragraph");
$dir=$argv[1];
$manifest=json_decode(pdfRead('php tests/support/catalog_pdf_matrix.php',$dir),true,512,JSON_THROW_ON_ERROR);
pdfCheck(count($manifest)===117,'catalog coverage');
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
    pdfCheck(substr_count(pdfRead('pdfinfo -struct',$file),'H3')===86,"check headings $lang");
    pdfCheck(preg_match('/^Pages:\s+(\d+)/m',pdfRead('pdfinfo',$file),$match)&&$match[1]<=12,"compact SEO $lang");
}
echo "PASS nested labels, literal search terms, SEO page budget and 86 headings per language\n";
$rec=['service'=>'page_seo','data_source'=>'USER_SUPPLIED_HTML'];
foreach([0,99] as $amount){
    $cost=['status'=>'UNKNOWN_NOT_ZERO','currency'=>'EUR','amount'=>$amount,'source'=>'supplier'];
    $actual=\AIVisiory\ServiceWorkbench\RecommendationValueText::value($rec,'cost',$cost,'ru',true);
    pdfCheck(str_contains($actual,"Сумма: $amount")&&str_contains($actual,"EUR")&&str_contains($actual,"supplier"),'preserve supplied costs and source');
}
