<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\CanonicalFactorCatalog as C;
$registry=C::load(__DIR__.'/../config/factors.json');$n=0;
function check445(bool $ok,string $label):void {global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);$n++;}
function rejects445(callable $fn,string $label):void {try{$fn();}catch(InvalidArgumentException|DomainException $e){check445(true,$label);return;}throw new RuntimeException('ACCEPTED '.$label);}
foreach(['B01'=>['title_count'=>0],'B14'=>['missing_alt_attribute'=>2],'B19'=>['missing_nearby_answer_candidates'=>1],'A03'=>['meta_noindex'=>true],'A10'=>['declared_url_scheme'=>'http']] as $id=>$evidence){
 $item=['factor_id'=>$id,'status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>$evidence];
 $r=C::report($registry,['factors'=>[$id=>$item]]);$rec=$r['factors'][$id]['recommendation'];
 check445($rec['type']==='EVIDENCE_BASED_REVIEW',$id.' action');check445(($rec['claim']??'')==='REVIEW_REQUIRED',$id.' claim');check445(($rec['priority']??'')==='UNASSESSED',$id.' no invented priority');check445(($r['certified']??-1)===0,$id.' no false certification');
 $item['status']='OBSERVED';$safe=C::report($registry,['factors'=>[$id=>$item]]);check445($safe['factors'][$id]['recommendation']['type']!=='EVIDENCE_BASED_REVIEW',$id.' no remediation for observed');
}
$none=C::report($registry,['factors'=>[]]);check445($none['counts']['NOT_MEASURED']===349,'missing evidence stays unmeasured');check445($none['factors']['B01']['recommendation']['type']==='COLLECT_EVIDENCE','missing evidence not invented');
$base=['factor_id'=>'B01','status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>['title_count'=>0]];
foreach([
 'unknown id'=>['ZZ'=>['factor_id'=>'ZZ','status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>[]]],
 'id mismatch'=>['B01'=>array_replace($base,['factor_id'=>'B02'])],
 'untrusted source'=>['B01'=>array_replace($base,['source'=>'USER_INPUT'])],
 'unknown status'=>['B01'=>array_replace($base,['status'=>'CERTIFIED'])],
 'nonarray evidence'=>['B01'=>array_replace($base,['evidence'=>'bad'])],
 'nonstring limitation'=>['B01'=>array_replace($base,['limitation'=>['x']])],
] as $label=>$factors)rejects445(fn()=>C::report($registry,['factors'=>$factors]),$label);
$source=['source'=>'HTML_ONLY','factors'=>['B01'=>$base]];
rejects445(fn()=>C::mergeObservations($source,$source),'cross-source collision');
rejects445(fn()=>C::mergeObservations(['source'=>'HTTP_CAPTURE','factors'=>['B01'=>$base]]),'source mismatch');
$repo=file_get_contents(__DIR__.'/../src/Seo/ProjectLinkSnapshotRepository.php');
check445(str_contains($repo,'tm.revoked_at IS NULL')&&str_contains($repo,'pm.revoked_at IS NULL'),'revocation predicates');
check445(str_contains($repo,'pu.project_id=?'),'project scoped query');
$endpoint=file_get_contents(__DIR__.'/../public/project_seo_comparison.php');
check445(str_contains($endpoint,'Security::requireCsrf')&&str_contains($endpoint,'ProjectRepository::activeProject($db,$identity[\'tenant_id\'],$identity[\'user_id\'],$project)'),'endpoint access controls');
$active=explode("public static function activeProject(",file_get_contents(__DIR__."/../src/Dashboard/ProjectRepository.php"),2)[1]??"";
foreach(["pm.user_id=?","pm.revoked_at IS NULL","tm.revoked_at IS NULL","tm.user_id=pm.user_id","p.tenant_id=? AND p.id=? AND p.archived_at IS NULL"] as $guard)check445(str_contains(explode("return ",$active,2)[0],$guard),"project scope ".$guard);
echo "PASS v445 recommendations and ACL source contracts: $n assertions\n";
