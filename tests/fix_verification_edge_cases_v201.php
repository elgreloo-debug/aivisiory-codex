<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FixVerification.php';
use AIVisiory\Seo\FixVerification;
$check=static fn(string $id,string $status):array=>['id'=>$id,'status'=>$status];
$report=static fn(array $checks):array=>['source'=>'LIVE_HTML','url'=>'https://example.org/','checks'=>$checks];
$before=['id'=>101,'checked_at'=>'2026-10-20 12:00:00','report'=>$report([$check('title','ISSUE'),$check('canonical','PASS'),$check('robots','ISSUE')])];
$after=['id'=>102,'checked_at'=>'2026-10-21 12:00:00','report'=>$report([$check('title','PASS'),$check('description','ISSUE'),$check('viewport','PASS')])];
$result=FixVerification::verify($before,$after);
if($result['summary']!==['verified'=>1,'unresolved'=>1,'new_issues'=>1])throw new RuntimeException('Wrong summary for added and removed checks: '.json_encode($result['summary']));
if($result['new_issues']!==['description'])throw new RuntimeException('New ISSUE check not surfaced');
if($result['unresolved']!==[['finding_id'=>'robots','status'=>'NOT_RECHECKED']])throw new RuntimeException('Removed PASS must not count as unresolved');
if($result['verified'][0]['finding_id']!=='title')throw new RuntimeException('Existing ISSUE to PASS not verified');
echo "PASS new/removed check semantics and independent verification\n";
