<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\CanonicalFactorCatalog as C;
use AIVisiory\Seo\SiteInternalLinkGraph as G;
$registry=C::load(__DIR__.'/../config/factors.json');$n=0;
function ok446(bool $condition,string $message):void {global $n;if(!$condition)throw new RuntimeException('FAIL: '.$message);$n++;}
function reject446(callable $fn,string $message):void {try{$fn();}catch(InvalidArgumentException|DomainException $e){ok446(true,$message);return;}throw new RuntimeException('ACCEPTED: '.$message);}
foreach(['B01'=>['title_count'=>0],'B02'=>['description_count'=>0],'B03'=>['h1_count'=>0],'A03'=>['meta_noindex'=>true],'A10'=>['declared_url_scheme'=>'http'],'B14'=>['missing_alt_attribute'=>1],'B19'=>['missing_nearby_answer_candidates'=>2]] as $id=>$evidence){
 $ob=['factor_id'=>$id,'status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>$evidence];
 $result=C::report($registry,['factors'=>[$id=>$ob]]);
 $rec=$result['factors'][$id]['recommendation'];
 ok446($rec['claim']==='REVIEW_REQUIRED',$id.' review');
 ok446($rec['priority']==='UNASSESSED',$id.' priority');
 ok446($result['certified']===0,$id.' uncertified');
 $ob['status']='OBSERVED';$observed=C::report($registry,['factors'=>[$id=>$ob]]);
 ok446($observed['factors'][$id]['recommendation']['type']!=='EVIDENCE_BASED_REVIEW',$id.' observed is not remediation');
}
foreach(['B01'=>['title_count'=>'0'],'B14'=>['missing_alt_attribute'=>-1],'A03'=>['meta_noindex'=>'true'],'A10'=>['declared_url_scheme'=>'javascript']] as $id=>$evidence){
 $result=C::report($registry,['factors'=>[$id=>['factor_id'=>$id,'status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>$evidence]]]);
 ok446($result['factors'][$id]['recommendation']['type']!=='EVIDENCE_BASED_REVIEW',$id.' no coercion');
}
$pages=[['url'=>'https://example.com/a','links'=>['https://example.com/b','https://example.com/b#section','javascript:alert(1)']],['url'=>'https://example.com/b','links'=>[]]];
$graph=G::analyze($pages);ok446($graph['result']['edge_count']===1,'fragment deduplication');ok446($graph['billable']===false,'no graph billing');ok446($graph['result']['page_count']===2,'no invented pages');
foreach(['file:///etc/passwd','javascript:alert(1)','https://u:p@example.com/x',"https://example.com/\n"] as $bad){$p=$pages;$p[0]['url']=$bad;reject446(fn()=>G::analyze($p),'reject unsafe page URL');}
$p=$pages;$p[0]['links']=[str_repeat('x',2049)];reject446(fn()=>G::analyze($p),'reject oversize link');
$p=$pages;$p[1]['url']='https://example.com/a/';reject446(fn()=>G::analyze($p),'reject duplicate normalized page');
$repo=file_get_contents(__DIR__.'/../src/Seo/ProjectLinkSnapshotRepository.php');
foreach(['tm.revoked_at IS NULL','pm.revoked_at IS NULL','pu.tenant_id=?','pu.project_id=?','pu.id IN (','count($found)!==count($urlIds)'] as $token)ok446(str_contains($repo,$token),'repo guard '.$token);
foreach(['public/page_check.php','public/project_seo_comparison.php'] as $endpoint){$source=file_get_contents(__DIR__.'/../'.$endpoint);ok446(str_contains($source,'Security::requireCsrf'),'csrf '.$endpoint);ok446(str_contains($source,'ProjectRepository::activeProject($db,$identity[\'tenant_id\'],$identity[\'user_id\'],$project)')&&str_contains($source,'Security::urlAccess('),'project access '.$endpoint);}
echo "PASS v446 adversarial factor, graph, and ACL contracts: $n assertions\n";
