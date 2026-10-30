<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
$cases=[
 ['url'=>'file:///etc/passwd','html'=>'<h1>x</h1>','error'=>'INVALID_URL'],
 ['url'=>'https://user:pass@example.com/','html'=>'<h1>x</h1>','error'=>'INVALID_URL'],
 ['url'=>'https://example.org/','html'=>'','error'=>'INVALID_HTML'],
 ['url'=>'https://example.org/','html'=>str_repeat('x',1048577),'error'=>'INVALID_HTML'],
];
$count=0;
foreach($cases as $case){
 try{LocalPageAnalyzer::run('metadata',$case);throw new RuntimeException('Expected rejection');}
 catch(InvalidArgumentException $e){if($e->getMessage()!==$case['error'])throw $e;$count++;}
}
try{LocalPageAnalyzer::run('not_a_service',['url'=>'https://example.org/','html'=>'x']);throw new RuntimeException('Expected rejection');}
catch(InvalidArgumentException $e){if($e->getMessage()!=='LOCAL_PROCESSOR_UNAVAILABLE')throw $e;$count++;}
echo "PASS $count local security assertions\n";
