<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Menu.php';
require_once __DIR__.'/../src/ServiceWorkbench/Catalog.php';
use AIVisiory\Research\Menu;
use AIVisiory\ServiceWorkbench\Catalog;

function sameSet(array $actual,array $expected,string $name):void {
    sort($actual);sort($expected);
    if($actual!==$expected||count(array_unique($actual))!==count($actual))throw new RuntimeException($name);
}
$root=__DIR__.'/..';
$spec=file_get_contents($root.'/docs/CLIENT_OWNER_REQUIREMENTS_RU.md');
preg_match_all('/\]\(([^)]+)\)/',$spec,$links);
foreach($links[1] as $link){
    [$file,$anchor]=array_pad(explode('#',$link,2),2,null);
    $target=$root.'/docs/'.$file;
    if(!is_file($target))throw new RuntimeException($link);
    if($anchor===null)continue;
    preg_match_all('/^#{1,6} +(.+)$/m',file_get_contents($target),$titles);
    $anchors=array_map(static fn($title)=>str_replace(' ','-',mb_strtolower(trim($title))),$titles[1]);
    if(!in_array($anchor,$anchors,true))throw new RuntimeException('Missing heading: '.$link);
}
$catalog=Catalog::all();
$main=array_filter($catalog,static fn($v)=>!isset($v['parent_id']));
preg_match_all('~service/([a-z0-9_]+)\.json~',file_get_contents($root.'/docs/SERVICE_ACCEPTANCE_RU.md'),$accepted);
sameSet($accepted[1],array_keys($main),'core');
sameSet(array_keys(array_diff_key($catalog,$main)),['keyword_research','seo_copilot','cannibalization','revenue_attribution'],'features');
foreach(['en','ru','uk'] as $lang){
    $groups=Menu::groups($lang);
    sameSet(array_merge(...array_column($groups,1)),array_keys($catalog),'menu');
    sameSet(array_merge(...array_column($groups,2)),range(44,92),'labs');
}
preg_match_all('/^\*\*(\d+)\./m',file_get_contents($root.'/docs/CLIENT_RESEARCH_RU.md'),$labs);
sameSet(array_map('intval',$labs[1]),range(44,92),'research');
preg_match_all('/^\| E(\d+) \|/m',file_get_contents($root.'/docs/CLIENT_EXPANSION_RU.md'),$items);
sameSet(array_map('intval',$items[1]),[...range(13,26),...range(43,72),...range(86,110)],'expansion');
$ids=array_column(json_decode(file_get_contents($root.'/config/factors.json'),true,32,JSON_THROW_ON_ERROR),'ID');
preg_match_all('/\b[A-DF-Z]\d\d\b/',$spec,$named);
if(count(array_unique($ids))!==349||count(array_unique($named[0]))!==31||array_diff($named[0],$ids))throw new RuntimeException('factor references');
echo "PASS catalog references and links, 35 core, 4 nested, 49 labs, 69 requirements, 349 factors\n";
$comparison=file_get_contents($root.'/docs/CLIENT_COMPETITORS_RU.md');
$sections=preg_split('/^### /m',$comparison);
$menu=Menu::groups('ru');
if(count($sections)!==count($menu)+1)throw new RuntimeException('comparison sections');
foreach($menu as $index=>[$title,$keys,$reports]){
    $section=$sections[$index+1];
    if(!str_starts_with($section,$title.' · '))throw new RuntimeException($title);
    preg_match_all('/^- `([^`]+)` — /m',$section,$entries);
    sameSet($entries[1],[...$keys,...array_map(fn($id)=>'#'.$id,$reports)],$title);
}
echo "PASS comparative specification covers all nine menu groups\n";
