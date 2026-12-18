<?php
declare(strict_types=1);
// CLI regression test. Poppler is only needed on the test host.
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};

function extractPdf(string $command,string $file):string {
    exec($command.' '.escapeshellarg($file).' -',$lines,$status);
    if($status!==0)throw new RuntimeException($command);
    return implode("\n",$lines);
}
function inspectOrder(string $file,array $recommendations):int {
    $xml=new DOMDocument();
    if(!$xml->loadXML(extractPdf('pdftotext -bbox-layout -enc UTF-8',$file),LIBXML_NONET))throw new RuntimeException('bbox');
    $pages=$xml->getElementsByTagName('page');
    $visible='';
    foreach($pages as $index=>$page){
        $last=0; $body=[];
        foreach($page->getElementsByTagName('line') as $line){
            $top=(float)$line->getAttribute('yMin');
            $bottom=(float)$line->getAttribute('yMax');
            if($top<20||$bottom>826||$top<$last-0.1||(float)$line->getAttribute('xMin')<45||(float)$line->getAttribute('xMax')>550)
                throw new RuntimeException("$file page ".($index+1)." overlap or overflow ".$line->textContent);
            $last=$bottom;
            if($top>60 && $bottom<800){
                $visible.=$line->textContent;
                $body[]=preg_replace('/\s+/u','',$line->textContent);
            }
        }
        if(!$body)throw new RuntimeException('empty page');
        foreach(array_slice($body,-2) as $endLine){
            if(preg_match('/^\d+\.\d{4}-\d{2}-\d{2}→/u',$endLine))
                throw new RuntimeException("$file orphan observation $endLine");
        }
        if($last<800)throw new RuntimeException('missing footer');
    }
    exec('pdfinfo -struct-text '.escapeshellarg($file),$lines,$status);
    $tree=implode("\n",$lines);
    if($status!==0 || substr_count($tree,'H1 (block)')!==1)throw new RuntimeException('document title');
    preg_match_all('/^\s*"(.*)"$/mu',$tree,$parts);
    $normalize=static fn($s)=>preg_replace('/\s+/u','',$s);
    $tagged=$normalize(implode('',$parts[1]));
    if(!$tagged || $tagged!==$normalize($visible))throw new RuntimeException("$file reading order mismatch");
    if(preg_match("/SERVICE_OPPORTUNITY|ISSUE|changepercent:|previousdate:/",$tagged))throw new RuntimeException("$file technical label");
    $position=0;
    // The PDF groups advice chronologically, independently of dashboard priority.
    usort($recommendations,static fn($a,$b)=>strcmp($a["evidence"]["observations"]["date"],$b["evidence"]["observations"]["date"]));
    foreach($recommendations as $advice){
        $id=$advice['recommendation_id'];
        $date=$advice["evidence"]["observations"]["date"];
        $dateAt=strpos($tagged,$date,$position);
        $found=strpos($tagged,$id,$position);
        if($dateAt===false||$found===false||$dateAt>$found)throw new RuntimeException("$file missing or reordered $id");
        $position=$found+strlen($id);
    }
    return count($pages);
}
$out=$argv[1]??'';
if(PHP_SAPI!=='cli'||!is_dir($out))throw new RuntimeException('Pass an empty output directory');
$total=0;
foreach(['en','ru','ua'] as $lang)foreach(['general','daily'] as $mode)
foreach(['sampled'=>[100,50],'quiet'=>[100,81],'threshold'=>[100,80],'sequence'=>[100,50,25,12]] as $case=>$values){
    $data=[];
    foreach($values as $i=>$value)$data['history'][]=['date'=>'2026-01-0'.($i+1),'value'=>$value];
    if($mode==='daily')$data['content_context']=['page_url'=>'https://example.com/'.str_repeat('section-',18),'metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
    if($case==='sampled'){$data['_source_context']=['sampled'=>true];$data['_input_origin']='USER_IMPORTED';}
    $r=Executor::run('decline_detection',$data,7,$lang);
    $n=['sampled'=>1,'quiet'=>0,'threshold'=>1,'sequence'=>3][$case];
    if($r['metrics']['alerts']!==$n||count($r['recommendations'])!==($case==='sampled'?0:$n))throw new RuntimeException('unexpected signals');
    $pdf=Pdf::render(['id'=>7,'created_at'=>'2026-12-18 00:00:00','result'=>$r],$lang);
    $path="$out/$lang-$mode-$case.pdf";
    $handle=fopen($path,'xb');
    if(!$handle||fwrite($handle,$pdf)!==strlen($pdf))throw new RuntimeException('write failed');
    fclose($handle);
    $pages=inspectOrder($path,$r['recommendations']);
    $total+=$pages;
    echo basename($path)." $pages ".hash('sha256',$pdf)."\n";
}
// Exercise the maximum history and URL with the same structural checks.
$history=[];
$day=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));
$value=9007199254740991;
for($i=0;$i<365;$i++){
    $history[]=['date'=>$day->modify("+$i days")->format('Y-m-d'),'value'=>$value];
    $value=$value>0?floor($value/2):9007199254740991;
}
$prefix='https://example.com/';
$data=['history'=>$history,'content_context'=>['page_url'=>$prefix.str_repeat('a',2048-strlen($prefix)),
    'metric'=>'clicks','unit'=>'count','timezone'=>'Europe/Kyiv','period'=>'day',
    'complete'=>true,'source'=>'USER_DECLARED'],'_input_origin'=>'USER_IMPORTED'];
$r=Executor::run('decline_detection',$data,7,'ru');
if(count($r['recommendations'])!==358)throw new RuntimeException('maximum advice count');
$path="$out/maximum-ru.pdf";
$pdf=Pdf::render(['id'=>7,'created_at'=>'2026-12-18 00:00:00','result'=>$r],'ru');
$handle=fopen($path,'xb');
if(!$handle||fwrite($handle,$pdf)!==strlen($pdf))throw new RuntimeException('write failed');
fclose($handle);
$maximum=inspectOrder($path,$r['recommendations']);
echo "maximum-ru.pdf $maximum ".hash('sha256',$pdf)."\n";
echo "PASS 24 reports $total pages + 1 maximum report $maximum pages\n";
