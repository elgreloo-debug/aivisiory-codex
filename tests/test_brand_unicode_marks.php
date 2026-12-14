<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/BrandConsistencyEvidence.php';
use AIVisiory\Seo\BrandConsistencyEvidence;
foreach ([['AND',"AND\u{0301}",'NEEDS_REVIEW'],['AND',"X\u{0301}AND",'NEEDS_REVIEW'],['AND','Parts (AND)','OBSERVED'],['АвтоНова-Д','АВТОНОВА-Д','OBSERVED'],['AND','CANDY','NEEDS_REVIEW'],[null,'AND','NOT_MEASURED']] as [$brand,$title,$expected]) {
 if (BrandConsistencyEvidence::inspect($brand,['html_title'=>$title])['status']!==$expected) throw new RuntimeException('Unexpected status: '.$title);
}
echo "PASS brand Unicode marks (6 cases)\n";
