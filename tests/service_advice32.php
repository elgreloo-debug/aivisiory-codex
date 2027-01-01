<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,GrowthPresentation};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/ServiceCases32.php';
function advice32(bool $pass,string $where):void{if(!$pass)throw new RuntimeException($where);}
function plain32(string $s):string{return preg_replace('/[\s\p{Z}\x{ad}]+/u','',html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'));}
function deliver32(array $r,string $lang,string $name):void{
    $saved=['id'=>2,'created_at'=>'2026-10-26 10:00:00','result'=>$r];
    $html=plain32(strip_tags(View::render($saved,$lang)));
    $path=tempnam(sys_get_temp_dir(),'advice32');
    try{
        $bytes=Pdf::render($saved,$lang);
        advice32(file_put_contents($path,$bytes)===strlen($bytes),$name);
        $text=shell_exec('pdftotext -enc UTF-8 '.escapeshellarg($path).' -');
        advice32(is_string($text)&&trim($text)!=='',"$name PDF");
        $pdf=plain32($text);
    }finally{unlink($path);}
    $seen=[];
    foreach(GrowthPresentation::localize($r,$lang)['recommendations'] as $rec){
        $ev=$rec['evidence'];$matched=false;
        foreach($r['checks'] as $check){
            if($check['code']===$ev['rule']&&$check['evidence']===$ev['observations']
                &&$check['source']===$rec['data_source'])$matched=true;
        }
        $id=$rec['recommendation_id'];
        advice32($id!==''&&!isset($seen[$id])&&$matched&&$rec['project_id']===7&&in_array($rec['analysis_version'],[$r['version'],$r['detail']['diagnostics']['version']??''],true),"$name evidence ".$ev['rule']);
        $seen[$id]=true;
        // An aggregate alert has no page evidence. Only a scoped daily comparison can claim P05.
        $scoped=match($name){
            'decline_detection/base'=>$rec['factor']===[]&&!isset($ev['observations']['content_context'])&&$ev['rule']==='SERVICE_OPPORTUNITY',
            'decline_detection/content_daily'=>$rec['factor']===['P05']&&isset($ev['observations']['content_context'])&&$ev['rule']==='SERVICE_OPPORTUNITY',
            default=>$rec['factor']!==[],
        };
        advice32($scoped&&$rec['implementation_steps']!==[]&&$rec['expected_outcome']['measured_uplift']===null,"$name scope");
        foreach(['problem','recommended_fix','verification_method'] as $key){
            $token=plain32($rec[$key]);
            advice32($token!==''&&str_contains($html,$token),"$name $lang HTML $key");
            // Daily decline uses a separate structured PDF heading for the page and metric.
            if($name==='decline_detection/content_daily'&&$key==='problem')continue;
            advice32(str_contains($pdf,$token),"$name $lang PDF $key ".$ev['rule']);
        }
    }
}
$sources=['DATA'=>'USER_SUPPLIED_DATA','HTML'=>'USER_SUPPLIED_HTML','AI'=>'USER_IMPORTED_AI_OBSERVATIONS',
    'IMPORT'=>'USER_IMPORTED','STORED'=>'PROJECT_STORED_REPORTS'];
$spec=[];
foreach(file(__DIR__.'/../docs/SERVICE_RULES_RU.md') as $line){
    if(!preg_match('/^\| ([a-z0-9_]+) \| ([^|]+) \| (.+) \| (.+) \|$/u',trim($line),$m))continue;
    foreach(explode(' ',$m[2]) as $mode){
        [$branch,$source]=explode('=',$mode);
        $name=$m[1].'/'.$branch;
        advice32(!isset($spec[$name])&&isset($sources[$source]),$name);
        $spec[$name]=$sources[$source];
    }
}
$cases=cases32();
advice32(count($cases)===51&&!array_diff_key($spec,$cases)&&!array_diff_key($cases,$spec),'contract coverage');
$bad='<html><head><meta name="robots" content="noindex"><meta name="robots" content="index"><title>First</title><title>Second</title><meta name="description" content="Test"><link rel="canonical" href="https://example.org/1"><link rel="canonical" href="https://example.org/2"><script type="application/ld+json">{bad}</script></head><body><a target="_blank" href="/missing"></a><img src="http://example.org/x.png"><h2>Skip</h2><h4>Step</h4><input type="text"></body></html>';
$good='<html lang="en"><head><title>Page title</title><meta name="description" content="Example"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><h1>Page title</h1><a href="/missing">Details</a></body></html>';
$expected=[
 'page_seo'=>'NOINDEX_META FORM_LABELS H1_COUNT MISSING_VIEWPORT','technical_seo'=>'CANONICAL_CONFLICT MIXED_CONTENT',
 'metadata'=>'DUPLICATE_TITLE CANONICAL_CONFLICT','content'=>'HEADING_STRUCTURE H1_COUNT','geo_readiness'=>'NOINDEX_META H1_COUNT',
 'schema'=>'SCHEMA_SYNTAX','images'=>'MISSING_ALT_ATTRIBUTE IMAGE_DIMENSIONS','internal_links'=>'LINK_TARGET_REL',
 'indexability'=>'NOINDEX_META ROBOTS_CONFLICT','robots_sitemap'=>'NOINDEX_META','fix_verification'=>'NOINDEX_META',
 'broken_links'=>'BROKEN_LINK_TARGET','mobile'=>'MISSING_VIEWPORT FORM_LABELS','search_intent'=>'CONTENT_GAP'
];
$rules=fn($r)=>array_column(array_column($r['recommendations'],'evidence'),'rule');
$counts=[
    'page_seo/base'=>3,'metadata/base'=>1,'content/base'=>1,'competitor_analysis/base'=>1,'content_gaps/base'=>1,
    'search_intent/base'=>1,'ai_page_analysis/base'=>1,'pagespeed/base'=>1,'mobile/base'=>1,'images/base'=>2,
    'cannibalization/base'=>1,'broken_links/base'=>1,'ctr_opportunities/base'=>1,'ranking_opportunities/base'=>1,
    'conversion_opportunities/base'=>1,'decline_detection/base'=>1,'action_plan/base'=>1,'fix_verification/base'=>3,
    'monitoring/base'=>1,'search_intent/html'=>1,'pagespeed/lab'=>1,'decline_detection/content_daily'=>1,
    'competitor_analysis/numeric'=>1,'content_gaps/numeric'=>1
];
// Timestamps and IDs can change after reanalysis. Compare evidence by value, independently of presentation order.
$signature=static function(array $result):array{
    $out=[];
    foreach($result['recommendations'] as $rec){
        $out[]=serialize([$rec['factor'],$rec['evidence']['rule'],$rec['evidence']['observations'],$rec['data_source'],
            $rec['priority'],$rec['expected_outcome'],$rec['verification_method']]);
    }
    sort($out);
    return $out;
};
foreach(['en','ru','ua'] as $lang){
    $ctx=['url'=>'https://example.org/page','records'=>[]];
    $ctx['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,$lang,$ctx)];
    foreach($cases as $name=>$data){
        $id=explode('/',$name)[0];
        $run=fn($input)=>Executor::run($id,$input,7,$lang,$ctx);
        $r=$run($data);
        advice32($r['source']===$spec[$name]&&$r['status']==='PARTIAL'&&$r['limits']!==[],"$name contract");
        $again=$run($data);
        advice32(count($r['recommendations'])===($counts[$name]??0),"$name unexpected recommendation count");
        advice32($signature($r)===$signature($again),"$name evidence drift");
        advice32($r['metrics']===$again['metrics']&&$r['limits']===$again['limits']&&$rules($r)===$rules($again),"$name replay");
        deliver32($r,$lang,$name);
        if(isset($data['html'])){
            $data['html']=$bad;
            $broken=$run($data);
            deliver32($broken,$lang,"$name/adverse");
            $data['html']=$good;
            if($id==='broken_links')$data['link_responses'][0]['status']=200;
            $fixed=$run($data);
            foreach(explode(' ',$expected[$id]) as $code)
                advice32(in_array($code,$rules($broken),true)&&!in_array($code,$rules($fixed),true),"$name repair $code");
            foreach([$r,$broken,$fixed] as $report)
                advice32($report['metrics']['issues']===count($report['recommendations'])&&$report['metrics']['checks']===count($report['checks']),"$name totals");
        }
        echo "PASS contract and advice $lang $name\n";
    }
}
