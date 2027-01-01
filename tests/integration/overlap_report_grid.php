<?php
declare(strict_types=1);

use AIVisiory\ServiceWorkbench\Analyses;
use AIVisiory\ServiceWorkbench\ReportDetailGrid;
use AIVisiory\ServiceWorkbench\ServiceJourney;
use AIVisiory\ServiceWorkbench\Store;

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ReportDetailGrid.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Analyses.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';

$check=static function(bool $ok,string $message):void{
    if(!$ok)throw new RuntimeException($message);
};
$analyze=static fn(array $rows)=>Analyses::run('cannibalization',[
    'start'=>'2026-03-01','end'=>'2026-03-31','rows'=>$rows]);
$row=static function(string $query,string $path,int $day,string $device,string $country,
    int $impressions,int $clicks,float $position):array{
    return ['date'=>sprintf('2026-03-%02d',$day),'url'=>'https://large.example/'.$path]
        +compact('query','device','country','impressions','clicks','position');
};
$special='Atlas Київ_%<b>';
$path='a?sku=_%25&lang=uk';
$contexts=[
    $row($special,$path,1,'MOBILE','UA',150,2,4),
    $row($special,'b',1,'mobile','ua',200,10,6.75),
    $row($special,$path,2,'mobile','ua',50,4,5),
    $row($special,'c',2,'mobile','ua',100,0,2),
    $row($special,'d',1,'mobile','de',115,7,10),
    $row($special,'e',1,'mobile','de',85,8,1.5),
    $row($special,'f',1,'desktop','ua',105,3,8),
    $row($special,'g',1,'desktop','ua',95,1,11)
];
// The last three URLs differ from the first by date, country or device.
// They contribute to one query summary, but never to a common context.
$split=[
    $row('Split','left',15,'mobile','ua',1,0,4),
    $row('Split','right',16,'mobile','ua',10,2,7),
    $row('Split','pl',15,'mobile','pl',50,4,9),
    $row('Split','desk',15,'desktop','ua',12,2,3)
];
$catalog=[];
for($i=1;$i<=35;$i++)$catalog[]=$row('Catalog',sprintf('index/%03d',$i),3,'desktop','fr',300+$i,$i,20+$i);
$detail=$analyze([...$contexts,...$split,...$catalog]);
$check($detail['metrics']===['overlap_contexts'=>5,'queries_with_multiple_pages'=>3,
    'queries_with_same_context_overlap'=>2],'independent overlap contexts');
$columns=[
    'detail'=>['query','url','impressions','clicks','weighted_average_position','observed_days',
        'impression_share_percent','same_context_overlap'],
    'overlap'=>['query','date','device','country','url','impressions','clicks','position']
];
// Flatten the real processor output independently of MySQL. The original ordinals
// break ties, including when the same URL appears on two different days.
$flat=[];
foreach(['detail'=>'query_page_summaries','overlap'=>'overlaps'] as $prefix=>$key){
    foreach($detail[$key] as $group=>$record){
        foreach($record['pages'] as $item=>$page){
            $flat[$prefix][]=['id'=>($group+1).'-'.($item+1),'ordinal'=>count($flat[$prefix]??[])]
                +$page+array_intersect_key($record,array_flip($columns[$prefix]));
        }
    }
}
$check(count($flat['detail'])===46&&count($flat['overlap'])===43,'flattened page totals');
$expected=static function(string $prefix,string $sort='impressions',string $dir='desc')use($flat):array{
    $rows=$flat[$prefix];
    usort($rows,static fn($a,$b)=>(($a[$sort]<=>$b[$sort])*($dir==='asc'?1:-1))?:($a['ordinal']<=>$b['ordinal']));
    return array_column($rows,'id');
};
$ids=static function(string $html):array{
    preg_match_all('/data-row-id="([0-9]+-[0-9]+)"/',$html,$match);
    return $match[1];
};

