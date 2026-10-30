<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/DatasetFactorEvidence.php';
use AIVisiory\Seo\DatasetFactorEvidence as D;
$cases=[];$at='2026-10-20T00:00:00Z';
foreach(['C01'=>['lcp_ms',2500,4000],'C02'=>['inp_ms',200,500],'C03'=>['cls',.1,.25],'C04'=>['ttfb_ms',800,1800],'C05'=>['fcp_ms',1800,3000]] as $id=>[$metric,$good,$poor]){
 foreach([[$good,'good'],[$poor,'needs_improvement'],[$poor+1,'poor']] as [$value,$band]){
  $r=D::build('pagespeed',['observed_at'=>$at,'kind'=>'field_samples',$metric=>[$value]])['factors'][$id];
  if($r['evidence'][$metric]!==$value||$r['evidence']['assessment']['band']!==$band)throw new RuntimeException($id.' threshold');$cases[]=$id.' '.$value.' '.$band;
 }
}
foreach([[.9,'good'],[.5,'needs_improvement'],[.49,'poor']] as [$value,$band]){ $r=D::build('pagespeed',['observed_at'=>$at,'kind'=>'lab','lighthouse_performance'=>$value])['factors']['C06'];if($r['evidence']['assessment']['band']!==$band)throw new RuntimeException('lab threshold');$cases[]='C06 '.$value.' '.$band;}
$g=['start'=>'2026-10-01','end'=>'2026-10-31','rows'=>[['date'=>'2026-10-20','query'=>'parts','url'=>'https://example.org/a','clicks'=>0,'impressions'=>0,'position'=>null]]];$f=D::build('gsc',$g)['factors'];
foreach(['K01'=>0,'K02'=>0] as $id=>$value)if($f[$id]['status']!=='OBSERVED'||array_values($f[$id]['evidence'])[0]!==$value)throw new RuntimeException('observed zero '.$id);
foreach(['K03','K04','K07','K08'] as $id)if($f[$id]['status']!=='NOT_MEASURED')throw new RuntimeException('unknown factor '.$id);
$g['rows'][]=$g['rows'][0];try{D::build('gsc',$g);throw new LogicException('duplicate accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='DUPLICATE_GSC_ROW')throw $e;}
file_put_contents(__DIR__.'/../verification/v517/factor-boundaries.json',json_encode(['threshold_cases'=>$cases,'zero_unknown_and_duplicate_cases'=>7,'scope'=>'Existing imported factor observations; does not certify complete meanings or external sources'],JSON_PRETTY_PRINT));echo "PASS18 threshold boundaries and7 zero/unknown/duplicate checks\n";
