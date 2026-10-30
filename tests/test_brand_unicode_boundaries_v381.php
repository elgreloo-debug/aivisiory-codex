<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/BrandConsistencyEvidence.php';
use AIVisiory\Seo\BrandConsistencyEvidence;
function assert381(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
assert381(BrandConsistencyEvidence::inspect('AND',['html_title'=>'CANDY accessories'])['status']==='NEEDS_REVIEW','substring false positive');
assert381(BrandConsistencyEvidence::inspect('AND',['html_title'=>'AND — spare parts'])['status']==='OBSERVED','whole brand not detected');
assert381(BrandConsistencyEvidence::inspect('АвтоНова-Д',['html_title'=>'Запчастини | АВТОНОВА-Д'])['status']==='OBSERVED','unicode casefold failed');
assert381(BrandConsistencyEvidence::inspect('AND',['html_title'=>'BRANDNAME'])['status']==='NEEDS_REVIEW','embedded brand false positive');
assert381(BrandConsistencyEvidence::inspect('AND',['html_title'=>'ANDparts'])['status']==='NEEDS_REVIEW','prefix false positive');
assert381(BrandConsistencyEvidence::inspect('AND',['html_title'=>'Parts (AND)'])['status']==='OBSERVED','punctuation boundary failed');
assert381(BrandConsistencyEvidence::inspect(null,['html_title'=>'AND'])['status']==='NOT_MEASURED','unknown brand fabricated');
echo "PASS unicode brand boundaries v381\n";
