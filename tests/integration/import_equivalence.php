<?php
declare(strict_types=1);
// Run only in the disposable_pitr test instance with private temporary storage.
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/RawSourceImport.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/Seo/DatasetFactorEvidence.php';
use AIVisiory\ServiceWorkbench\{Store,LargeDataset,RawSourceImport};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||!getenv('AIVISIORY_RAW_SOURCE_DIR'))exit(77);
$checks=0;
function checkResult(bool $condition,string $label):void {
    global $checks;
    if(!$condition)throw new RuntimeException($label);
    ++$checks;
}
function importDocument(array $args,string $kind,array $header,string $bytes):array {
    $fp=fopen('php://temp','w+');
    try{
        fwrite($fp,json_encode($header,JSON_THROW_ON_ERROR)."\n".$bytes);
        rewind($fp);
        $h=RawSourceImport::header($fp);
        return RawSourceImport::run(...[...$args,$kind,$h,$fp]);
    }finally{fclose($fp);}
}
$files=0;
foreach(['ga4','gsc'] as $service){
    $ga=$service==='ga4';
    $period=['start'=>'2026-10-01','end'=>'2026-10-31'];
    $metadata=$period+($ga?['currency'=>'KWD']:[]);
    $expected=$ga?['sessions'=>15,'converted_sessions'=>3,'revenue_cents'=>1100,'conversion_rate'=>0.2]
                 :['clicks'=>4,'impressions'=>40,'position'=>5,'ctr'=>0.1];
    $rows=[];
    foreach(['a','b'] as $i=>$slug){
        $rows[]=['date'=>'2026-10-20','url'=>'https://large.example/'.$slug]+($ga?
            ['channel'=>'Organic Search','sessions'=>$i?5:10,'conversions'=>$i?1:2,'converted_sessions'=>$i?1:2,
             'revenue_cents'=>$i?-134:1234]:
            ['query'=>$i?'Київ':'item, "variant"','device'=>'mobile','country'=>'ukr','clicks'=>$i?3:1,
             'impressions'=>$i?30:10,'position'=>$i?6:2]);
    }
    $lines=implode("\n",array_map('json_encode',$rows))."\n";
    $formats=['json'=>json_encode($rows),'jsonl'=>$lines,'ndjson'=>$lines];
    foreach([',',';', "\t"] as $sep){
        $csv=fopen('php://temp','w+');
        $table=$rows;
        if($ga)foreach($table as $i=>$row)$table[$i]=$row+['currency'=>'KWD'];
        fputcsv($csv,array_keys($table[0]),$sep,'"','',"\r\n");
        foreach($table as $row)fputcsv($csv,$row,$sep,'"','',"\r\n");
        rewind($csv);
        $formats['csv'.$sep]="\xEF\xBB\xBF".stream_get_contents($csv);
        fclose($csv);
    }
    $oracle=\AIVisiory\Seo\DatasetFactorEvidence::build($service,$metadata+['rows'=>$rows])['factors'];
    foreach(['large','batch'] as $kind){
        $f=new LargeDatasetFixture();
        $db=$f->db;
        $args=[$db,$f->tenant,$f->user];
        $scope=[...$args,$f->projects[0]];
        try{
            if(!$ga){
                $sample=[$rows[0]];
                for($i=1;$i<501;$i++)$sample[]=array_replace($rows[0],['query'=>'term '.$i]);
                $sample[]=array_replace($rows[0],['country'=>'all']);
                $bad=json_encode($sample,JSON_THROW_ON_ERROR);
                $key=bin2hex(random_bytes(16));
                $header=['service'=>'gsc','project_id'=>$f->projects[0],'request_key'=>$key,
                    'format'=>'json','metadata'=>$metadata,'sha256'=>hash('sha256',$bad)];
                try{
                    importDocument($args,$kind,$header,$bad);
                    throw new LogicException('Overlapping GSC file accepted');
                }catch(InvalidArgumentException $e){
                    checkResult($e->getMessage()==='OVERLAPPING_GSC_ROWS','expected subtotal conflict, got '.$e->getMessage());
                }
                $table=$kind==='batch'?'service_import_sessions':'large_datasets';
                $q=$db->prepare("SELECT COUNT(*) FROM $table WHERE project_id=? AND request_key=?");
                $q->execute([$f->projects[0],$key]);
                checkResult((int)$q->fetchColumn()===0,'no state after a rejected file');
            }
            foreach($formats as $name=>$bytes){
                if($kind==='batch'&&in_array($name,['ndjson','jsonl'],true))continue;
                $format=str_starts_with($name,'csv')?'csv':$name;
                $h=['service'=>$service,'project_id'=>$f->projects[0],'request_key'=>bin2hex(random_bytes(16)),
                    'format'=>$format,'metadata'=>$metadata,'sha256'=>hash('sha256',$bytes)];
                $receipt=importDocument($args,$kind,$h,$bytes);
                $state=$receipt['result'];
                $id=$state['id'];
                checkResult($state['state']==='COMPLETED'&&$receipt['source_file']['sha256']===$h['sha256'],'receipt');
                checkResult(importDocument($args,$kind,$h,$bytes)['result']['id']===$id,'replay');
                if($kind==='large'){
                    // Simulate a discard sent before finish but received after commit.
                    try {
                        LargeDataset::erase(...[...$scope,$id,true]);
                        throw new RuntimeException('Discard removed a completed dataset');
                    } catch (DomainException $e) {
                        checkResult($e->getMessage()==='LARGE_NOT_OPEN','stale discard conflict');
                    }
                    checkResult(!$db->inTransaction(),'discard rollback');
                    $report=LargeDataset::summary(...[...$scope,$id]);
                    $factors=LargeDataset::factors(...[...$scope,$id]);
                    checkResult(count($factors['factors'])===4&&!$factors['fully_accepted'],'factor scope');
                    $expanded=LargeDataset::factors(...[...$scope,$id,true])['factors'];
                    checkResult(count($expanded)===($ga?5:8),'expanded factors');
                    foreach ($expanded as $code=>$factor) {
                        checkResult($factor['status']===$oracle[$code]['status'],'status '.$code);
                        checkResult($factor['recommendation']['type']===$oracle[$code]['recommendation']['type'],'advice '.$code);
                        checkResult($factor['evidence']['source_sha256']===$h['sha256'],'provenance '.$code);
                    }
                    checkResult($report['independently_verified']===false,'source');
                }else{
                    $report=Store::get(...[...$scope,$state['report_id']])['result'];
                }
                foreach($expected as $metric=>$number){
                    $got=$report['metrics'][$metric]??null;
                    checkResult(is_numeric($got)&&abs($got-$number)<1.e-9,"$kind $service $format $metric");
                }
                if($kind==="large")LargeDataset::erase(...[...$scope,$id]);
                ++$files;
            }
            if(!$ga){
                // A separate query for each prior segment keeps the pairs independent.
                $segments=[];
                foreach(['all','desktop','mobile'] as $device)foreach(['all','pol','ukr'] as $country)
                    $segments[]=compact('device','country');
                $seed=[];
                foreach($segments as $i=>$part)$seed[]=array_replace($rows[0],$part,['query'=>'item '.$i]);
                $large=$kind==='large';
                $batch=\AIVisiory\ServiceWorkbench\BatchImport::class;
                $request=bin2hex(random_bytes(16));
                $start=$large?LargeDataset::create(...[...$scope,'gsc',$metadata,hash('sha256',json_encode($seed)),$request])
                    :$batch::create(...[...$scope,'gsc',$metadata,$request]);
                $id=$start['id'];
                if($large)LargeDataset::append(...[...$scope,$id,0,$seed]);
                else $batch::append(...[...$scope,$id,0,['rows'=>$seed]]);
                foreach($segments as $i=>$before)foreach($segments as $after){
                    $cross=$before!==$after;
                    foreach($before as $field=>$value)
                        if($value!=='all'&&$after[$field]!=='all'&&$value!==$after[$field])$cross=false;
                    try{
                        \AIVisiory\ServiceWorkbench\SearchScope::checkChunk($db,$id,[array_replace($seed[$i],$after)],$large);
                        checkResult(!$cross,'missed SQL segment overlap');
                    }catch(InvalidArgumentException $e){
                        checkResult($cross&&$e->getMessage()==='OVERLAPPING_GSC_ROWS','unrelated SQL segment blocked');
                    }
                }
                $table=$large?'large_dataset_rows':'service_import_row_keys';
                $column=$large?'dataset_id':'session_id';
                $db->prepare("UPDATE $table SET gsc_scope=NULL WHERE $column=?")->execute([$id]);
                try{
                    \AIVisiory\ServiceWorkbench\SearchScope::checkChunk($db,$id,[$seed[0]],$large);
                    throw new LogicException('Unverifiable pre-migration segment accepted');
                }catch(DomainException $e){
                    checkResult($e->getMessage()==='GSC_REIMPORT_REQUIRED','legacy session guard');
                }
                if($large)LargeDataset::erase(...[...$scope,$id]);
                else $batch::cancel(...[...$scope,$id]);
            }
            checkResult(glob(getenv('AIVISIORY_RAW_SOURCE_DIR').'/source-*')===[],'staging cleanup');
        }finally{
            foreach(['service_import_sessions','service_runs'] as $table)
                $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
            $f->cleanup();
        }
    }
}
checkResult($files===20,'matrix coverage');
echo "PASS $checks checks, $files imports and replays, both Google services, BOM CSV/semicolon/tab, JSON, JSONL, NDJSON\n";
