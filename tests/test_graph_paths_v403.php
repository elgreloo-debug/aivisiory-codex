<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\SiteInternalLinkGraph;
$base='https://example.org/';
$pages=[['url'=>$base.'home','links'=>[$base.'a',$base.'b'],'is_root'=>true],['url'=>$base.'a','links'=>[$base.'c']],['url'=>$base.'b','links'=>[$base.'c']],['url'=>$base.'c','links'=>[$base.'deep']],['url'=>$base.'deep','links'=>[]],['url'=>$base.'isolated','links'=>[]]];
$r=SiteInternalLinkGraph::analyze($pages)['result'];
$k=$base.'deep';
if(($r['depth_from_root'][$k]??null)!==3)throw new RuntimeException('BAD_DEPTH');
$path=$r['shortest_paths_from_root'][$k]??[];
if(count($path)!==4||$path[0]!==$base.'home'||end($path)!==$k)throw new RuntimeException('BAD_PATH');
if(isset($r['shortest_paths_from_root'][$base.'isolated']))throw new RuntimeException('INVENTED_PATH');
$pages[0]['is_root']=false;
$r=SiteInternalLinkGraph::analyze($pages)['result'];
if($r['shortest_paths_from_root']!==[]||$r['depth_from_root']!==[])throw new RuntimeException('INFERRED_ROOT');
echo "PASS graph shortest paths v403\n";
