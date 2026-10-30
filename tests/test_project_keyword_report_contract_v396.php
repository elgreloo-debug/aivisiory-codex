<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/ProjectScopedKeywordReport.php';
use AIVisiory\Seo\ProjectScopedKeywordReport as K;
function check396b(bool $ok):void{if(!$ok)throw new RuntimeException('ASSERTION_FAILED');}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP SQL integration: PDO SQLite unavailable\n";exit(0);}
$db=new PDO('sqlite::memory:');
try{K::attach($db,[],1,1,1,5,[6],[5=>['alpha']],[]);throw new RuntimeException('INCOMPLETE_KEYWORDS_ACCEPTED');}catch(InvalidArgumentException $e){check396b($e->getMessage()==='KEYWORD_PAGE_COUNT_MISMATCH');}
try{K::attach($db,[],1,1,1,5,[6],[5=>['alpha'],6=>['beta'],7=>[]],[]);throw new RuntimeException('EXTRA_KEYWORDS_ACCEPTED');}catch(InvalidArgumentException $e){check396b($e->getMessage()==='KEYWORD_PAGE_COUNT_MISMATCH');}
echo "PASS project keyword report preflight\n";
