<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
require_once __DIR__.'/../../src/PublicUrls.php';
require_once __DIR__.'/../../src/Registry/Registry.php';
use AIVisiory\PublicSite\PublicUrls;
use AIVisiory\Registry\Registry;
$errors=[];
$checks=0;
function requestPublic(string $path):array {
    $http=curl_init('http://127.0.0.1'.$path);
    curl_setopt_array($http,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>6,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'']);
    $raw=curl_exec($http);
    return [curl_getinfo($http,CURLINFO_RESPONSE_CODE),(string)$raw];
}
$urls=PublicUrls::pages(Registry::read('routes'));
if(!$urls||!in_array(PublicUrls::ORIGIN.'/',$urls,true))throw new RuntimeException('Missing homepage');
foreach($urls as $url){
    $path=parse_url($url,PHP_URL_PATH);
    $lang=str_starts_with($path,'/ru/')?'ru':(str_starts_with($path,'/ua/')?'uk':'en');
    $variants=[$path,'/aivisiory'.$path];
    if($lang==='en')array_push($variants,'/en'.$path,'/aivisiory/en'.$path);
    foreach($variants as $variant){
        [$status,$html]=requestPublic($variant);
        $checks++;
        if($status!==200){$errors[]="$variant HTTP $status";continue;}
        $doc=new DOMDocument();
        @$doc->loadHTML($html,LIBXML_NONET);
        $xp=new DOMXPath($doc);
        $canon=$xp->query('//link[@rel="canonical"]');
        if($canon->length!==1||$canon->item(0)->getAttribute('href')!==$url)$errors[]="$variant canonical";
        if($doc->documentElement->getAttribute('lang')!==$lang)$errors[]="$variant language";
        if(!$xp->query('//h1')->length||str_contains($html,'Fatal error'))$errors[]="$variant content";
    }
}
foreach(['/router.php','/aivisiory/router.php','/.env','/aivisiory/.env','/private.json','/aivisiory/private.json'] as $path){
    [$code]=requestPublic($path);
    if($code!==403)$errors[]="$path HTTP $code";
    $checks++;
}
if($errors)throw new RuntimeException(count($errors).' failures: '.implode(', ',array_slice($errors,0,22)));
echo 'PASS Apache '.count($urls)." canonical pages, $checks paths including aliases and protected files\n";