$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
try{
    $insert=$db->prepare("INSERT INTO service_runs(tenant_id,project_id,user_id,service_id,request_key,input_sha256,
        analyzer_version,source,state,issues,report_json) VALUES(?,?,?,'cannibalization',?,?,'fixture',?,'PARTIAL',0,?)");
    $store=static function(array $detail,string $source='USER_IMPORTED')use($db,$insert,$project,$f):array{
        $result=['service'=>'cannibalization','source'=>$source,'status'=>'PARTIAL','metrics'=>$detail['metrics'],'detail'=>$detail];
        $insert->execute([$f->tenant,$project,$f->user,bin2hex(random_bytes(16)),random_bytes(32),$source,
            json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        return ['id'=>(int)$db->lastInsertId(),'service_id'=>'cannibalization','state'=>'PARTIAL','result'=>$result];
    };
    $render=static fn(int $id,array $params=[],string $lang='en')=>ReportDetailGrid::render(
        $db,$f->tenant,$f->user,$project,$id,$lang,$params);
    $deny=static function(int $tenant,int $user,int $project,int $id,string $prefix)use($db,$check):void{
        try{
            ReportDetailGrid::render($db,$tenant,$user,$project,$id,'en',[$prefix.'_fragment'=>'1']);
            throw new LogicException('unexpected access to '.$prefix);
        }catch(RuntimeException $e){
            $check($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','unexpected denial '.$prefix.' '.$e->getMessage());
        }
    };
    $saved=$store($detail);
    $id=$saved['id'];
    $check(ReportDetailGrid::eligible($saved),'eligible mixed report');
    $fragment=static function(string $prefix,array $options=[],string $lang='en')use($render,$id,$check):string{
        $params=[$prefix.'_fragment'=>'1'];
        foreach($options as $name=>$value)$params[$prefix.'_'.$name]=$value;
        $html=$render($id,$params,$lang);
        $check(str_starts_with($html,'<div data-grid-result="'.$prefix.'_"')&&substr_count($html,'data-grid-result=')===1
            &&!str_contains($html,'data-report-detail='),'only one requested fragment '.$prefix);
        return $html;
    };
    foreach(['ru'=>['Страницы по запросам','Да','Нет','Телефон'],'uk'=>['Сторінки за запитами','Так','Ні','Телефон'],
        'en'=>['Pages by query','Yes','No','Phone']] as $lang=>[$title,$yes,$no,$phone]){
        $html=$render($id,[],$lang);
        $check(substr_count($html,'data-report-detail="'.$id.'"')===1&&str_contains($html,'<h4>'.$title.'</h4>')
            &&str_contains($html,'id="detail_rows"')&&str_contains($html,'id="overlap_rows"')
            &&substr_count($html,'data-sort="impressions" data-dir="desc"')===2
            &&$ids($html)===[...array_slice($expected('detail'),0,20),...array_slice($expected('overlap'),0,20)],
            'two independent default grids '.$lang);
        $aggregate=$fragment('detail',['q'=>'київ_%'],$lang);
        $matches=$fragment('overlap',['q'=>'київ_%'],$lang);
        $check(count($ids($aggregate))===7&&count($ids($matches))===8&&str_contains($aggregate,'&lt;b&gt;')
            &&!str_contains($matches,'<b>')&&str_contains($matches,'&lt;b&gt;')
            &&substr_count($aggregate,'href="https://large.example/a?sku=_%25&amp;lang=uk"')===1
            &&substr_count($matches,'href="https://large.example/a?sku=_%25&amp;lang=uk"')===2,
            'literal search and escaped page URLs '.$lang);
        $check(str_contains($aggregate,'<td>'.$yes.'</td>')&&count($ids($fragment('detail',['q'=>$no],$lang)))===4
            &&str_contains($fragment('detail',['q'=>'Split'],$lang),'<td>'.$no.'</td>')
            &&!$ids($fragment('overlap',['q'=>'Split'],$lang)),'split pages are not same-context overlaps '.$lang);
        $check(count($ids($fragment('overlap',['q'=>$phone],$lang)))===6,'localized device '.$lang);
        $position=$lang==='en'?'4.25':'4,25';
        $share=$lang==='en'?'22.22':'22,22';
        $check($ids($fragment('detail',['q'=>$position],$lang))===['2-1']
            &&$ids($fragment('detail',['q'=>$share],$lang))===['2-1','2-2'],'weighted position and share '.$lang);
    }
    foreach($columns as $prefix=>$keys){
        $order=$expected($prefix);
        foreach([1,2,3] as $number){
            $html=$fragment($prefix,['page'=>$number]);
            preg_match_all('/data-grid-sort="([^"]+)"/',explode('</thead>',$html)[0],$head);
            $check($head[1]===$keys&&str_contains($html,'data-total="'.count($order).'"')
                &&str_contains($html,'data-grid-more')===($number<3)
                &&$ids($html)===array_slice($order,($number-1)*20,20),'page '.$number.' of '.$prefix);
        }
        foreach($keys as $column)foreach(['asc','desc'] as $direction){
            $got=$ids($fragment($prefix,['sort'=>$column,'dir'=>$direction]));
            $check($got===array_slice($expected($prefix,$column,$direction),0,20),'sort '.$prefix.' '.$column.' '.$direction);
        }
        foreach([[$f->tenant,$f->other,$project],[$f->tenant,$f->user,$other],[$f->tenant+1,$f->user,$project]] as [$t,$u,$p])
            $deny($t,$u,$p,$id,$prefix);
        try{
            $fragment($prefix,['sort'=>$prefix==='detail'?'country':'observed_days']);
            throw new LogicException('accepted unrelated column');
        }catch(InvalidArgumentException $e){
            $check($e->getMessage()==='INVALID_SORT','sort allowlist '.$prefix);
        }
    }
    $check($ids($fragment('overlap',['q'=>'2026-03-02']))===['2-2','2-1']
        &&$ids($fragment('overlap',['q'=>'UA']))===['1-2','1-1','4-1','2-2','4-2','2-1']
        &&$ids($fragment('overlap',['q'=>'?sku=_%25&lang=uk']))===['1-1','2-1'],'distinct contexts and literal URL match');
    $mixed=$render($id,['detail_q'=>'Split','overlap_q'=>'2026-03-02']);
    $check(count($ids($mixed))===6&&str_contains($mixed,'data-total="4"')&&str_contains($mixed,'data-total="2"'),
        'independent filters on a normal page');

    $separate=$store($analyze($split),'USER_SUPPLIED_DATA');
    $html=$render($separate['id']);
    $check(ReportDetailGrid::eligible($separate)&&count($ids($html))===4&&!str_contains($html,'id="overlap_rows"'),
        'do not invent a matching context');
    $deny($f->tenant,$f->user,$project,$separate['id'],'overlap');
    foreach([[],[$split[0]]] as $rows){
        $empty=$store($analyze($rows));
        $check(!ReportDetailGrid::eligible($empty),'no multi-page observations');
        foreach(['detail','overlap'] as $prefix)$deny($f->tenant,$f->user,$project,$empty['id'],$prefix);
    }

    // Ties span 50 pages. The analyzer orders summary pages by URL, while the
    // original context keeps the descending input order. Check both end to end.
    $bulk=[];
    for($i=1000;$i>=1;$i--)$bulk[]=$row('Bulk',sprintf('bulk/%04d',$i),9,'desktop','ua',500,1,2);
    $large=$store($analyze($bulk),'USER_SUPPLIED_DATA');
    foreach(['detail','overlap'] as $prefix){
        for($page=1;$page<=50;$page++){
            $html=$render($large['id'],[$prefix.'_fragment'=>'1',$prefix.'_page'=>$page]);
            $start=($page-1)*20+1;
            $ordinals=range($start,$start+19);
            preg_match_all('~https://large\.example/bulk/([0-9]{4})</a>~',$html,$urls);
            $check($ids($html)===array_map(static fn($n)=>'1-'.$n,$ordinals)
                &&array_map('intval',$urls[1])===array_map(static fn($n)=>$prefix==='detail'?$n:1001-$n,$ordinals)
                &&str_contains($html,'data-total="1000"')&&str_contains($html,'data-grid-more')===($page<50)
                &&strlen($html)<50000,'1000 URLs '.$prefix.' page '.$page);
        }
    }
    // Exercise the actual project-level Google Reports envelope. Five dimensions and
    // two URLs per context generate 500 independent recommendations before compaction.
    unset($large,$bulk);
    $native=['provider'=>'google_gsc','period'=>['start'=>'2026-03-01','end'=>'2026-03-31'],
        'request_context'=>[
            'dimensions'=>['date','query','page','device','country'],'property'=>'sc-domain:large.example',
            'timezone'=>'America/Los_Angeles','filters'=>[['filters'=>[['dimension'=>'page',
                'operator'=>'includingRegex','expression'=>'^https://large\\.example/']]]],
            'search_type'=>'web','startRow'=>0,'rowLimit'=>1000,'complete'=>false],
        'response'=>['rows'=>[]]];
    for($i=1;$i<=500;$i++)foreach(['a','b'] as $suffix){
        $native['response']['rows'][]=['keys'=>['2026-03-09',sprintf('native-query-%03d',$i),
            sprintf('https://large.example/native-path/%03d/%s',$i,$suffix),'MOBILE','ukr'],
            'clicks'=>2,'impressions'=>100,'position'=>3.25];
    }
    $key=bin2hex(random_bytes(16));
    $submit=static fn(array $data)=>Store::save($db,$f->tenant,$f->user,$project,'cannibalization',$data,$key,'ru');
    $foreignHost=$native;
    $foreignHost['response']['rows'][999]['keys'][2]='https://sub.large.example/other';
    try{
        $submit($foreignHost);
        throw new LogicException('out-of-project page persisted under a parent domain property');
    }catch(InvalidArgumentException $e){
        $check($e->getMessage()==='INVALID_SOURCE_CONTEXT','wrong project rejected before saving');
    }
    unset($foreignHost);
    $created=$submit($native);
    $nativeId=$created['report_id'];
    $again=$submit($native);
    $check(!$created['replayed']&&$nativeId>0&&$again['replayed']&&$again['report_id']===$nativeId,
        'identical Google submission replays the original report');
    $changed=$native;
    $changed['response']['rows'][999]['clicks']++;
    try{
        $submit($changed);
        throw new LogicException('changed Google data reused a request key');
    }catch(DomainException $e){
        $check($e->getMessage()==='IDEMPOTENCY_CONFLICT','different Google data rejected for existing key');
    }
    $compact=ServiceJourney::read($db,$f->tenant,$f->user,$project,$nativeId,'ru','compact');
    $grid=$compact['detail_grid'];
    $wire=json_encode($compact,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $check($grid['key']==='query_page_summaries'&&$grid['count']===1000&&$grid['overlap_count']===1000
        &&$grid['recommendations_count']===500&&count($compact['result']['recommendations'])===1
        &&!isset($compact['result']['detail']['query_page_summaries'])&&!isset($compact['result']['detail']['overlaps'])
        &&strlen($wire)<131072&&!str_contains($wire,'native-path/')&&!str_contains($wire,'native-query-'),
        'compact native response contains only projected counts and grouped advice');
    // The regular GET must retain all observations, their source scope and individual advice.
    $full=Store::get($db,$f->tenant,$f->user,$project,$nativeId);
    $result=$full['result'];
    $context=$result['metric_provenance']['overlap_contexts']['sample_scope']['source_context'];
    $check($full['url_id']===null&&$result['scope']==='SUPPLIED_DATASET'&&$result['status']==='PARTIAL'
        &&$result['source']==='USER_IMPORTED'&&$result['billing_status']==='NOT_BILLABLE'
        &&$result['billing']['charged_cents']===0&&$context['provider']==='google_gsc'&&$context['complete']===false
        &&$context['property']==='sc-domain:large.example'&&$context['timezone']==='America/Los_Angeles'
        &&$context['search_type']==='web'&&$context['filters']==$native['request_context']['filters']
        &&$context['dimensions']===['country','date','device','page','query'],'native GSC project provenance');
    $check(!isset($full['detail_grid'])&&$compact['result']['metrics']===$result['metrics']
        &&$result['metrics']['overlap_contexts']===500&&$grid['checks_count']===count($result['checks'])
        &&count($result['recommendations'])===500&&count($result['detail']['query_page_summaries'])===500
        &&count($result['detail']['overlaps'])===500,'full native report survives compact projection');
    foreach($result['detail']['overlaps'] as $index=>$group){
        $summary=$result['detail']['query_page_summaries'][$index];
        $expectedRows=array_slice($native['response']['rows'],$index*2,2);
        $urls=array_map(static fn($item)=>$item['keys'][2],$expectedRows);
        $check($group['query']===$expectedRows[0]['keys'][1]&&$summary['query']===$group['query']
            &&$group['date']==='2026-03-09'&&$group['device']==='mobile'&&$group['country']==='ukr'
            &&array_column($group['pages'],'url')===$urls&&array_column($summary['pages'],'url')===$urls
            &&array_column($group['pages'],'clicks')===[2,2]&&$summary['total_page_impressions']===200,
            'full query and both source URLs '.$index);
    }
    unset($full,$result,$changed,$native);
    foreach(['detail','overlap'] as $prefix){
        $last=$render($nativeId,[$prefix.'_fragment'=>'1',$prefix.'_page'=>50]);
        $check(count($ids($last))===20&&str_contains($last,'data-total="1000"')
            &&str_contains($last,'native-path/500/b')&&!str_contains($last,'data-grid-more'),
            'last native report fragment '.$prefix);
        $deny($f->tenant,$f->other,$project,$nativeId,$prefix);
    }

    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE tenant_id=? AND id=?')->execute([$f->tenant,$project]);
    foreach(['detail','overlap'] as $prefix)$deny($f->tenant,$f->user,$project,$id,$prefix);
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
echo "PASS scoped cannibalization reports, 3 locales, 16 columns, separate contexts and 1000 tied pages in both grids, native GSC save, replay and compact/full reads\n";
