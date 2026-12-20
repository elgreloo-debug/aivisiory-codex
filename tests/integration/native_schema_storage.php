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
function schemaCheck(bool $condition,string $label):void {
    global $checks;
    if(!$condition)throw new RuntimeException($label);
    ++$checks;
}
function importSchema(array $args,string $kind,array $header,string $bytes):array {
    $fp=fopen('php://temp','w+');
    try{
        fwrite($fp,json_encode($header,JSON_THROW_ON_ERROR)."\n".$bytes);
        rewind($fp);
        $h=RawSourceImport::header($fp);
        return RawSourceImport::run(...[...$args,$kind,$h,$fp]);
    }finally{fclose($fp);}
}
$headers=static fn(array $keys)=>array_map(static fn($name)=>compact('name'),$keys);
$values=static fn(array $items)=>array_map(static fn($value)=>compact('value'),$items);
$period=['start'=>'2026-11-01','end'=>'2026-11-01'];
$url='https://large.example/landing';
$files=0;
foreach(['large','batch'] as $kind){
    foreach([['JPY','Asia/Tokyo','100','-5',100,-5],['EUR','Europe/Kyiv','1.20','-0.03',120,-3],
        ['KWD','Asia/Kathmandu','1.005','-0.012',1005,-12],[null,'America/Los_Angeles','3','0',3,0]]
        as [$currency,$zone,$initial,$correction,$first,$second]){
        $ga=$currency!==null;
        $service=$ga?'ga4':'gsc';
        $f=new LargeDatasetFixture();
        $db=$f->db;
        $args=[$db,$f->tenant,$f->user];
        $scope=[...$args,$f->projects[0]];
        $meta=$period+($ga?['currency'=>$currency]:[]);
        $context=['timezone'=>$zone,'sampled'=>false,'complete'=>true]+($ga?['property'=>'properties/123']:
            ['property'=>'sc-domain:large.example','dimensions'=>['country','page','device','date','query']]);
        $header=['service'=>$service,'project_id'=>$f->projects[0],'format'=>'json','metadata'=>$meta];
        $reports=[];
        try{
            foreach([[$initial,$first],[$correction,$second]] as [$amount,$expected]){
                $response=$ga?[
                    'dimensionHeaders'=>$headers(['pageLocation','sessionDefaultChannelGroup','date']),
                    'metricHeaders'=>$headers(['conversions','totalRevenue','sessionsWithKeyEvents','sessions','keyEvents']),
                    'metadata'=>['currencyCode'=>$currency,'timeZone'=>$zone],
                    'rows'=>[['dimensionValues'=>$values([$url,'Organic Search','20261101']),
                        'metricValues'=>$values(['1.25',$amount,'1','8','1.250'])]]
                ]:['rows'=>[['keys'=>['usa',$url,'mobile','2026-11-01','query'],'clicks'=>(int)$amount,'impressions'=>8,'position'=>2.5]]];
                $bytes=json_encode(['provider'=>'google_'.$service,'period'=>$period,'request_context'=>$context,
                    'response'=>$response+['rowCount'=>1]],JSON_THROW_ON_ERROR);
                $h=$header+['request_key'=>bin2hex(random_bytes(16)),'sha256'=>hash('sha256',$bytes)];
                $receipt=importSchema($args,$kind,$h,$bytes);
                $state=$receipt['result'];
                schemaCheck($receipt['source_file']['sha256']===$h['sha256']&&$state['state']==='COMPLETED','completion');
                schemaCheck(importSchema($args,$kind,$h,$bytes)['result']['id']===$state['id'],'replay created duplicate');
                $key=$kind==='large'?$state['id']:$state['report_id'];
                $reports[$key]=$expected;
                $files++;
            }
            schemaCheck(count($reports)===2,'correction replaced original');
            foreach($reports as $id=>$expected){
                $report=$kind==='large'?LargeDataset::summary(...[...$scope,$id]):Store::get(...[...$scope,$id])['result'];
                $metrics=$report['metrics'];
                schemaCheck($metrics[$ga?'revenue_cents':'clicks']===$expected,"$kind $service signed value");
                schemaCheck(($metrics[$ga?'sessions':'impressions']??null)===8,'denominator');
                if($ga) schemaCheck($metrics['converted_sessions']===1&&$metrics['conversion_rate']===0.125,'key session');
                else schemaCheck((float)$metrics['ctr']===$expected/8.0,'corrected CTR');
                if($kind==='large')LargeDataset::erase(...[...$scope,$id]);
            }
            schemaCheck(glob(getenv('AIVISIORY_RAW_SOURCE_DIR').'/source-*')===[],'staging');
        }finally{
            foreach(['service_import_sessions','service_runs'] as $table)
                $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
            $f->cleanup();
        }
    }
}
schemaCheck($files===16,'matrix');
echo "PASS $checks checks, $files MySQL imports and replays, original and corrected values\n";
