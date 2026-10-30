<?php
declare(strict_types=1);
$source=file_get_contents(__DIR__.'/../src/Crawl/SafeHttpTransport.php');
foreach(['CURLINFO_PRIMARY_IP','HTTP_PEER_MISMATCH','HTTP_RESPONSE_LIMIT','CURLOPT_FOLLOWLOCATION=>false','CURLOPT_RESOLVE','CURLOPT_NOPROXY'] as $required){
 if(!str_contains($source,$required)){fwrite(STDERR,"Missing safe fetch guard: $required\n");exit(1);}
}
require_once __DIR__.'/../src/Seo/SafePageFetcher.php';
if(!class_exists('AIVisiory\\Seo\\SafePageFetcher'))exit(1);
if(!str_contains(file_get_contents(__DIR__.'/../src/Seo/SafePageFetcher.php'),'HttpInspector'))exit(1);
echo "PASS: safe page fetch guards present (static; no network used)\n";
