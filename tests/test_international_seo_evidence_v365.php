<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/InternationalSeoEvidence.php';
use AIVisiory\Seo\InternationalSeoEvidence;
function check(bool $b,string $why):void{if(!$b)throw new RuntimeException($why);}
$a=InternationalSeoEvidence::inspect('https://example.com/en/page',['https://example.com/en/page'],[['lang'=>'en','href'=>'https://example.com/en/page'],['lang'=>'uk','href'=>'https://example.com/uk/page']]);
check($a['issues']===[],'valid declarations');check($a['valid_hreflang_count']===2,'count');
$b=InternationalSeoEvidence::inspect('https://example.com/',[],[['lang'=>'en','href'=>'javascript:alert(1)'],['lang'=>'en','href'=>'https://example.com/en'],['lang'=>'en','href'=>'https://example.com/en2']]);
check(in_array('CANONICAL_COUNT',$b['issues'],true),'missing canonical');check(in_array('INVALID_HREFLANG_URL',$b['issues'],true),'bad url');check(in_array('DUPLICATE_HREFLANG_LANGUAGE',$b['issues'],true),'duplicate language');
$c=InternationalSeoEvidence::inspect('https://example.com/', ['/relative'],[['lang'=>'x-default','href'=>'/']]);check($c['x_default_count']===1,'x-default');
echo "PASS international SEO declarations v365\n";
