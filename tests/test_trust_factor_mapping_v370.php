<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
$r=AIVisiory\Seo\FactorEvidence::fromSignals(['source'=>'HTML_ONLY','trust_provenance_evidence'=>['author_declarations'=>1,'publication_date_declarations'=>['2026-10-01'],'modification_date_declarations'=>[],'citation_markup_count'=>2,'explicit_reference_links'=>1]]);
foreach(['D05','G16','G18'] as $id)if(($r['factors'][$id]['status']??'')!=='OBSERVED')throw new RuntimeException($id);
$r=AIVisiory\Seo\FactorEvidence::fromSignals(['source'=>'HTML_ONLY']);
foreach(['D05','G16','G18'] as $id)if(($r['factors'][$id]['status']??'')!=='NOT_MEASURED')throw new RuntimeException($id);
echo "PASS provenance factor mapping\n";
