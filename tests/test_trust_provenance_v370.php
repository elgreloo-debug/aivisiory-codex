<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/TrustProvenanceEvidence.php';
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\TrustProvenanceEvidence;
use AIVisiory\Seo\FactorEvidence;
if(!class_exists('DOMDocument')){echo "SKIP DOM extension missing\n";exit(0);}
$d=new DOMDocument();$d->loadHTML('<html><head><meta name="author" content="Editor"><meta property="article:published_time" content="2026-10-01"></head><body><cite>Study</cite></body></html>');
$xp=new DOMXPath($d);$e=TrustProvenanceEvidence::inspect($xp);
assert($e['author_declarations']===1);assert(count($e['publication_date_declarations'])===1);assert($e['citation_markup_count']===1);
$r=FactorEvidence::fromSignals(['source'=>'HTML_ONLY','trust_provenance_evidence'=>$e]);
foreach(['D05','G18','G16'] as $id)if(($r['factors'][$id]['status']??null)!=='OBSERVED')throw new RuntimeException($id);
echo "PASS provenance evidence v370\n";
