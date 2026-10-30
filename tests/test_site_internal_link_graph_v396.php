<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/SiteInternalLinkGraph.php';
use AIVisiory\Seo\SiteInternalLinkGraph as G;
function check396(bool $ok):void{if(!$ok)throw new RuntimeException('ASSERTION_FAILED');}
$r=G::analyze([['url'=>'https://example.org/a','links'=>['https://example.org/b','https://example.org/b','https://external.org/x']],['url'=>'https://example.org/b','links'=>[]],['url'=>'https://example.org/c','links'=>[]]]);
check396($r['result']['edge_count']===1);check396(count($r['result']['zero_incoming_pages'])===2);check396(count($r['result']['zero_outgoing_pages'])===2);
try{G::analyze([['url'=>'https://example.org/a','links'=>[]],['url'=>'https://example.org/a/','links'=>[]]]);throw new RuntimeException('DUPLICATE_ACCEPTED');}catch(InvalidArgumentException $e){check396($e->getMessage()==='DUPLICATE_GRAPH_PAGE');}
try{G::analyze([['url'=>'https://user:pass@example.org/a','links'=>[]],['url'=>'https://example.org/b','links'=>[]]]);throw new RuntimeException('CREDENTIALS_ACCEPTED');}catch(InvalidArgumentException $e){check396($e->getMessage()==='INVALID_GRAPH_URL');}
echo "PASS site internal link graph\n";
