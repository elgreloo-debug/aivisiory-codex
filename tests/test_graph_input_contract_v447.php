<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\SiteInternalLinkGraph;
$checks=0;
function check447(bool $value,string $why):void {global $checks;if(!$value)throw new RuntimeException($why);$checks++;}
function invalid447(array $pages,string $why):void {try{SiteInternalLinkGraph::analyze($pages);}catch(InvalidArgumentException){check447(true,$why);return;}throw new RuntimeException('Accepted invalid input: '.$why);}
$pages=[['url'=>'https://example.com/','links'=>['https://example.com/b'],'is_root'=>true],['url'=>'https://example.com/b','links'=>[]]];
$result=SiteInternalLinkGraph::analyze($pages);
check447($result['result']['edge_count']===1,'edge');
check447($result['result']['depth_from_root']['https://example.com/b']===1,'depth');
check447($result['billable']===false,'billing');
foreach(['true','false',1,0,null,[],new stdClass()] as $bad){$copy=$pages;$copy[0]['is_root']=$bad;invalid447($copy,'root flag '.get_debug_type($bad));}
foreach([['bad'=>'https://example.com/b'],[1=>'https://example.com/b'],['https://example.com/b', 'bad'=>'https://example.com/b']] as $bad){$copy=$pages;$copy[0]['links']=$bad;invalid447($copy,'non-list links');}
$copy=$pages;$copy[0]['is_root']=false;$copy[1]['is_root']=false;
check447(SiteInternalLinkGraph::analyze($copy)['result']['root_url']===null,'explicit no root');
$copy=$pages;$copy[1]['is_root']=true;invalid447($copy,'multiple roots');
echo "PASS v447 graph input contract: $checks assertions\n";
