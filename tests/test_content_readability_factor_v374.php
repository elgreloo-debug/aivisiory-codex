<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ContentEvidence.php';
require_once dirname(__DIR__).'/src/Seo/FactorEvidence.php';
require_once dirname(__DIR__).'/src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\ContentEvidence;
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Seo\CanonicalFactorCatalog;
function check374(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
$e=ContentEvidence::inspect('This is a sample sentence with several words. Another sentence contains enough words for counting.',[]);
$signals=['source'=>'HTML_ONLY','content_evidence'=>$e,'content'=>['visible_word_count_estimate'=>$e['word_count']]];
$observed=FactorEvidence::fromSignals($signals)['factors'];
check374($observed['B22']['status']==='OBSERVED','B22 not measured');
check374($observed['B22']['evidence']['sentences_with_4plus_words']===2,'sentence count');
check374(!isset($observed['B20']),'B20 duplicate content incorrectly claimed');
check374($observed['B16']['status']==='NOT_MEASURED','missing links should not be observed');
$registry=CanonicalFactorCatalog::load(dirname(__DIR__).'/config/factors.json');
check374($registry['B22']['name']==='Content Readability','canonical factor mismatch');
$report=CanonicalFactorCatalog::report($registry,['factors'=>$observed]);
check374($report['factors']['B22']['status']==='OBSERVED','registry report lost measurement');
check374($report['factors']['B20']['status']==='NOT_MEASURED','cross-page duplication fabricated');
check374($report['factors']['G15']['status']==='NOT_MEASURED','brand consistency fabricated');
$empty=FactorEvidence::fromSignals(['source'=>'HTML_ONLY'])['factors'];
check374($empty['B22']['status']==='NOT_MEASURED','missing text falsely measured');
echo "PASS content readability factor v374\n";
