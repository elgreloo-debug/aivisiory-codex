<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SiteGraphEvidence.php';
use AIVisiory\Seo\SiteGraphEvidence as G;
$start=hrtime(true);$root='https://example.org/0';$g=['root'=>$root,'observed_at'=>'2026-11-05T12:00:00Z','inventory_complete'=>true,'pages'=>[],'edges'=>[]];
for($i=0;$i<G::MAX_PAGES;$i++){$url='https://example.org/'.$i;$g['pages'][]=['url'=>$url,'content_sha256'=>hash('sha256',$url)];for($j=1;$j<=10;$j++)$g['edges'][]=['from'=>$url,'to'=>'https://example.org/'.(($i+$j)%G::MAX_PAGES)];}
$r=G::analyze($g);$m=$r['metrics'];
if($m!==['provided_pages'=>5000,'unique_edges'=>50000,'reachable_pages'=>5000,'unreachable_pages'=>0,'zero_inlink_pages'=>0,'equal_hash_groups'=>0])throw new RuntimeException('LOAD_TOTALS');
$depth=$r['site_graph_factor_observations']['A18']['evidence']['shortest_depth_by_url'];foreach([0,1,10,11,4999] as $i)if($depth['https://example.org/'.$i]!==intdiv($i+9,10))throw new RuntimeException('LOAD_SHORTEST_PATH');
$report=['status'=>'PASS','pages'=>5000,'edges'=>50000,'duration_ms'=>round((hrtime(true)-$start)/1e6,3),'peak_php_bytes'=>memory_get_peak_usage(true),'scope'=>'Analyzer boundary only. HTTP1MiB input and512KiB stored report limits remain; this is not a5000-page persisted report or production capacity certification.'];
$out=getenv('AIVISIORY_GRAPH_OUT');if($out){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file($out.'/receipt.json')||is_file($out.'/graph-load.json'))throw new RuntimeException('INVALID_OUTPUT');file_put_contents($out.'/graph-load.json',json_encode($report,JSON_PRETTY_PRINT)."\n");}echo json_encode($report)."\n";
