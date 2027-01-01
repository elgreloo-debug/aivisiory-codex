<?php
declare(strict_types=1);
use AIVisiory\Google\{LinkingPages,LinkInventory,SearchExportHistory};
use AIVisiory\ServiceWorkbench\{Store,ReportDetailGrid,CompactServiceResponse,View};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Google/LinkingPages.php';
require_once __DIR__.'/../../src/Google/LinkInventory.php';
require_once __DIR__.'/../../src/Google/SearchExportHistory.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
$verify=static function(bool $pass,string $name):void{if(!$pass)throw new RuntimeException($name);};
$save=static fn($links,$nonce,$consent=true)=>SearchExportHistory::save($db,$f->tenant,$f->user,$project,
    'large.example','ru',null,$nonce,links:$links,saveLinkSources:$consent)[0];
$show=static fn($id,$query,$lang='ru')=>ReportDetailGrid::render($db,$f->tenant,$f->user,$project,$id,$lang,$query);
$load=static fn($id)=>Store::get($db,$f->tenant,$f->user,$project,$id);
$ids=static function($html){
    preg_match_all('/data-row-id="(\d+)"/',$html,$m);
    return array_map('intval',$m[1]);
};
$parse=static fn($latest,$sample)=>LinkingPages::parse([
    ['name'=>'large.example-Latest links-2026-12-31.csv','text'=>"Linking page,Last crawled\n".$latest],
    ['name'=>'large.example-More sample links-2026-12-31.csv','text'=>"Linking page\n".$sample],
],'large.example');
try{
    $latest=$sample='';
    for($i=0;$i<43;$i++){
        $url=sprintf('https://site-%02d.example/unique-%02d',$i,$i);
        if($i%3!==1)$latest.=$url.',2026-12-'.sprintf('%02d',$i%28+1)."\n";
        if($i%3!==2)$sample.=$url."\n";
    }
    $latest.="https://site-00.example/unique-00,2026-12-31\nhttps://site-00.example/second,2026-12-30\n";
    $sample.="https://other.site-00.example/path/site-00.example\nhttps://site-00.example:8443/z_%25?a=1&b=2\n";
    $links=$parse($latest,$sample);
    $nonce=bin2hex(random_bytes(16));
    $bad=$links;
    $bad['project_host']='other.example';
    try{$save($bad,$nonce);throw new LogicException('mismatched project');}
    catch(InvalidArgumentException $e){$verify($e->getMessage()==='INVALID_LINKING_PAGES','project host');}
    $old=$save($links,$nonce,false)['id'];
    $summary=$load($old);
    $verify(!ReportDetailGrid::eligible($summary)&&!str_contains(json_encode($summary),'unique-'),'summary privacy');
    $id=$save($links,$nonce)['id'];
    $saved=$load($id);
    $verify($id!==$old&&ReportDetailGrid::eligible($saved),'opt in');
    $verify($save($links,$nonce)['replayed']&&$save($links,bin2hex(random_bytes(16)))['id']!==$id,'retry or rerun');
    $changed=$parse(str_replace('unique-02','changed-02',$latest),$sample);
    $verify($save($changed,$nonce)['id']!==$id,'different URL with same summary');
    $compact=CompactServiceResponse::prepare($saved,'compact');
    $verify($compact['detail_grid']===['key'=>'source_inventory','count'=>46,'hosts_count'=>44]
        &&!str_contains(json_encode($compact),'unique-'),'compact projection');
    $lists=$saved['result']['detail']['source_inventory'];
    $verify($lists['hosts'][1]===['site-00.example',3,2,'2026-12-31'],'max crawl date and duplicate host');
    $verify(CompactServiceResponse::prepare($saved,null)===$saved,'full JSON');
    foreach(['hosts'=>['host','pages','dated','crawled'],'detail'=>['url','crawled','file']] as $prefix=>$fields){
        $list=$lists[$prefix==='hosts'?'hosts':'pages'];
        foreach($fields as $col=>$field)foreach(['asc','desc'] as $dir){
            $expected=range(1,count($list));
            usort($expected,static function($a,$b)use($list,$dir,$field,$col){
                $x=$list[$a-1][$col];$y=$list[$b-1][$col];
                if(($x===null)!==($y===null))return ($x===null)?1:-1;
                if($field==='file'){
                    $labels=[1=>'More samples',2=>'Latest',3=>'Both files'];
                    $x=$labels[$x];$y=$labels[$y];
                }
                return ($dir==='asc'?1:-1)*($x<=>$y)?:$a<=>$b;
            });
            $all=[];
            for($page=1;$page<=3;$page++){
                $chunk=$ids($show($id,[$prefix.'_fragment'=>'1',$prefix.'_sort'=>$field,
                    $prefix.'_dir'=>$dir,$prefix.'_page'=>$page],'en'));
                $verify(count($chunk)<=20,'bounded');
                array_push($all,...$chunk);
            }
            $verify($all===$expected,'sort '.$field.' '.$dir);
        }
    }
    foreach(['ru'=>['В обоих файлах','Нет даты'],'uk'=>['В обох файлах','Немає дати'],'en'=>['Both files','No date']] as $lang=>[$both,$none]){
        $find=static fn($q)=>$show($id,['detail_fragment'=>'1','detail_q'=>$q],$lang);
        $verify(count($ids($find($both)))===15&&count($ids($find($none)))===16,'localized search '.$lang);
        $verify(count($ids($find('@site-00.example')))===3&&!str_contains($find('@site-00.example'),'other.site-00'),'exact host');
        $verify(count($ids($find('_%25')))===1&&str_contains($find('_%25'),'a=1&amp;b=2'),'literal search');
        $verify(count($ids($find('2026-12-31')))===1,'latest only');
        $verify(count($ids($show($id,['hosts_fragment'=>'1','hosts_q'=>'site-42'],$lang)))===1,'host search');
        $view=View::render($saved,$lang,$show($id,[],$lang));
        $verify(str_contains($view,'data-full-report')&&!str_contains($view,'unique-40'),'bounded HTML');
    }
    foreach([[$f->other,$project,$id],[$f->user,$other,$id],[$f->user,$project,$old]] as [$u,$p,$rid]){
        try{ReportDetailGrid::render($db,$f->tenant,$u,$p,$rid,'ru',['hosts_fragment'=>'1']);throw new LogicException('foreign access');}
        catch(RuntimeException $e){$verify($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','isolation');}
    }
    $verify($load($id)===$saved,'immutable');
    $long=str_repeat('a',63).'.'.str_repeat('b',63).'.'.str_repeat('c',63).'.'.str_repeat('d',61);
    $single=$parse('https://'.$long."/a,2026-12-01\n",'https://'.$long."/a\n");
    $one=$save($single,bin2hex(random_bytes(16)))['id'];
    $verify($ids($show($one,['detail_fragment'=>'1','detail_q'=>'@'.$long]))===[1],'253 byte host');
    $verify($ids($show($one,['hosts_fragment'=>'1','hosts_q'=>$long]))===[1],'long host in list');
    $latest=$sample='';
    for($i=0;$i<10000;$i++){
        $latest.="https://z-$i.example/last-$i,2026-12-01\n";
        $sample.="https://a-$i.example/other-$i\n";
    }
    $big=$save($parse($latest,$sample),bin2hex(random_bytes(16)))['id'];
    $large=$load($big);
    $ui=CompactServiceResponse::prepare($large,'compact');
    $summary=Store::get($db,$f->tenant,$f->user,$project,$big,gridSummary:true);
    $verify($summary===$ui&&ReportDetailGrid::eligible($summary),'MySQL source projection');
    $verify($load($big)===$large,'full export after projection');
    $verify($ui['detail_grid']['count']===20000&&$ui['detail_grid']['hosts_count']===20000,'20000 unique');
    foreach(['hosts','detail'] as $prefix){
        $verify(count($ids($show($big,[$prefix.'_fragment'=>'1',$prefix.'_page'=>1000])))===20,'last window');
        $verify(count($ids($show($big,[$prefix.'_fragment'=>'1',$prefix.'_q'=>'z-9999.example'])))===1,'last search');
    }
    echo 'PASS GSC sources 14 orders, 3 locales, replay, summary privacy, 20000 hosts and pages, full ',
        strlen(json_encode($large)),' compact ',strlen(json_encode($ui)),PHP_EOL;
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
