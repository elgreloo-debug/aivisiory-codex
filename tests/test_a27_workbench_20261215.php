<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/FactorEvidence.php';
require_once dirname(__DIR__).'/src/Seo/FactorReportAssembler.php';
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Seo\FactorReportAssembler;

$check=static function(bool $condition,string $description):void {
 if(!$condition)throw new RuntimeException('A27: '.$description);
};
$ids=FactorEvidence::WORKBENCH_PAGE_FACTORS;
$check(in_array('A27',$ids,true),'factor is absent from Page SEO workbench');
$check(count(array_filter($ids,static fn(string $id):bool=>$id==='A27'))===1,'A27 appears more than once');

$observed=FactorEvidence::fromSignals(['source'=>'HTML_ONLY','links'=>['internal'=>2,'invalid'=>0]]);
$a27=$observed['factors']['A27'];
$check($a27['status']==='OBSERVED','valid supplied links were not observed');
$check($a27['evidence']['supplied_page_internal_links']===2,'wrong internal link count');
$check($a27['evidence']['invalid_page_link_references']===0,'wrong invalid link count');
$check($a27['evidence']['targets_fetched']===false,'local HTML falsely claims destination requests');
$check($a27['source']==='HTML_ONLY','incorrect evidence provenance');
$check($observed['coverage']['certified']===0,'local observation falsely certified');

$canonical=FactorReportAssembler::build($observed);
$check($canonical['factors']['A27']['status']==='OBSERVED','A27 missing from canonical report');
$check($canonical['factors']['A27']['evidence']['targets_fetched']===false,'canonical report claims a target fetch');

$zero=FactorEvidence::fromSignals(['source'=>'HTML_ONLY','links'=>['internal'=>0,'invalid'=>0]])['factors']['A27'];
$check($zero['status']==='OBSERVED'&&$zero['evidence']['supplied_page_internal_links']===0,'measured zero was lost');
$missing=FactorEvidence::fromSignals(['source'=>'HTML_ONLY'])['factors']['A27'];
$check($missing['status']==='NOT_MEASURED','missing evidence was promoted to measured');
$check($missing['evidence']['targets_fetched']===false,'missing evidence claims destination fetch');
$malformed=FactorEvidence::fromSignals(['source'=>'HTML_ONLY','links'=>['internal'=>-1,'invalid'=>'bad']])['factors']['A27'];
$check($malformed['status']==='NOT_MEASURED','invalid link counts were accepted');

echo "PASS A27 Page SEO workbench registration and local evidence boundaries\n";
