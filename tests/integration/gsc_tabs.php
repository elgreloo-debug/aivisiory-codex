<?php
declare(strict_types=1);
use AIVisiory\Google\GscTable;
use AIVisiory\ServiceWorkbench\{Store,ReportDetailGrid,CompactServiceResponse,View};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Google/GscTable.php';
require_once __DIR__.'/../../src/Google/ExportReport.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
$verify=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$show=static fn($id,$query,$lang='ru')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$query);
$load=static fn($id)=>Store::get($db,$f->tenant,$f->user,$project,$id);
$ids=static function($html){
    preg_match_all('/data-row-id="(\d+)"/',$html,$m);
    return array_map('intval',$m[1]);
};
$file=tempnam(sys_get_temp_dir(),'search-tabs-');
$write=static function(array $tabs)use($file){
    $zip=new ZipArchive();
    if($zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('zip');
    foreach($tabs as $n=>$body)$zip->addFromString($n.'.csv',$body);
    $zip->close();
};
$read=static fn()=>GscTable::parse($file,'large.example');
$key=bin2hex(random_bytes(16));
$save=static fn($nonce)=>$read()->save($db,$f->tenant,$f->user,$project,'ru',$nonce);
$names=['pages'=>'Top pages','queries'=>'Top queries','days'=>'Date','countries'=>'Country','devices'=>'Device','appearance'=>'Search appearance'];
$tabs=['Filters'=>"Filter,Value\nSearch type,Web\n"];
$expect=[];
try{
    foreach($names as $name=>$title){
        $tabs[$name]="$title,Clicks,Impressions,CTR,Position\n";
        for($i=0;$i<43;$i++){
            $label=match($name){
                'days'=>gmdate('Y-m-d',strtotime('2026-09-01 UTC')+86400*$i),
                'pages'=>sprintf('https://large.example/a-%02d',$i),
                default=>sprintf('%s-%02d',$name,$i)
            };
            $zero=$name==='days'&&!$i;
            $c=$i%9;
            $n=$zero?0:100+($i%11);
            $ratio=$zero?null:100*$c/$n;
            $pos=$zero?null:2.01+($i%7);
            $tabs[$name].="$label,$c,$n,".($zero?'':number_format($ratio,2,'.','').'%').",$pos\n";
            $expect[$name][]=[$label,$c,$n,$ratio,$pos];
        }
    }
    $write($tabs);
    $id=$save($key)['report_id'];
    $verify($save($key)['replayed'],'duplicate');
    $verify($save(bin2hex(random_bytes(16)))['report_id']!==$id,'new check');
    $saved=$load($id);
    $verify(ReportDetailGrid::eligible($saved),'eligible');
    $ui=CompactServiceResponse::prepare($saved,'compact');
    $summary=Store::get($db,$f->tenant,$f->user,$project,$id,gridSummary:true);
    $verify($summary===$ui&&ReportDetailGrid::eligible($summary)&&$summary['detail_grid']['count']===43,'projected');
    $verify(!isset($ui['result']['detail']['rows'])&&!str_contains(json_encode($ui),'queries-00'),'no rows');
    foreach($expect as $name=>$items){
        foreach(['label','clicks','impressions','ctr','position'] as $field=>$sort)foreach(['asc','desc'] as $dir){
            $order=range(1,43);
            usort($order,static function($a,$b)use($items,$field,$dir){
                $x=$items[$a-1][$field];
                $y=$items[$b-1][$field];
                if($x===null||$y===null)return ($x===null)<=>($y===null);
                $cmp=$x<=>$y;
                return $cmp?($dir==='asc'?$cmp:-$cmp):$a<=>$b;
            });
            $got=[];
            for($page=1;$page<=3;$page++){
                $part=$ids($show($id,['detail_fragment'=>'1','detail_set'=>$name,'detail_sort'=>$sort,
                    'detail_dir'=>$dir,'detail_page'=>$page]));
                $verify(count($part)<=20,'page cap');
                array_push($got,...$part);
            }
            $verify($order===$got,"order $name $sort $dir");
        }
        foreach(['ru','uk','en'] as $lang){
            $find=static fn($q)=>$show($id,['detail_set'=>$name,'detail_fragment'=>'1','detail_q'=>$q],$lang);
            $zero=['detail_set'=>$name,'detail_fragment'=>'1','detail_mode'=>'zero'];
            $verify(count($ids($show($id,$zero,$lang)))===5,'without clicks');
            $verify($ids($show($id,$zero+['detail_q'=>$items[0][0]],$lang))===[1],'search in mode');
            if($name==='queries'){
                foreach(['ctr','ranking'] as $mode){
                    $matches=array_filter($items,fn($r)=>$mode==='ctr'?$r[3]<3:$r[4]>=4);
                    $out=$show($id,['detail_set'=>$name,'detail_fragment'=>'1','detail_mode'=>$mode],$lang);
                    $verify(str_contains($out,'data-total="'.count($matches).'"'),'query preset '.$mode);
                }
            }
            $verify($ids($find($items[42][0]))===[43],'complete search '.$lang);
            $verify(count($ids($find('2,01')))>0,'fractional position');
            $verify($ids($find('no_match%_'))===[],'absent');
        }
    }
    $verify(str_contains($show($id,['detail_set'=>'days','detail_q'=>'2026-09-01']),'—'),'unknown day without impressions');
    $verify(!str_contains(View::render($saved,'en',$show($id,[],'en')),'queries-10'),'bounded HTML');
    $changed=$tabs;
    $changed['pages']=str_replace('a-01','b-01',$changed['pages']);
    $write($changed);
    $verify($save($key)['report_id']!==$id,'label update');
    foreach([['detail_mode'=>[]],['detail_mode'=>'ranking'],['detail_set'=>'day'],['detail_set'=>[]],['detail_set'=>'pages[*]'],['detail_sort'=>'url'],['detail_sort'=>'position desc']] as $invalid){
        try{$show($id,$invalid);throw new LogicException('invalid request');}catch(InvalidArgumentException $e){}
    }
    foreach([[$f->other,$project],[$f->user,$other]] as [$u,$p]){
        try{ReportDetailGrid::render($db,$f->tenant,$u,$p,$id,'ru',['detail_set'=>'days']);throw new LogicException('access');}
        catch(RuntimeException $e){$verify($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
    }
    foreach(["Filter,Value\nSearch type,Image\n","Filter,Value\nSearch type,Web\nCountry,Ukraine\n",null] as $filters){
        $bad=$tabs;
        if($filters===null)unset($bad['Filters']);else $bad['Filters']=$filters;
        $write($bad);
        try{$read();throw new LogicException('invalid filter');}catch(InvalidArgumentException $e){}
    }
    $bad=$tabs;
    $bad['pages']=str_replace('https://large.example','https://other.example',$bad['pages']);
    $write($bad);
    try{$read();throw new LogicException('wrong domain');}catch(InvalidArgumentException $e){}
    $edge=array_intersect_key($tabs,array_flip(['Filters','days','pages','queries']));
    $edge['pages'].="\"https://large.example/bad\npath\",1,2,50%,1\n";
    $edge['queries'].="<b>_100%</b>,1,5,20%,3\n";
    $write($edge);
    $small=$save($key)['report_id'];
    $badUrl=$show($small,['detail_q'=>'↵','detail_fragment'=>'1']);
    $verify(count($ids($badUrl))===1&&str_contains($badUrl,'Проверьте URL')&&!str_contains($badUrl,'href="https://large.example/bad'),'invalid navigation');
    $verify(!str_contains($badUrl,'data-grid-set="countries"'),'optional tabs');
    $verify(str_contains($show($small,['detail_set'=>'queries','detail_q'=>'_100%']),'&lt;b&gt;_100%&lt;/b&gt;'),'escaped label');
    try{$show($small,['detail_set'=>'devices']);throw new LogicException('missing tab');}catch(InvalidArgumentException $e){}
    $long=str_repeat('z',1100);
    $big=$edge;
    $big['pages']="Top pages,Clicks,Impressions,CTR,Position\n";
    for($i=1;$i<=1000;$i++)$big['pages'].=sprintf("https://large.example/%s-%04d,1,20,5%%,20.1\n",$long,$i);
    $write($big);
    $source=\AIVisiory\Google\StandardExport::search($file,'large.example');
    foreach(['ru','uk','en'] as $lang)foreach([[false,false],[true,false],[false,true]] as [$offline,$full]){
        ob_start();
        \AIVisiory\Google\ExportReport::render(['gsc'=>$source],'large.example',$lang,$offline,$project,fullSearch:$full);
        $preview=ob_get_clean();
        $limited=!$offline&&!$full;
        $verify(str_contains($preview,'data-gsc-preview-limit="20"')===$limited,'preview note');
        $verify(substr_count($preview,$long)===($limited?20:1000),'preview size');
        $verify(str_contains($preview,'1000</summary>'),'all pages counted');
    }
    $max=$save($key)['report_id'];
    $verify($ids($show($max,['detail_fragment'=>'1','detail_q'=>'-1000']))===[1000],'last label');
    $verify($ids($show($max,['detail_fragment'=>'1','detail_sort'=>'label','detail_dir'=>'desc','detail_page'=>50]))===range(20,1),'tail');
    $verify($load($id)===$saved,'immutable');
    echo 'PASS GSC tabs 6 dimensions, 60 orders, three languages, opt-in, 1000 pages, full ',strlen(json_encode($load($max))),
        ' compact ',strlen(json_encode(Store::get($db,$f->tenant,$f->user,$project,$max,true))),PHP_EOL;
}finally{
    unlink($file);
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
