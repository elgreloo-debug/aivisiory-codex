<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{LargeDataset as D,PilotLimits};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!PilotLimits::enabled()) exit(77);
function expectLimit(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$args=[$db,$f->tenant,$f->user,$f->projects[0]];
try {
    foreach (['gsc','ga4'] as $service) {
        $ga=$service==='ga4';
        $meta=['start'=>'2026-10-01','end'=>'2026-10-31']+($ga?['currency'=>'JPY']:[]);
        $rows=[];
        for ($i=0;$i<PilotLimits::MAX_ROWS;$i++) {
            $rows[]=['date'=>'2026-10-20','url'=>"https://large.example/p$i"]+($ga?
                ['channel'=>'Organic Search','sessions'=>4,'conversions'=>1.125,'converted_sessions'=>1,
                 'revenue_cents'=>$i%2?100:-10]:
                ['query'=>'query '.($i%32),'device'=>$i%2?'mobile':'desktop','country'=>'ukr',
                 'clicks'=>$i%2?2:1,'impressions'=>$i%2?30:10,'position'=>$i%2?6:2]);
        }
        $hash=hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
        $key=bin2hex(random_bytes(16));
        $create=[...$args,$service,$meta,$hash,$key];
        $id=D::create(...$create)['id'];
        $scope=[...$args,$id];
        $chunks=array_chunk($rows,500);
        foreach ($chunks as $i=>$chunk) {
            if ($i===10) {
                $resume=D::create(...$create);
                expectLimit($resume['id']===$id&&$resume['next_sequence']===10,'invalid continuation');
                expectLimit(D::append(...[...$scope,9,$chunks[9]])['replayed'],'last write not replayed');
            }
            D::append(...[...$scope,$i,$chunk]);
        }
        $finish=[...$scope,count($rows),count($chunks),$hash];
        $done=D::finish(...$finish);
        expectLimit($done['rows']===10000&&$done['billing_status']==='NOT_BILLABLE','pilot totals');
        $factors=D::factors(...[...$scope,true])['factors'];
        expectLimit(D::finish(...$finish)['replayed']&&D::factors(...[...$scope,true])['factors']===$factors,'repeat changed factors');
        $ids=[];
        foreach ($factors as $code=>$item) {
            expectLimit($item['evidence']['rows']===10000&&$item['certified']===false,'factor scope');
            $ids[]=$item['recommendation']['recommendation_id'];
        }
        expectLimit(count(array_unique($ids))===($ga?5:8),'duplicate advice');
        if ($ga) {
            expectLimit($factors['H25']['evidence']['session_conversion_rate']===0.25,'session rate');
            expectLimit($factors['H27']['evidence']['revenue_minor_units_per_session']===11.25,'revenue per session');
            foreach (['H31','O13'] as $code) expectLimit($factors[$code]['evidence']['revenue_cents']===450000,'refund');
            expectLimit($factors['O11']['status']==='NOT_MEASURED','unknown landing pages');
        } else {
            expectLimit($factors['K04']['evidence']['position']==5,'weighted position');
            $totals=['clicks'=>0,'impressions'=>0,'row_count'=>0];
            $cursor='';
            do {
                $page=D::groups(...[...$scope,'query',$cursor,13]);
                foreach ($page['items'] as $row) foreach ($totals as $metric=>$n) $totals[$metric]+=(int)$row[$metric];
                $cursor=$page['next_cursor'];
            } while ($page['has_more']);
            expectLimit(array_values($totals)===[15000,200000,10000],'paged totals');
        }
        echo "PASS $service at 10000 rows, resumed chunk, factors, unique recommendations, no billing\n";
    }
} finally { $f->cleanup(); }
