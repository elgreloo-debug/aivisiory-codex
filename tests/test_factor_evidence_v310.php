<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
$base=['source'=>'HTML_ONLY','content_formatting'=>['paragraphs'=>2,'lists'=>1,'list_items'=>3,'tables'=>0,'emphasis_nodes'=>1,'blockquote_nodes'=>0],'pagination_links'=>['next'=>['/page/2']]];
$f=FactorEvidence::fromSignals($base)['factors'];
if(count($f)<14 || $f['B18']['status']!=='OBSERVED' || $f['A23']['status']!=='OBSERVED')throw new RuntimeException('NORMAL');
$base['pagination_links']=['next'=>['','/page/2']];
$f=FactorEvidence::fromSignals($base)['factors'];
if($f['A23']['status']!=='NEEDS_REVIEW')throw new RuntimeException('INVALID_PAGINATION');
$base['content_formatting']['lists']=-1;
$f=FactorEvidence::fromSignals($base)['factors'];
if($f['B18']['status']!=='NOT_MEASURED')throw new RuntimeException('INVALID_FORMATTING');
echo "PASS v310\n";
