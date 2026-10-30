<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
$signals=['source'=>'HTML_ONLY','url'=>'https://example.org/catalog?sort=asc','transport_hints'=>['mixed_content_candidates'=>2]];
$r=FactorEvidence::fromSignals($signals);
$f=$r['factors'];
foreach(['A10','A11','A12','A13'] as $id){if(!isset($f[$id]))throw new RuntimeException('Missing '.$id);}
if($f['A10']['status']!=='OBSERVED'||$f['A11']['status']!=='NEEDS_REVIEW'||$f['A13']['evidence']['has_query']!==true)throw new RuntimeException('Bad transport evidence');
$signals['transport_hints']=[];$r=FactorEvidence::fromSignals($signals);
if($r['factors']['A11']['status']!=='NOT_MEASURED')throw new RuntimeException('Missing evidence must not be asserted');
echo "PASS factor evidence v311\n";
