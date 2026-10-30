<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\ComparisonUrl as U;
use AIVisiory\Seo\SiteInternalLinkGraph as G;
function eq398($actual,$expected):void {if($actual!==$expected)throw new RuntimeException('MISMATCH '.var_export($actual,true).' expected '.var_export($expected,true));}
eq398(U::key('HTTPS://EXAMPLE.COM:443/a/./b/../c#section'),'https://example.com/a/c');
eq398(U::key('http://EXAMPLE.COM:80'),'http://example.com/');
eq398(U::key('https://example.com/a?x=1#f'),'https://example.com/a?x=1');
eq398(U::key('https://example.com/a?x=2'),'https://example.com/a?x=2');
foreach(['ftp://example.com/','https://user:pass@example.com/','https://example.com/a b'] as $bad){try{U::key($bad);throw new RuntimeException('ACCEPTED_BAD_URL');}catch(InvalidArgumentException $e){}}
$graph=G::analyze([['url'=>'https://example.com/a','links'=>['https://EXAMPLE.com:443/b#section','https://example.com/b','https://example.com/outside']],['url'=>'https://example.com/b','links'=>['https://example.com/a#top']]]);
eq398($graph['result']['edge_count'],2);eq398($graph['result']['incoming_links']['https://example.com/a'],1);eq398($graph['result']['incoming_links']['https://example.com/b'],1);
try{G::analyze([['url'=>'https://example.com/','links'=>[]],['url'=>'https://EXAMPLE.COM:443/#fragment','links'=>[]]]);throw new RuntimeException('DUPLICATE_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "PASS comparison URL and graph complex fixtures\n";
