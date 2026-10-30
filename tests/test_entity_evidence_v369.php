<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/EntityEvidence.php';
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
require_once __DIR__.'/../src/Seo/FactorRecommendationRules.php';
use AIVisiory\Seo\EntityEvidence;
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Seo\FactorRecommendationRules;
$e=EntityEvidence::inspect(['{"@context":"https://schema.org","@graph":[{"@type":"Organization","name":"Acme","@id":"https://example.org/#org"},{"@type":"Person"}]}']);
assert($e['counts']['typed_entities']===2);
assert($e['counts']['named_entities']===1);
assert($e['counts']['unnamed_entities']===1);
$f=FactorEvidence::fromSignals(['source'=>'HTML_ONLY','entity_evidence'=>$e]);
assert($f['factors']['G09']['status']==='NEEDS_REVIEW');
assert(FactorRecommendationRules::forFactor('G09','NEEDS_REVIEW',$f['factors']['G09']['evidence'])!==null);
$empty=FactorEvidence::fromSignals(['source'=>'HTML_ONLY','entity_evidence'=>EntityEvidence::inspect([])]);
assert($empty['factors']['G09']['status']==='NOT_MEASURED');
echo "PASS entity evidence v369\n";
