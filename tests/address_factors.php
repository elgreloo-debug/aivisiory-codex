<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\{FactorEvidence,FactorPresentation};
function verifyAddress(bool $ok,string $case):void{
    if(!$ok)throw new RuntimeException($case);
}
function addressOracle(array $checks,?string $scheme,?string $path,?int $bytes,?int $query):void{
    foreach([
        'A10'=>['declared_url_scheme'=>$scheme],
        'A12'=>['url_path'=>$path,'path_length'=>$bytes],
        'A13'=>['has_query'=>$query===null?null:$query>0,'query_length'=>$query],
    ] as $id=>$expected){
        $status=$scheme===null?'NOT_MEASURED':($id==='A10'&&$scheme==='http'?'NEEDS_REVIEW':'OBSERVED');
        verifyAddress($checks[$id]['status']===$status&&$checks[$id]['source']==='HTML_ONLY'&&$checks[$id]['evidence']===$expected,"$id $scheme $path $query");
    }
}
$cases=[
 ['http://large.example/offer?tag=a&tag=b','http','/offer',6,11],
 ['https://large.example/new','https','/new',4,0],
 ['HTTPS://EXAMPLE.ORG:443','https','/',1,0],
 ['http://example.org:8080/a/../b/?#ignored','http','/b/',3,0],
 ['https://example.org/%D0%B0?a=%20#?x','https','/%D0%B0',7,5],
 ['https://example.org/?0','https','/',1,1],
 ['https://example.org/#?ignored','https','/',1,0],
 ['https://example.org/?a=&b=+','https','/',1,6],
 ['https://example.org/'.str_repeat('x',2028),'https','/'.str_repeat('x',2028),2029,0],
];
foreach($cases as [$url,$scheme,$path,$bytes,$query])
    addressOracle(FactorEvidence::fromSignals(['source'=>'HTML_ONLY','url'=>$url])['factors'],$scheme,$path,$bytes,$query);
foreach([null,[],false,'','/relative','ftp://example.org','https://user:pass@example.org','https://bad host/x','http://example.org:0','https://example.org/%xy','https://example.org/'.str_repeat('x',2029)] as $bad)
    addressOracle(FactorEvidence::fromSignals(['source'=>'HTML_ONLY','url'=>$bad])['factors'],null,null,null,null);
try{FactorEvidence::fromSignals(['source'=>'WRONG','url'=>$cases[0][0]]);throw new RuntimeException('Source accepted');}catch(InvalidArgumentException){}
$input=['html'=>'<html><head><title>Example</title><link rel="canonical" href="https://other.example/test"><link rel="preload" as="font" href="/a.woff2"></head><body><h1>Example</h1><nav><a href="/help">More</a></nav><cite>Guide</cite></body></html>'];
try{Executor::run('page_seo',$input+['url'=>$cases[1][0]],7,'en',['url'=>$cases[0][0]]);throw new RuntimeException('Source mismatch accepted');}catch(InvalidArgumentException){}
foreach(['en'=>['Address only','Path length in bytes','Query length in bytes'],'ru'=>['Проверен только адрес','Длина пути в байтах','Длина строки запроса в байтах'],'ua'=>['Перевірено лише адресу','Довжина шляху в байтах','Довжина рядка запиту в байтах']] as $lang=>$phrases){
    foreach([0,1] as $i){
        [$url,$scheme,$path,$bytes,$query]=$cases[$i];
        $r=Executor::run('page_seo',$input,7,$lang,['url'=>$url]);
        $checks=array_column($r['checks'],null,'code');
        addressOracle($checks,$scheme,$path,$bytes,$query);
        $saved=['id'=>20+$i,'created_at'=>'2026-12-18 00:00:00','result'=>$r];$copy=$saved;
        $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES,'UTF-8');
        $file=tempnam(sys_get_temp_dir(),'address');
        try{
            file_put_contents($file,Pdf::render($saved,$lang));
            $lines=[];exec('pdftotext -enc UTF-8 '.escapeshellarg($file).' -',$lines,$exit);
            verifyAddress($exit===0,"PDF $lang");$pdf=preg_replace('/\s+/u',' ',implode(' ',$lines));
        }finally{unlink($file);}
        foreach(['A10','A12','A13'] as $j=>$id){
            $shown=FactorPresentation::check($checks[$id],$lang);
            $advice[$i][$id]=$shown['recommendation'];
            foreach([$id,$phrases[$j],$shown['recommendation']] as $text)
                verifyAddress(str_contains($html,$text)&&str_contains($pdf,$text),"$lang $i $id $text");
        }
        foreach(['C15','D12','H11'] as $code){
            $shown=FactorPresentation::check($checks[$code],$lang);
            foreach([$html,$pdf] as $text)verifyAddress(str_contains($text,$code)
                &&str_contains($text,$shown['recommendation']),"Missing $code advice in $lang");
        }
        verifyAddress($saved===$copy,'render mutated the report');
    }
    foreach(['A10','A13'] as $id)verifyAddress($advice[0][$id]!==$advice[1][$id],"stale $id");
}
echo "PASS A10 A12 A13 C15 D12 H11, 9 addresses, 11 invalid inputs, wrong source, URL mismatch, six HTML and PDF reports EN RU UA\n";
