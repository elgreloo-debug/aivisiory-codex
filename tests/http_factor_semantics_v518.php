<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HttpFactorEvidence.php';
use AIVisiory\Seo\HttpFactorEvidence as H;
function http518(bool $ok,string $why):void{global $cases;if(!$ok)throw new RuntimeException($why);$cases[]=$why;}
$cases=[];$base=['source'=>'HTTP_CAPTURE','responses'=>[['url'=>'https://example.org/old','status'=>301,'headers'=>['Location'=>['/new']]],['url'=>'https://example.org/new','status'=>200,'headers'=>['X-Robots-Tag'=>['googlebot: noindex','nosnippet']],'ttfb_ms'=>80,'duration_ms'=>145]]];
$f=H::fromCapture($base)['factors'];
foreach(['A01'=>['final_status',200],'A26'=>['error_response_count',0],'A08'=>['redirect_hops',1],'A09'=>['repeated_url_in_capture',false],'C04'=>['captured_ttfb_ms',80],'C22'=>['captured_response_duration_ms',145]] as $id=>[$field,$value])http518($f[$id]['evidence'][$field]===$value,$id.' independent expected value');http518($f['A04']['evidence']['potential_restrictions']===['googlebot: noindex','nosnippet'],'A04 exact supplied restrictions');
$b=$base;$b['responses'][1]['url']='https://example.org/unrelated';http518(H::fromCapture($b)['factors']['A08']['status']==='NEEDS_REVIEW','wrong Location target needs review');
$b=$base;$b['responses'][0]['headers']['Location']=['/new','/other'];http518(H::fromCapture($b)['factors']['A08']['evidence']['incomplete_redirect'],'ambiguous Location cannot validate chain');
$b=$base;$b['responses'][0]['headers']=[];http518(H::fromCapture($b)['factors']['A08']['status']==='NEEDS_REVIEW','missing Location needs review');
$b=['source'=>'HTTP_CAPTURE','responses'=>[['url'=>'https://example.org/','status'=>304,'headers'=>[]]]];http518(H::fromCapture($b)['factors']['A08']['evidence']['redirect_hops']===0,'304 is not redirect');
$b=$base;$b['responses'][1]['status']=503;$f=H::fromCapture($b)['factors'];http518($f['A01']['status']==='NEEDS_REVIEW'&&$f['A26']['evidence']['error_response_count']===1,'503 final is not success');
$b=$base;$b['responses'][0]['status']=200;http518(H::fromCapture($b)['factors']['A08']['evidence']['chain_target_mismatch'],'nonredirect cannot lead to another captured hop');
$b=$base;unset($b['responses'][1]['duration_ms'],$b['responses'][1]['ttfb_ms']);$f=H::fromCapture($b)['factors'];http518($f['C04']['status']==='NOT_MEASURED'&&$f['C22']['status']==='NOT_MEASURED','missing timings are not zero');
$b=$base;$b['responses'][0]['url']='https://EXAMPLE.org:443/new';$b['responses'][0]['headers']['Location']='/new';http518(H::fromCapture($b)['factors']['A09']['evidence']['repeated_url_in_capture'],'normalized repeated URL detected');
foreach(['timing','header','credential','control','nan'] as $bad){$b=$base;switch($bad){case 'timing':$b['responses'][1]['duration_ms']=79;break;case 'header':$b['responses'][0]['headers']['Location']=[42];break;case 'credential':$b['responses'][0]['url']='https://user:pass@example.org/old';break;case 'control':$b['responses'][0]['headers']['Location']="/new\r\nInjected: yes";break;case 'nan':$b['responses'][1]['ttfb_ms']=NAN;break;}try{H::fromCapture($b);throw new LogicException('invalid capture accepted '.$bad);}catch(InvalidArgumentException $e){http518(true,'reject '.$bad);}}
file_put_contents(__DIR__.'/../verification/v518/http-factor-semantics.json',json_encode(['scope'=>'Seven supplied HTTP observations,20 independent bounded assertions. No live-source or full factor certification','factors'=>['A01','A04','A08','A09','A26','C04','C22'],'checks'=>$cases],JSON_PRETTY_PRINT));echo 'PASS '.count($cases)." HTTP semantic checks\n";
