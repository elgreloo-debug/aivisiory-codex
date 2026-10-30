<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\SiteInternalLinkGraph;
function check(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
$a='https://example.com/a';$b='https://example.com/b';$c='https://example.com/c';$d='https://example.com/d';
$g=SiteInternalLinkGraph::analyze([['url'=>$a,'links'=>[$b],'is_root'=>true],['url'=>$b,'links'=>[$a,$c]],['url'=>$c,'links'=>[]],['url'=>$d,'links'=>[$d]]]);
$r=$g['result'];check($r['component_count']===2,'weak components');check($r['depth_from_root'][$c]===2,'depth');check($r['unreachable_from_root']===[$d],'unreachable');check($r['directed_graph_diagnostics']['strong_component_count']===3,'strong components');check($r['directed_graph_diagnostics']['cyclic_group_count']===2,'cycles');
check(in_array([$a,$b],$r['directed_graph_diagnostics']['cyclic_groups'],true),'two-node cycle');check(in_array([$d],$r['directed_graph_diagnostics']['cyclic_groups'],true),'self loop');
try{AIVisiory\Seo\SiteGraphDiagnostics::analyze(['a'=>['b']]);throw new RuntimeException('missing rejection');}catch(InvalidArgumentException $e){check($e->getMessage()==='INVALID_GRAPH_EDGE','invalid edge');}
echo "PASS site graph diagnostics v401\n";
