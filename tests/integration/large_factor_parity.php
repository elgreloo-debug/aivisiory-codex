<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\LargeDataset as D;
use AIVisiory\Seo\DatasetFactorEvidence as Small;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Seo/DatasetFactorEvidence.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);

$checks=0;
function parity(bool $value,string $message):void {
    global $checks;
    if (!$value) throw new RuntimeException($message);
    $checks++;
}
function compareMetric(mixed $x,mixed $y,string $field):void {
    parity($x===$y||(is_numeric($x)&&is_numeric($y)&&abs($x-$y)<1e-10),$field);
}
function refuseRead(callable $run,string $reason):void {
    try { $run(); throw new LogicException('unexpected read'); }
    catch (RuntimeException $e) { parity($e->getMessage()===$reason,$e->getMessage()); }
}
foreach (['gsc','ga4'] as $service) {
    $f=new LargeDatasetFixture();
    $db=$f->db;
    $project=$f->projects[0];
    $args=[$db,$f->tenant,$f->user,$project];
    $ga=$service==='ga4';
    $meta=['start'=>'2026-10-01','end'=>'2026-10-31']+($ga?['currency'=>'KWD']:[]);
    $rows=[];
    for ($i=0;$i<751;$i++) {
        $rows[]=['date'=>'2026-10-20','url'=>"https://large.example/p$i"]+($ga?
            ['channel'=>'Organic Search','sessions'=>10,'conversions'=>1.25,'converted_sessions'=>2,'revenue_cents'=>$i%2?1532:-400]:
            ['query'=>'term '.($i%31),'device'=>$i%2?'mobile':'desktop','country'=>$i%3?'ukr':'fra',
                'clicks'=>$i%5,'impressions'=>10+$i%9,'position'=>1.5+$i%7]);
    }
    try {
        foreach ([500,173] as $run=>$size) {
            if ($run) {
                if ($ga) unset($rows[750]['converted_sessions']);
                else $rows[750]['country']='all';
            }
            $small=Small::build($service,$meta+['rows'=>$rows])['factors'];
            $hash=hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
            $key=bin2hex(random_bytes(16));
            $start=D::create(...[...$args,$service,$meta,$hash,$key]);
            $id=$start['id'];
            $scope=[...$args,$id];
            $chunks=array_chunk($rows,$size);
            foreach ($chunks as $i=>$chunk) {
                $state=D::append(...[...$scope,$i,$chunk]);
                if(!$ga&&$i===0){
                    foreach([['country'=>'all'],['device'=>'all'],['device'=>'all','country'=>'all']] as $dims){
                        try{
                            D::append(...[...$scope,1,[array_replace($chunk[0],$dims)]]);
                            throw new LogicException('Overlapping subtotal in a later chunk accepted');
                        }catch(InvalidArgumentException $e){
                            parity($e->getMessage()==='OVERLAPPING_GSC_ROWS','cross-chunk subtotal');
                        }
                    }
                    $dup=array_replace($chunk[0],['device'=>strtoupper($chunk[0]['device']),'country'=>strtoupper($chunk[0]['country'])]);
                    try{
                        D::append(...[...$scope,1,[$dup]]);
                        throw new LogicException('Duplicate in a later chunk accepted');
                    }catch(DomainException $e){
                        parity($e->getMessage()==='DUPLICATE_LARGE_ROW','cross-chunk dimension identity');
                    }
                }
                $retry=D::append(...[...$scope,$i,$chunk]);
                parity($retry['replayed']&&$retry['rows']===$state['rows'],'duplicate chunk');
            }
            $finish=[...$scope,count($rows),count($chunks),$hash];
            D::finish(...$finish);
            $retry=D::finish(...$finish);
            parity($retry['replayed']&&$retry['billing_status']==='NOT_BILLABLE','billing');
            $legacy=D::factors(...$scope);
            $full=D::factors(...[...$scope,true]);
            parity(count($legacy['factors'])===4&&count($full['factors'])===($ga?5:8),'report scope');
            parity($full===D::factors(...[...$scope,true]),'unstable recommendations');
            foreach ($full['factors'] as $code=>$factor) {
                $expected=$small[$code];
                parity($factor['status']===$expected['status']&&$factor['certified']===false,$code.' state');
                parity($factor['recommendation']['type']===$expected['recommendation']['type'],$code.' advice');
                $proof=$factor['evidence'];
                parity($proof['source_sha256']===$hash&&$proof['rows']===751,$code.' provenance');
                if ($code==='O11') {
                    parity($factor['status']==='NOT_MEASURED'&&$proof['reason']==='LANDING_PAGE_DIMENSION_REQUIRED','landing');
                    continue;
                }
                if (!isset($proof['dimension'])) {
                    foreach ($expected['evidence'] as $field=>$value) {
                        if ($field!=='period') compareMetric($proof[$field],$value,$code.'.'.$field);
                    }
                    continue;
                }
                if ($expected['status']==='NOT_MEASURED') {
                    parity(!$proof['dimension_complete']&&$proof['group_action']===null,'missing group');
                    continue;
                }
                $remaining=$expected['evidence']['groups'];
                $cursor='';
                do {
                    $page=D::groups(...[...$scope,$proof['dimension'],$cursor,50]);
                    foreach ($page['items'] as $group) {
                        $k=$group['group_key'];
                        parity(isset($remaining[$k]),$code.' duplicate or unknown group');
                        foreach ($remaining[$k] as $field=>$v) compareMetric($group[$field],$v,$code.'.'.$field);
                        unset($remaining[$k]);
                    }
                    $cursor=$page['next_cursor'];
                } while ($page['has_more']);
                parity(!$remaining,$code.' missing groups');
            }
            if (!$ga) {
                $db->prepare("UPDATE large_datasets SET aggregate_json=JSON_REMOVE(aggregate_json,'$.dimension_complete') WHERE id=?")->execute([$id]);
                parity($full===D::factors(...[...$scope,true]),'legacy aggregate mismatch');
            }
            refuseRead(fn()=>D::factors($db,$f->tenant,$f->other,$project,$id,true),'LARGE_DATASET_NOT_FOUND');
            $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$project]);
            refuseRead(fn()=>D::factors(...[...$scope,true]),'FORBIDDEN');
            refuseRead(fn()=>D::listing(...$args),'FORBIDDEN');
            $db->prepare('UPDATE projects SET archived_at=NULL WHERE id=?')->execute([$project]);
            parity(D::factors(...[...$scope,true])===$full,'restore changed dataset');
            D::erase(...$scope);
        }
    } finally { $f->cleanup(); }
}
echo "PASS $checks comparisons, 751 rows, two chunk sizes, complete and partial GSC and GA4, replay, legacy, isolation, archive and restoration\n";
