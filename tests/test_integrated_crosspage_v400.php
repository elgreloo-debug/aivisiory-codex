<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ProjectGraphFactorIntegration.php';
require_once dirname(__DIR__).'/src/Seo/CrossPageFactorIntegration.php';
require_once dirname(__DIR__).'/src/Seo/SiteInternalLinkGraph.php';
require_once dirname(__DIR__).'/src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\{ProjectGraphFactorIntegration as G,CrossPageFactorIntegration as X,SiteInternalLinkGraph as L,CanonicalFactorCatalog as C,FactorCoverageSummary as S,PageReportPresenter as P};
function ok400(bool $v,string $name):void{if(!$v)throw new RuntimeException($name);}
$f=C::report(C::load(dirname(__DIR__).'/config/factors.json'),['factors'=>[]]);
$f['factors']['E01']['status']='OBSERVED';$f['counts']['OBSERVED']++;$f['counts']['NOT_MEASURED']--;$f['factors']['E01']['source']='HTML_ONLY';$f['measured_count']=1;
$r=['source'=>'LIVE_HTML','url'=>'https://example.org/deep','checks'=>[],'canonical_factor_report'=>$f,'factor_coverage_summary'=>S::build($f)];
$r['actionable_summary']=P::build($r);
$graph=L::analyze([['url'=>'https://example.org/','is_root'=>true,'links'=>['https://example.org/a']],['url'=>'https://example.org/a','links'=>['https://example.org/b']],['url'=>'https://example.org/b','links'=>['https://example.org/c']],['url'=>'https://example.org/c','links'=>['https://example.org/deep']],['url'=>'https://example.org/deep','links'=>[]],['url'=>'https://example.org/island','links'=>[]]]);
$graph['snapshot_provenance']=['captured_at_by_url'=>array_fill_keys(array_column($graph['result']['edges'],'from'),'2026-10-28 00:00:00')+['https://example.org/deep'=>'2026-10-28 00:00:00','https://example.org/island'=>'2026-10-28 00:00:00'],'earliest_captured_at'=>'2026-10-28 00:00:00','latest_captured_at'=>'2026-10-28 00:00:00','timestamps_are_database_capture_times'=>true];
$r=G::attach($r,$graph);ok400($r['canonical_factor_report']['factors']['E01']['status']==='NEEDS_REVIEW','deep page review');ok400($r['canonical_factor_report']['factors']['E01']['site_graph_sample']['depth_from_explicit_root']===4,'depth');ok400(count($r['actionable_summary']['findings'])===1,'graph action');
ok400($r['canonical_factor_report']['factors']['A19']['status']==='OBSERVED','selected-sample inlinks observed');ok400($r['canonical_factor_report']['factors']['A19']['evidence']['selected_sample_incoming_links']===1,'A19 target inlink count');ok400($r['canonical_factor_report']['factors']['A19']['evidence']['sitewide_orphan_verified']===false,'A19 does not claim sitewide certainty');
$orphanFactors=C::report(C::load(dirname(__DIR__).'/config/factors.json'),['factors'=>[]]);$orphanFactors['factors']['E01']['status']='OBSERVED';$orphanFactors['counts']['OBSERVED']++;$orphanFactors['counts']['NOT_MEASURED']--;$orphanFactors['factors']['E01']['source']='HTML_ONLY';$orphanFactors['measured_count']=1;
$orphanReport=['source'=>'LIVE_HTML','url'=>'https://example.org/island','checks'=>[],'canonical_factor_report'=>$orphanFactors,'factor_coverage_summary'=>S::build($orphanFactors)];$orphanReport['actionable_summary']=P::build($orphanReport);
$self=L::analyze([
 ['url'=>'https://example.org/island/','links'=>['https://example.org/island','https://example.org/island/']],
 ['url'=>'https://example.org/deep','links'=>[]]
]);
$self['snapshot_provenance']=['captured_at_by_url'=>['https://example.org/deep'=>'2026-10-28 00:00:00','https://example.org/island/'=>'2026-10-28 00:00:00']];
$selfReport=G::attach($orphanReport,$self);
$selfFactors=$selfReport['canonical_factor_report']['factors'];
ok400($selfFactors['A19']['status']==='NEEDS_REVIEW'&&$selfFactors['A19']['evidence']['selected_sample_incoming_links']===0,'Self-loop cannot establish discovery');
ok400($selfFactors['E01']['site_graph_sample']['zero_incoming_in_sample']&&$selfFactors['E01']['site_graph_sample']['zero_outgoing_in_sample'],'Self-loop cannot establish navigation');
ok400($self['result']['directed_graph_diagnostics']['cyclic_group_count']===1,'Self-loop retained for cycle diagnostics');
$withOther=L::analyze([
 ['url'=>'https://example.org/island/','links'=>['https://example.org/island/']],
 ['url'=>'https://example.org/deep','links'=>['https://example.org/island','https://example.org/island/']]
]);
$withOther['snapshot_provenance']=$self['snapshot_provenance'];
$a=G::attach($orphanReport,$withOther)['canonical_factor_report']['factors']['A19'];
ok400($a['status']==='OBSERVED'&&$a['evidence']['selected_sample_incoming_links']===1,'Distinct peer counts once');
$orphanReport=G::attach($orphanReport,$graph);$a19=$orphanReport['canonical_factor_report']['factors']['A19'];ok400($a19['status']==='NEEDS_REVIEW','zero selected-sample inlinks needs review');ok400($a19['source']==='USER_SUPPLIED_PROJECT_PAGE_LINKS','A19 source explicit');ok400($a19['evidence']['zero_incoming_in_selected_sample']===true&&$a19['evidence']['sitewide_orphan_verified']===false,'A19 sample scope preserved');ok400(isset($a19['recommendation']['trigger']['field'])&&$a19['recommendation']['trigger']['field']==='selected_sample_incoming_links','A19 recommendation trigger');ok400(count(array_filter($orphanReport['actionable_summary']['findings'],static fn(array $finding):bool=>($finding['id']??null)==='factor_A19'))===1,'A19 action shown in unified report');ok400(($orphanReport['factor_coverage_summary']['by_source']['USER_SUPPLIED_PROJECT_PAGE_LINKS']??null)===1,'A19 source included in coverage summary');
$can=['service'=>'cannibalization','source'=>'USER_SUPPLIED_KEYWORD_TARGETS','result'=>['overlap_count'=>1,'overlaps'=>[['declared_intent_status'=>'DIFFERENT_DECLARED_INTENTS']]]];
$gap=['service'=>'content_gaps','source'=>'USER_SUPPLIED_DATA','result'=>['target_url'=>'https://example.org/deep','gap_count'=>2,'lexical_clusters'=>['brake pads'=>['brake pads front','brake pads rear']]]];
$r=X::attach($r,$can,$gap);ok400($r['canonical_factor_report']['factors']['B26']['evidence']['declared_intent_breakdown']['DIFFERENT_DECLARED_INTENTS']===1,'intent evidence');ok400($r['canonical_factor_report']['factors']['B27']['evidence']['lexical_cluster_count']===1,'cluster evidence');ok400(count($r['actionable_summary']['findings'])===3,'three actionable findings');
echo "PASS v400 integrated graph, intent and content gap report\n";

require_once __DIR__.'/../src/Seo/StoredFactorCoverage.php';
$coverage=\AIVisiory\Seo\StoredFactorCoverage::read($r);
ok400(is_array($coverage)&&count($coverage['factors'])===349,'preserve stored cross-page coverage');
ok400($coverage['measured']===$r['factor_coverage_summary']['measured_total'],'actual measured total');
foreach(['source','summary','category','status','id'] as $change){
 $changed=$r;
 $entry=&$changed['canonical_factor_report']['factors']['A19'];
 match($change){
  'source'=>$entry['source']='OTHER',
  'summary'=>$changed['factor_coverage_summary']['by_source']=['HTML_ONLY'=>$coverage['measured']],
  'category'=>$entry['category']='B On-Page SEO',
  'status'=>$entry['status']='NOT_MEASURED',
  'id'=>$entry['factor_id']='P99',
 };
 unset($entry);
 ok400(\AIVisiory\Seo\StoredFactorCoverage::read($changed)===null,'reject inconsistent '.$change);
}
echo "PASS project factor sources and mismatching totals, IDs and categories\n";
