<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SiteGraphEvidence.php';
use AIVisiory\Seo\SiteGraphEvidence as G;
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/site_graph_20261105/graph.json'),true,512,JSON_THROW_ON_ERROR);
$input=$fixture['input'];$n=0;
function sg(bool $ok,string $message):void{global $n;$n++;if(!$ok)throw new RuntimeException($message);}
function sgReject(array $value,string $code):void{try{G::analyze($value);throw new LogicException('accepted invalid graph');}catch(InvalidArgumentException $e){sg($e->getMessage()===$code,'expected '.$code.' got '.$e->getMessage());}}
$r=G::analyze($input);$f=$r['site_graph_factor_observations'];
sg($r['metrics']===$fixture['expected_metrics'],'independent numeric totals');
foreach(['A18','E07'] as $id){sg($f[$id]['evidence']['shortest_depth_by_url']===$fixture['depth'],$id.' shortest path shortcut');sg($f[$id]['evidence']['unreachable_urls']===$fixture['unreachable'],$id.' disconnected cycle');}
foreach(['A19','E06'] as $id){sg($f[$id]['status']==='NEEDS_REVIEW',$id.' orphan review');sg($f[$id]['evidence']['zero_inlink_nonroot_urls']===$fixture['orphans'],$id.' self-link is not discovery');}
foreach(['A30','B20'] as $id){sg($f[$id]['status']==='NEEDS_REVIEW',$id.' duplicate hash review');sg($f[$id]['evidence']['equal_hash_groups']===$fixture['hash_groups'],$id.' hash group');}
sg($f['E10']['evidence']['link_distribution']['https://example.org/b']===['incoming_unique_pages'=>2,'outgoing_unique_targets'=>0,'shortest_depth'=>1],'distribution exact');
sg($r['inventory']['duplicate_edges_ignored']===1,'edge deduplication');
foreach($f as $id=>$row){sg($row['certified']===false,$id.' not certified');sg($row['recommendation']['business_impact']['traffic']===null,$id.' no fabricated benefit');sg($row['evidence']['input_sha256']===hash('sha256',json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION)),$id.' binds supplied evidence');}
$partial=$input;$partial['inventory_complete']=false;$p=G::analyze($partial);
foreach(['A19','E06'] as $id){sg($p['site_graph_factor_observations'][$id]['status']==='NOT_MEASURED',$id.' partial cannot prove absence');sg($p['site_graph_factor_observations'][$id]['evidence']['zero_inlink_nonroot_urls']===null,$id.' null unknown');}
$frontier=$input;$frontier['edges'][]=['from'=>$input['root'],'to'=>'https://example.org/not-in-inventory'];$p=G::analyze($frontier);sg($p['metrics']['zero_inlink_pages']===null,'frontier prevents closed inventory');sg($p['inventory']['frontier_targets']===1,'missing is not broken');
$noHash=$input;unset($noHash['pages'][0]['content_sha256']);$p=G::analyze($noHash);foreach(['A30','B20'] as $id)sg($p['site_graph_factor_observations'][$id]['status']==='NOT_MEASURED',$id.' complete hash coverage required');
$repaired=$input;$repaired['edges'][]=['from'=>$input['root'],'to'=>'https://example.org/orphan'];$repaired['pages'][2]['content_sha256']=str_repeat('5',64);$p=G::analyze($repaired);foreach(['A19','E06','A30','B20'] as $id)sg($p['site_graph_factor_observations'][$id]['status']==='OBSERVED',$id.' controlled repair');
$reverse=$input;$reverse['pages']=array_reverse($reverse['pages']);$reverse['edges']=array_reverse($reverse['edges']);$p=G::analyze($reverse);sg($p['metrics']===$r['metrics'],'row order independent');sg($p['site_graph_factor_observations']['E10']['evidence']['link_distribution']===$f['E10']['evidence']['link_distribution'],'distribution row order independent');
$empty=$input;$empty['pages']=[];$empty['edges']=[];foreach(G::analyze($empty)['site_graph_factor_observations'] as $row)sg($row['status']==='NOT_MEASURED','empty not established');
$bad=$input;$bad['pages'][]=$bad['pages'][0];sgReject($bad,'DUPLICATE_GRAPH_PAGE');
$bad=$input;$bad['pages'][0]['url']='https://other.example/';sgReject($bad,'GRAPH_ORIGIN_MISMATCH');
$bad=$input;$bad['pages'][0]['content_sha256']='no';sgReject($bad,'INVALID_GRAPH_HASH');
$bad=$input;$bad['inventory_complete']='true';sgReject($bad,'INVALID_GRAPH_COMPLETENESS');
$bad=$input;$bad['pages']=array_slice($bad['pages'],1);sgReject($bad,'GRAPH_ROOT_MISSING');
$bad=$input;$bad['edges'][]=['from'=>'https://example.org/missing','to'=>$input['root']];sgReject($bad,'GRAPH_SOURCE_MISSING');
$bad=$input;$bad['extra']=true;sgReject($bad,'UNKNOWN_GRAPH_FIELD');
$bad=$input;$bad['edges'][0]['nofollow']=false;sgReject($bad,'UNKNOWN_GRAPH_FIELD');
$bad=$input;$bad['pages']=array_fill(0,G::MAX_PAGES+1,$input['pages'][0]);sgReject($bad,'INVALID_ROWS');
$bad=$input;$bad['edges']=array_fill(0,G::MAX_EDGES+1,$input['edges'][0]);sgReject($bad,'INVALID_ROWS');
echo json_encode(['status'=>'PASS','assertions'=>$n,'bounded_factors'=>G::FACTORS],JSON_THROW_ON_ERROR)."\n";
