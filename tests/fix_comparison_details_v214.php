<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FixVerification.php';
use AIVisiory\Seo\FixVerification;
$check=static fn(string $id,string $status,string $evidence):array=>['id'=>$id,'status'=>$status,'evidence'=>$evidence];
$report=static fn(array $checks):array=>['source'=>'LIVE_HTML','url'=>'https://example.com/','checks'=>$checks];
$before=['id'=>1,'checked_at'=>'2026-10-20 12:00:00','report'=>$report([$check('title','ISSUE','Missing'),$check('meta','PASS','Present'),$check('h1','ISSUE','Missing'),$check('old','ISSUE','Old check')])];
$after=['id'=>2,'checked_at'=>'2026-10-21 12:00:00','report'=>$report([$check('title','PASS','Added'),$check('meta','ISSUE','Removed'),$check('h1','ISSUE','Still missing'),$check('new','ISSUE','New check')])];
$v=FixVerification::verify($before,$after);$out=[];
foreach($v['changes'] as $c){$out[$c['finding_id']]=$c;}
foreach(['title'=>'VERIFIED_FIXED','meta'=>'REGRESSION','h1'=>'STILL_PRESENT','old'=>'NOT_RECHECKED','new'=>'NEW_CHECK'] as $id=>$state){if(($out[$id]['outcome']??null)!==$state)throw new RuntimeException('Wrong transition: '.$id);}
if($out['title']['before_evidence']!=='Missing'||$out['title']['after_evidence']!=='Added'||$out['old']['after_status']!==null||$out['new']['before_status']!==null)throw new RuntimeException('Evidence mismatch');
if($v['summary']['verified']!==1||$v['summary']['new_issues']!==2)throw new RuntimeException('Summary mismatch');
$ui=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach(['comparisonLabels','result.changes','before_evidence','after_evidence'] as $term)if(!str_contains($ui,$term))throw new RuntimeException('Missing UI comparison '.$term);
echo "PASS detailed comparison and missing-check integrity\n";
