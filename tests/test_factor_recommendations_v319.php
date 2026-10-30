<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\CanonicalFactorCatalog;
$registry=CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json');
$cases=[
 ['B01',['title_count'=>0,'empty_title_count'=>0],'title_count',0],
 ['B02',['description_count'=>0,'empty_description_count'=>0],'description_count',0],
 ['B03',['h1_count'=>0,'empty_h1_count'=>0],'h1_count',0],
 ['B04',['heading_level_jumps'=>2],'heading_level_jumps',2],
 ['A03',['meta_noindex'=>true],'meta_noindex',true],
 ['A07',['canonical_link_count'=>0],'canonical_link_count',0],
 ['A10',['declared_url_scheme'=>'http'],'declared_url_scheme','http'],
];
foreach($cases as [$id,$evidence,$field,$value]){
 $r=CanonicalFactorCatalog::report($registry,['factors'=>[$id=>['factor_id'=>$id,'status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>$evidence]]]);
 $rec=$r['factors'][$id]['recommendation'];
 if(($rec['type']??null)!=='EVIDENCE_BASED_REVIEW'||($rec['trigger']['field']??null)!==$field||($rec['trigger']['count']??null)!==$value)throw new RuntimeException('FAILED '.$id);
}
$r=CanonicalFactorCatalog::report($registry,['factors'=>['A03'=>['factor_id'=>'A03','status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>['meta_noindex'=>true]]]]);
if($r['factors']['A03']['recommendation']['type']==='EVIDENCE_BASED_REVIEW')throw new RuntimeException('False remediation');
echo "PASS factor recommendations v319\n";
