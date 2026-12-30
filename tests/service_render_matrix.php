<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Catalog,Executor,View,Pdf};

$briefs=PHP_SAPI==='cli' && ($argv[1]??null)==='--brief-fixtures';
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
$inspect=PHP_SAPI==='cli' && ($argv[1]??null)==='--pdf-layout';
$count=0;$pages=0;
function inspectReport(string $pdf,string $case):int {
    $file=tmpfile();
    if(!$file||fwrite($file,$pdf)!==strlen($pdf))throw new RuntimeException('Temporary PDF');
    rewind($file);
    $proc=proc_open(['pdftotext','-bbox','-','-'],[0=>$file,1=>['pipe','w'],2=>STDERR],$pipes);
    if(!$proc)throw new RuntimeException('pdftotext required');
    $xml=stream_get_contents($pipes[1]);fclose($pipes[1]);fclose($file);
    if(proc_close($proc)!==0)throw new RuntimeException('PDF decoding '.$case);
    $doc=new DOMDocument();
    if(!$doc->loadXML($xml,LIBXML_NONET)||str_contains($doc->textContent,'�'))throw new RuntimeException('PDF encoding '.$case);
    $pages=$doc->getElementsByTagName('page');
    if(!$pages->length)throw new RuntimeException('Missing pages '.$case);
    foreach($pages as $i=>$page){
        $words=$page->getElementsByTagName('word');
        if($words->length<4||!str_contains($page->textContent,'AIVisiory.com'))throw new RuntimeException('Missing content '.$case);
        foreach($words as $word){
            foreach(['xMin'=>0,'yMin'=>0,'xMax'=>(float)$page->getAttribute('width'),'yMax'=>(float)$page->getAttribute('height')] as $key=>$limit){
                $v=$word->getAttribute($key);
                if(!is_numeric($v)||($limit?$v>$limit:$v<0))throw new RuntimeException("PDF overflow $case $i $key $v");
            }
        }
    }
    return $pages->length;
}
$export=PHP_SAPI==='cli' && ($argv[1]??null)==='--html-fixtures';
foreach(['ru','uk','en'] as $lang){
    $context=['url'=>$fixture['url']];
    $base=Executor::run('page_seo',$fixture['inputs']['page_seo'],7,$lang,$context);
    $context['report']=['id'=>1,'created_at'=>'2026-12-21 00:00:00','result'=>$base];
    $context['records']=[['id'=>1,'service_id'=>'page_seo']];
    foreach(Catalog::all() as $id=>$definition){
        $result=Executor::run($id,$fixture['inputs'][$id],7,$lang,$context);
        $saved=['id'=>7,'created_at'=>'2026-12-21 00:00:00','result'=>$result];
        $guide=AIVisiory\ServiceWorkbench\ServiceJourney::group($id)
            ? AIVisiory\ServiceWorkbench\ServiceJourney::guide($result,$lang) : null;
        if($guide)$saved['journey']=$guide;
        $html=View::render($saved,$lang);
        $pdf=Pdf::render($saved,$lang);
        if($result['service']!==$id||$result['billing_status']!=='NOT_BILLABLE'
            ||$result['status']!=='PARTIAL'||trim(strip_tags($html))===''
            ||!mb_check_encoding($html,'UTF-8')||!str_starts_with($pdf,'%PDF-')
            ||!str_ends_with(rtrim($pdf),'%%EOF'))throw new RuntimeException($lang.' '.$id);
        if($inspect)$pages+=inspectReport($pdf,$lang.' '.$id);
        if($briefs){
            echo json_encode([$lang,$id,$html,$guide],JSON_THROW_ON_ERROR)."\n";
        }
        if($export)echo json_encode([$lang,$id,$html],JSON_THROW_ON_ERROR)."\n";
        $count++;
    }
}
if($count!==117)throw new RuntimeException('Unexpected service count');
if($inspect)echo "PASS 117 PDFs, $pages pages decoded and checked for text outside page bounds\n";
elseif(!$briefs && !$export)echo "PASS 117 partial reports (35 services + 4 modes, RU/UK/EN), HTML and PDF structure only\n";
