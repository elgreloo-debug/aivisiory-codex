<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
require_once __DIR__.'/../src/Seo/FactorReportAssembler.php';
use AIVisiory\Seo\FactorEvidence;
use AIVisiory\Seo\FactorReportAssembler;
function check(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException($msg);}
$base=['source'=>'HTML_ONLY','url'=>'https://example.org/a?ref=1','on_page'=>['title_count'=>2,'empty_title_count'=>0,'meta_description_count'=>1,'empty_meta_description_count'=>0,'h1_count'=>1,'empty_h1_count'=>0], 'images'=>['total'=>2,'missing_alt_attribute'=>1], 'content_evidence'=>['sentence_count_with_4plus_words'=>2,'average_sentence_words'=>12.5], 'content'=>['visible_word_count_estimate'=>100], 'transport_hints'=>['mixed_content_candidates'=>1]];
$local=FactorEvidence::fromSignals($base);
check($local['factors']['B01']['status']==='NEEDS_REVIEW','multiple titles');
check($local['factors']['B02']['status']==='OBSERVED','description');
check($local['factors']['B14']['status']==='NEEDS_REVIEW','missing alt');
check($local['factors']['B22']['status']==='OBSERVED','sentence evidence');
$report=FactorReportAssembler::build($local);
check(count($report['factors'])===349,'349 factor report');
check($report['factors']['B01']['recommendation']['type']==='EVIDENCE_BASED_REVIEW','title recommendation');
check($report['factors']['B14']['recommendation']['type']==='EVIDENCE_BASED_REVIEW','alt recommendation');
check($report['factors']['A11']['status']==='NEEDS_REVIEW','mixed resources');
check($report['factors']['G01']['status']==='NOT_MEASURED','no invented AI visibility');
check($report['counts']['OBSERVED']+$report['counts']['NEEDS_REVIEW']+$report['counts']['NOT_MEASURED']===349,'counts');
$invalid=$base;$invalid['on_page']['empty_title_count']=3;
check(FactorEvidence::fromSignals($invalid)['factors']['B01']['status']==='NOT_MEASURED','inconsistent title counts');
$invalid=$base;$invalid['images']['missing_alt_attribute']=3;
check(FactorEvidence::fromSignals($invalid)['factors']['B14']['status']==='NOT_MEASURED','inconsistent image counts');
$invalid=$base;unset($invalid['content_evidence']['average_sentence_words']);
check(FactorEvidence::fromSignals($invalid)['factors']['B22']['status']==='NOT_MEASURED','missing sentence average');
$invalid=$base;$invalid['content_evidence']['average_sentence_words']=INF;
check(FactorEvidence::fromSignals($invalid)['factors']['B22']['status']==='NOT_MEASURED','infinite average');
// Missing fields differ from a measured zero. H1 allows multiple nonempty headings.
$fields=[
    'B01'=>['title_count','empty_title_count','title_count','empty_title_count','NEEDS_REVIEW'],
    'B02'=>['meta_description_count','empty_meta_description_count','description_count','empty_description_count','NEEDS_REVIEW'],
    'B03'=>['h1_count','empty_h1_count','h1_count','empty_h1_count','OBSERVED'],
];
foreach($fields as $id=>[$totalField,$emptyField,$totalEvidence,$emptyEvidence,$multipleStatus]){
    $cases=[
        'one nonempty'=>[1,0,'OBSERVED'],
        'two nonempty'=>[2,0,$multipleStatus],
        'one empty'=>[1,1,'NEEDS_REVIEW'],
        'measured zero'=>[0,0,'NEEDS_REVIEW'],
        'missing total'=>[null,0,'NOT_MEASURED'],
        'missing empty count'=>[1,null,'NOT_MEASURED'],
        'inconsistent counts'=>[1,2,'NOT_MEASURED'],
    ];
    foreach($cases as $case=>[$total,$empty,$status]){
        $signals=$base;
        $signals['on_page']=array_filter([$totalField=>$total,$emptyField=>$empty],static fn($value)=>$value!==null);
        $factor=FactorEvidence::fromSignals($signals)['factors'][$id];
        check($factor['status']===$status&&$factor['source']==='HTML_ONLY',"$id $case status/source");
        check($factor['evidence']===[$totalEvidence=>$total,$emptyEvidence=>$empty],"$id $case exact evidence");
        check($factor['limitation']!=='',"$id $case limitation");
        $canonical=FactorReportAssembler::build(['source'=>'HTML_ONLY','factors'=>[$id=>$factor]])['factors'][$id];
        if($status==='NEEDS_REVIEW'){
            check($canonical['recommendation']['type']==='EVIDENCE_BASED_REVIEW',"$id $case recommendation");
        }
    }
}
echo "PASS factor measurement evidence v411 including B01/B02/B03 boundaries (21 cases)\n";
