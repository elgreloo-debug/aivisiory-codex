<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\FactorEvidence;
function assert436(bool $ok,string $label):void { if(!$ok)throw new RuntimeException('FAIL '.$label); }
function run436(array $extra):array {return FactorEvidence::fromSignals(array_replace_recursive(['source'=>'HTML_ONLY'], $extra))['factors'];}
$base=['entity_evidence'=>['counts'=>['typed_entities'=>1,'named_entities'=>1,'unnamed_entities'=>0,'valid_blocks'=>1],'declared_types'=>['Organization']], 'structured_data_diagnostics'=>['blocks'=>1,'invalid_json'=>0,'issues'=>[]]];
assert436(run436($base)['D06']['status']==='OBSERVED','consistent organization');
assert436(run436(['entity_evidence'=>['declared_types'=>['Organization']]])['D06']['status']==='NOT_MEASURED','no entity evidence');
assert436(run436(['entity_evidence'=>['counts'=>['typed_entities'=>0,'named_entities'=>0,'unnamed_entities'=>0,'valid_blocks'=>0],'declared_types'=>['Organization']]])['D06']['status']==='NOT_MEASURED','zero entities');
assert436(run436(['entity_evidence'=>['counts'=>['typed_entities'=>1,'named_entities'=>2,'unnamed_entities'=>0,'valid_blocks'=>1],'declared_types'=>['Organization']]])['D06']['status']==='NOT_MEASURED','conflicting entity totals');
$brand=['brand_consistency_evidence'=>['status'=>'OBSERVED','brand_reference_supplied'=>true,'checked_title_declarations'=>2,'matching_title_declarations'=>2]];
assert436(run436($brand)['G15']['status']==='OBSERVED','consistent brand');
$brand['brand_consistency_evidence']['brand_reference_supplied']=false;
assert436(run436($brand)['G15']['status']==='NOT_MEASURED','unverified brand');
$brand['brand_consistency_evidence']['brand_reference_supplied']=true;
$brand['brand_consistency_evidence']['matching_title_declarations']=3;
assert436(run436($brand)['G15']['status']==='NOT_MEASURED','impossible match count');
$brand['brand_consistency_evidence']['matching_title_declarations']=1;
assert436(run436($brand)['G15']['status']==='NEEDS_REVIEW','partial matches');
$brand['brand_consistency_evidence']['checked_title_declarations']=0;
assert436(run436($brand)['G15']['status']==='NOT_MEASURED','zero checked declarations');
echo "PASS evidence integrity v436: 9 assertions\n";
