<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonStore.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{DatasetComparison,DatasetComparisonStore,Executor,View,Pdf};
use AIVisiory\ServiceWorkbench\DatasetComparisonText;
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
$count=0;
$zones=['UTC','America/Los_Angeles','Europe/Kyiv','Asia/Kathmandu','Pacific/Kiritimati'];
foreach (['ga4','gsc','gsc_queries'] as $service) {
    $data=$fixtures[$service==='ga4'?'ga4':'gsc'];
    foreach ($zones as $i=>$zone) {
        $data['baseline']['_source_context']['timezone']=$zone;
        $left=Executor::run($service,$data['baseline'],7)+['id'=>11];
        foreach (['same','zone','method','version'] as $case) {
            $target=$case==='zone'?$zones[($i+1)%count($zones)]:$zone;
            $data['current']['_source_context']['timezone']=$target;
            $right=Executor::run($service,$data['current'],7)+['id'=>12];
            if ($case==='method') $right['detail']['method']='other-aggregation';
            if ($case==='version') $right['version']='other-version';
            $original=serialize([$left,$right]);
            $c=DatasetComparison::compare($left,$right,['url']);
            $reason=match($case){
                'same'=>null,'method'=>'DATASET_METHOD_MISMATCH',default=>'REPORT_CONTEXT_NOT_COMPARABLE'
            };
            if ($c['reason']!==$reason || ($reason===null)!==(bool)$c['groups']
                || ($reason!==null && $c['status']!=='INCOMPARABLE'))
                throw new RuntimeException("Comparison allowed or wrongly refused: $case $service $zone");
            foreach (['ru','en','uk','ua'] as $lang) {
                $record=DatasetComparisonStore::record($c,7,$lang);
                $html=html_entity_decode(strip_tags(View::render($record,$lang)),ENT_QUOTES,'UTF-8');
                $pdf=PdfUnicodeText::extract(Pdf::render($record,$lang));
                $tokens=[$zone,$target,$left['version'],$right['version']];
                foreach (['baseline','current'] as $side) array_push($tokens,$data[$side]['start'],$data[$side]['end']);
                if ($reason!==null) $tokens[]=DatasetComparisonText::reason($reason,$lang);
                foreach (['HTML'=>$html,'PDF'=>$pdf] as $type=>$text) {
                    $plain=preg_replace('/\s+/u','',$text);
                    foreach ($tokens as $token) {
                        if (!$token || !str_contains($plain,preg_replace('/\s+/u','',$token)))
                            throw new RuntimeException("Lost $type $service $lang $case $token");
                    }
                }
                ++$count;
            }
            if ($original!==serialize([$left,$right])) throw new RuntimeException('Mutated history');
        }
    }
}
echo "PASS $count HTML and PDF comparisons, methods, versions and five time zones\n";
