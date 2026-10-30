<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/AnswerStructureEvidence.php';
require_once __DIR__.'/../src/Seo/HtmlSignals.php';
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\HtmlSignals;use AIVisiory\Seo\FactorEvidence;
if(!class_exists('DOMDocument')){echo "SKIP DOM_EXTENSION_REQUIRED\n";exit(0);}
$html='<html><body><main><h2>What is SEO?</h2><p>Search engine optimization helps make useful website pages easier for people to discover.</p><h2>How much?</h2><h2>Summary</h2></main></body></html>';
$s=HtmlSignals::inspect($html,'https://example.com/guide');$a=$s['answer_structure_evidence'];
if($a['question_headings']!==2||$a['nearby_answer_candidates']!==1||$a['missing_nearby_answer_candidates']!==1)throw new RuntimeException('ANSWER_COUNTS');
$factors=FactorEvidence::fromSignals($s)['factors'];if($factors['B19']['status']!=='NEEDS_REVIEW')throw new RuntimeException('B19_STATUS');if($factors['G15']['status']!=='NOT_MEASURED')throw new RuntimeException('BRAND_MUST_NOT_BE_INFERRED');
$s=HtmlSignals::inspect('<html><body><h2>Introduction</h2></body></html>','https://example.com/');
if(FactorEvidence::fromSignals($s)['factors']['B19']['status']!=='NOT_MEASURED')throw new RuntimeException('NO_QUESTIONS_NOT_MEASURED');
echo "PASS answer structure B19 and independent G15\n";
