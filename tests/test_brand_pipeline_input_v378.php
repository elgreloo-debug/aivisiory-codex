<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/BrandConsistencyEvidence.php';
require_once __DIR__.'/../src/Seo/FactorRecommendationRules.php';
use AIVisiory\Seo\BrandConsistencyEvidence;
use AIVisiory\Seo\FactorRecommendationRules;
use AIVisiory\Seo\PageReportPipeline;
$matching=BrandConsistencyEvidence::inspect('AIVisiory',['html_title'=>'AIVisiory | SEO','og_title'=>'AIVisiory tools']);
assert($matching['status']==='OBSERVED');
$bad=BrandConsistencyEvidence::inspect('AIVisiory',['html_title'=>'Other tools','og_title'=>'AIVisiory']);
if($bad['status']!=='NEEDS_REVIEW'||$bad['nonmatching_title_fields']!==['html_title'])throw new RuntimeException('BRAND_MISMATCH_UNDETECTED');
$action=FactorRecommendationRules::forFactor('G15',$bad['status'],['brand_reference_supplied'=>true,'nonmatching_title_fields'=>$bad['nonmatching_title_fields']]);
if(!is_array($action))throw new RuntimeException('MISSING_BRAND_RECOMMENDATION');
if(BrandConsistencyEvidence::inspect(null,['html_title'=>'Other'])['status']!=='NOT_MEASURED')throw new RuntimeException('UNVERIFIED_BRAND_MUST_NOT_BE_MEASURED');
$method=new ReflectionMethod(PageReportPipeline::class,'analyze');
if($method->getNumberOfParameters()!==5||$method->getParameters()[4]->getName()!=='verifiedBrand')throw new RuntimeException('PIPELINE_BRAND_INPUT_MISSING');
echo "PASS brand input contract, mismatch, recommendations, unverified fallback\n";
