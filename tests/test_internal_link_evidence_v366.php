<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/InternalLinkEvidence.php';
use AIVisiory\Seo\InternalLinkEvidence;
function check366(bool $ok,string $reason):void{if(!$ok)throw new RuntimeException($reason);}
$r=InternalLinkEvidence::inspect('https://example.com/articles/page',[
 ['href'=>'../about','text'=>'About','rel'=>''],['href'=>'/about','text'=>'Read more','rel'=>'nofollow'],
 ['href'=>'https://example.com/about#team','text'=>'','rel'=>''],['href'=>'https://other.com/a','text'=>'Other','rel'=>''],
 ['href'=>'#toc','text'=>'TOC','rel'=>''],['href'=>'mailto:a@example.com','text'=>'Email','rel'=>''],
 ['href'=>'javascript:alert(1)','text'=>'Unsafe','rel'=>''],['href'=>'https://evil.com@other.com','text'=>'Bad','rel'=>'']]);
check366($r['counts']['internal']===3,'internal count');check366($r['unique_internal_targets']===1,'normalized target count');check366($r['repeated_internal_links']===2,'repeats');check366($r['counts']['internal_nofollow']===1,'nofollow');check366($r['counts']['empty_internal_anchor']===1,'empty');check366($r['counts']['generic_internal_anchor']===1,'generic');check366($r['counts']['invalid']===1,'credentials invalid');
check366($r['status']==='HTML_ONLY_TARGETS_NOT_CRAWLED','no crawl claim');
try{InternalLinkEvidence::inspect('file:///tmp/test',[]);throw new RuntimeException('should reject URL');}catch(InvalidArgumentException $e){}
echo "PASS internal link evidence v366\n";
