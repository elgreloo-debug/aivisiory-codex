<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';
use AIVisiory\Navigation\Breadcrumbs;
foreach(['ru','en','uk'] as $loc){
 $h=Breadcrumbs::render([Breadcrumbs::home($loc),['label'=>'Account','url'=>'/aivisiory/dashboard'],['label'=>'Current']],$loc);
 assert(str_contains($h,'aria-current="page"'));assert(substr_count($h,'<a href=')===2);
 assert(str_contains($h,'/aivisiory/'.($loc==='uk'?'ua':$loc).'/'));
}
$h=Breadcrumbs::render([['label'=>'A','url'=>'/aivisiory/dashboard'],['label'=>'<script>']]);
assert(str_contains($h,'&lt;script&gt;'));assert(!str_contains($h,'<script>'));
foreach(['https://evil.example','//evil.example','/aivisiory/../../etc','javascript:alert(1)','/aivisiory/admin.php'] as $url){
 $thrown=false;try{Breadcrumbs::render([['label'=>'Bad','url'=>$url],['label'=>'Now']]);}catch(InvalidArgumentException $e){$thrown=true;}assert($thrown);
}
$bootstrap=(string)file_get_contents(__DIR__.'/../scripts/bootstrap_platform_owner_v117.php');
assert(str_contains($bootstrap,'stream_isatty(STDIN)'));assert(!str_contains($bootstrap,'posix_isatty'));
foreach(['src/Dashboard/DashboardView.php','public/admin.php','public/platform-admin/index.php','public/platform-admin/login.php'] as $f){
 assert(str_contains((string)file_get_contents(__DIR__.'/../'.$f),'Breadcrumbs::render'));
}
echo "v121 breadcrumbs + Windows bootstrap static checks OK\n";
