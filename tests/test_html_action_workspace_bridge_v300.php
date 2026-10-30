<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/HtmlActionWorkspaceBridge.php';
use AIVisiory\Recommendations\HtmlActionWorkspaceBridge as B;
use AIVisiory\Recommendations\ScopedActionWorkspace as W;
$s=['source'=>'HTML_ONLY','on_page'=>['title_count'=>0,'meta_description_count'=>0,'h1_count'=>1],'images'=>['missing_alt_attribute'=>2]];
$a=B::build($s,2,5,9,'https://example.com/path','2026-10-26T09:00:00Z');
if($a['view']['total']!==3||$a['view']['priorities']['P1']!==1||$a['view']['priorities']['P2']!==2)throw new RuntimeException('Missing action mapping');
$id=$a['view']['tasks'][0]['id'];
$w=W::transition($a['workspace'],$a['view'],2,5,'https://example.com/path',0,$id,'IN_PROGRESS');
$b=B::build($s,2,5,9,'https://example.com/path','2026-10-26T09:00:00Z',$w);
if($b['view']['statuses']['IN_PROGRESS']!==1||$b['workspace_revision']!==1)throw new RuntimeException('Progress overlay lost');
try{B::build($s,3,5,9,'https://example.com/path','2026-10-26T09:00:00Z',$w);throw new RuntimeException('Tenant leak');}catch(InvalidArgumentException $e){}
$s['on_page']['title_count']=1;
$c=B::build($s,2,5,9,'https://example.com/path','2026-10-26T10:00:00Z',$w);
if($c['view']['total']!==2)throw new RuntimeException('Stale finding still present');
if($c['source']!=='HTML_ONLY'||!isset($b['view']['tasks'][0]['details']['verification']))throw new RuntimeException('Missing evidence');
echo "PASS html action workspace bridge v300\n";
