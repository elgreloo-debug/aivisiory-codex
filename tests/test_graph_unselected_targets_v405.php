<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\SiteInternalLinkGraph;
$pages=[
 ['url'=>'https://example.com/','is_root'=>true,'links'=>['https://example.com/about','https://example.com/missing','https://example.com/missing#part','https://external.test/']],
 ['url'=>'https://example.com/about','links'=>['https://example.com/']],
];
$r=SiteInternalLinkGraph::analyze($pages)['result'];
if($r['edge_count']!==2)throw new RuntimeException('Edges miscounted');
if(($r['unselected_same_origin_targets']['https://example.com/']??null)!==['https://example.com/missing'])throw new RuntimeException('Out-of-sample deduplication failed');
if(($r['external_targets']['https://example.com/']??null)!==['https://external.test/'])throw new RuntimeException('External classification failed');
if($r['depth_from_root']['https://example.com/about']!==1)throw new RuntimeException('Depth regression');
echo "PASS graph unselected targets v405\n";
