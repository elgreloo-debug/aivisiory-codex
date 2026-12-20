<?php
declare(strict_types=1);

use AIVisiory\ServiceWorkbench\{Executor,NativeImport,NativeBatchImport};
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/NativeBatchImport.php';

$doc=[
    'provider'=>'google_gsc',
    'period'=>['start'=>'2026-10-20','end'=>'2026-11-03'],
    'request_context'=>[
        'property'=>'sc-domain:example.org','dimensions'=>['query','date','page'],
        'timezone'=>'America/Los_Angeles','sampled'=>false,'complete'=>true,
    ],
    'response'=>['rows'=>[[
        'keys'=>['sample','2026-11-01','https://example.org/a'],
        'clicks'=>0,'impressions'=>10000,'position'=>7,
    ]]],
];
$cases=0;
foreach ([[],['first_incomplete_date'=>'2026-11-01'],['firstIncompleteHour'=>'2026-11-01T00:00:00-07:00']] as $meta) {
    $doc['response']['metadata']=$meta;
    $single=NativeImport::normalize('gsc',$doc);
    $header=$doc;
    $header['response']['rows']=[];
    $manifest=NativeBatchImport::describe('gsc',$header,1);
    $batch=NativeBatchImport::normalize('gsc',$manifest,[
        'header'=>$header,'rows'=>$doc['response']['rows'],'file_rows'=>1,
    ]);
    if ($single!==$batch) throw new RuntimeException('freshness lost between import modes');
    // The opportunity processor accepts the normalized rows under its own field name.
    $input=['gsc_metrics'=>$single['rows'],'_source_context'=>$single['_source_context']]+$doc['period'];
    foreach (['en','uk','ru'] as $lang) {
        $report=Executor::run('ctr_opportunities',$input,1,$lang);
        $quality=$report['detail']['data_quality'];
        if ($report['metrics']['rows_checked']!==1
            || $quality['recommendations_suppressed']!==($meta!==[])
            || count($report['recommendations'])!==($meta===[]?1:0)
            || ($meta!==[] && ($quality['reasons'][0]['code']??null)!=='DECLARED_INCOMPLETE')) {
            throw new RuntimeException("unexpected CTR advice for $lang");
        }
        ++$cases;
    }
}
echo "PASS $cases CTR controls, direct and batch freshness, complete positive control and provisional data\n";
