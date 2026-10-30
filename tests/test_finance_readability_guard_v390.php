<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/JobBillingPolicy.php';
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Finance\JobBillingPolicy;
use AIVisiory\Seo\FactorEvidence;
function must390(bool $v,string $message):void {if(!$v)throw new RuntimeException($message);}
foreach ([null,0,-1,'250',250.0] as $reserved) {
 $op=['state'=>'RESERVED']; if($reserved!==null)$op['reserved_cents']=$reserved;
 must390(JobBillingPolicy::settlementDecision(['status'=>'FAILED'],$op,0)==='MANUAL_RECONCILIATION','unsafe release');
}
must390(JobBillingPolicy::settlementDecision(['status'=>'FAILED'],['state'=>'RESERVED','reserved_cents'=>250],0)==='ELIGIBLE_FOR_RESERVATION_RELEASE','valid release');
$base=['source'=>'HTML_ONLY','content_evidence'=>['sentence_count_with_4plus_words'=>0,'average_sentence_words'=>null]];
must390(FactorEvidence::fromSignals($base)['factors']['B22']['status']==='NOT_MEASURED','empty text is not readable evidence');
$base['content_evidence']['sentence_count_with_4plus_words']=2;
$base['content_evidence']['average_sentence_words']=12.5;
must390(FactorEvidence::fromSignals($base)['factors']['B22']['status']==='OBSERVED','valid text evidence');
echo "PASS finance and readability v390\n";
