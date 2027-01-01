<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/ImportedFactorMeasurements.php';require_once __DIR__.'/CanonicalFactorCatalog.php';require_once __DIR__.'/../ServiceWorkbench/Analytics.php';require_once __DIR__.'/../ServiceWorkbench/Analyses.php';
/** Explicit imported metrics only, never ranking effects or externally verified facts. */
final class DatasetFactorEvidence {
 public static function build(string $service,array $data,?string $selectedUrl=null):array {
  $items=[];$add=static function(string $id,array $evidence,bool $measured=true)use(&$items):void{$items[$id]=['factor_id'=>$id,'status'=>$measured?'OBSERVED':'NOT_MEASURED','source'=>'USER_IMPORTED_DATA','evidence'=>$evidence,'limitation'=>'Supplied dataset only; property, freshness, sampling and provider authenticity are not independently verified. No ranking or causal claim.'];};
  if(in_array($service,['gsc','gsc_queries'],true) && isset($data['gsc_export'])){
   $g=\AIVisiory\ServiceWorkbench\Analytics::searchExport($service,$data,$selectedUrl);
   if($selectedUrl!==null)throw new \InvalidArgumentException('INVALID_EXPORT_SCOPE');
   $scope=['period'=>$g['period'],'dimension'=>$g['dimension'],'rows'=>count($g['rows'])];
   if($g['method']==='PROJECT_DAILY_TOTALS'){
    // Do not promote a partial calendar to period totals.
    $days=(new \DateTimeImmutable($g['period']['start']))->diff(new \DateTimeImmutable($g['period']['end']))->days+1;
    if($days!==count($g['rows']))throw new \InvalidArgumentException('MISSING_GSC_DATES');
    foreach(['K01'=>'impressions','K02'=>'clicks','K03'=>'ctr','K04'=>'position'] as $id=>$metric)
     $add($id,$scope+[$metric=>$g['metrics'][$metric]],$g['metrics'][$metric]!==null);
    // Coverage is restricted to the groups shown by Search Console, not all traffic.
    foreach(['K06'=>'page','K07'=>'device','K08'=>'country'] as $id=>$dimension){
     if(!isset($g['projections'][$dimension]))continue;
     $add($id,['dimension'=>$dimension==='page'?'url':$dimension,'period'=>$g['period'],
      'disclosed_only'=>true,'labels_retained'=>false]+$g['projections'][$dimension]);
    }
   }elseif($g['method']==='PROJECT_DISCLOSED_QUERIES'){
    // The query rows already live in the immutable report. Their totals exclude undisclosed queries.
    $add('K05',$scope+['disclosed_only'=>true,'clicks'=>$g['metrics']['clicks'],'impressions'=>$g['metrics']['impressions']],count($g['rows'])>0);
   }
  }elseif(in_array($service,['gsc','gsc_queries','cannibalization'],true)){
   $g=\AIVisiory\ServiceWorkbench\Analytics::gsc($data);$present=count($g['rows'])>0;
   foreach(['K01'=>'impressions','K02'=>'clicks','K03'=>'ctr','K04'=>'position'] as $id=>$metric)$add($id,[$metric=>$g['metrics'][$metric],'period'=>$g['period']],$present&&$g['metrics'][$metric]!==null);
   foreach(['K05'=>'query','K06'=>'url','K07'=>'device','K08'=>'country'] as $id=>$dimension){$groups=[];$complete=$present;
    foreach($g['rows'] as $row){$key=$row[$dimension];if(in_array($dimension,['device','country'],true)&&$key==='all')$complete=false;$groups[$key]??=['clicks'=>0,'impressions'=>0,'weighted_position_sum'=>0];$groups[$key]['clicks']+=$row['clicks'];$groups[$key]['impressions']+=$row['impressions'];$groups[$key]['weighted_position_sum']+=($row['position']??0)*$row['impressions'];}
    ksort($groups,SORT_STRING);foreach($groups as &$group){$i=$group['impressions'];$group['ctr']=$i?$group['clicks']/$i:null;$group['position']=$i?$group['weighted_position_sum']/$i:null;unset($group['weighted_position_sum']);}unset($group);
    $add($id,['dimension'=>$dimension,'groups'=>$complete?$groups:[],'period'=>$g['period']],$complete);
   }
  }elseif($service==='pagespeed'){
   $p=\AIVisiory\ServiceWorkbench\Analyses::run('pagespeed',$data);
   foreach(['C01'=>'lcp_ms','C02'=>'inp_ms','C03'=>'cls','C04'=>'ttfb_ms','C05'=>'fcp_ms','C06'=>'lighthouse_performance'] as $id=>$metric){$v=$p['metrics'][$metric]??null;$add($id,[$metric=>$v,'assessment'=>$p['assessments'][$metric]??null,'kind'=>$p['kind']],$v!==null);}
   if(array_key_exists('lighthouse',$data)){
    require_once __DIR__.'/../ServiceWorkbench/LighthouseImport.php';
    require_once __DIR__.'/LabFactorEvidence.php';
    $lab=\AIVisiory\ServiceWorkbench\LighthouseImport::read($data,$selectedUrl,'en');
    foreach(LabFactorEvidence::observations($lab,$p['observed_at']) as $id=>$evidence){
     $add($id,$evidence);
     $items[$id]['limitation']=LabFactorEvidence::labels('en')['limit'];
    }
   }
  }elseif(!in_array($service,ImportedFactorMeasurements::SERVICES,true))throw new \InvalidArgumentException('UNSUPPORTED_DATASET_FACTOR_SOURCE');
  if(in_array($service,ImportedFactorMeasurements::SERVICES,true))$items+=ImportedFactorMeasurements::build($service,$data);
  $registry=CanonicalFactorCatalog::load(__DIR__.'/../../config/factors.json');$report=CanonicalFactorCatalog::report($registry,['factors'=>$items]);$report['sources']=['USER_IMPORTED_DATA'];$report['measured_count']=$report['counts']['OBSERVED']+$report['counts']['NEEDS_REVIEW'];return $report;
 }
}
