<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PageSet/PageSetReport.php';require_once __DIR__.'/../src/PageSet/PageSetView.php';
use AIVisiory\PageSet\{PageFeatures as F,PageSetReport as R,PageSetView as V};
use AIVisiory\Audit\DiagnosticReport as D;
$n=0;function ps275(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);$n++;}
function reject275(callable $f,string $label):void{try{$f();}catch(InvalidArgumentException $e){ps275(true,$label);return;}ps275(false,$label);}
$long='Exact meaningful content with enough detail to compare pages safely. Main text must not be confused with the navigation.';
$html=static fn($body,$links='',$chrome='Header')=>'<html lang="en"><head>'.$links.'</head><body><header>'.$chrome.'</header><nav>Shared navigation</nav><main>'.$body.'</main><footer>Footer</footer><script>private-script-marker</script></body></html>';
$tag=static fn($lang,$url)=>'<link rel="alternate" hreflang="'.$lang.'" href="'.$url.'">';
$a='https://example.org/en';$b='https://example.org/de';$links=$tag('en',$a).$tag('de',$b);$pages=[['url_id'=>1,'url'=>$a,'html'=>$html('<p>'.$long.'</p>',$links)],['url_id'=>2,'url'=>$b,'html'=>$html('<p>'.$long.'</p>',$tag('de',$b))]];
$r=R::analyze($pages,7);ps275($r['summary']['duplicate_groups']===1,'real duplicate group');ps275($r['pages'][0]['checks'][1]['status']==='ISSUE','missing return found');ps275($r['pages'][0]['checks'][1]['evidence']['missing_return_urls']===[$b],'missing return evidence');ps275($r['pages'][1]['checks'][1]['status']==='ISSUE'&&$r['pages'][1]['checks'][1]['evidence']['missing_outgoing_to_incoming_urls']===[$a],'target page cannot falsely pass missing reciprocal link');ps275(!str_contains(json_encode($r),$long)&&!str_contains(json_encode($r),'private-script-marker'),'no raw content retention');ps275($r['pages'][0]['checks'][0]['evidence']['content_sha256']===hash('sha256',$long),'fingerprint exists');
foreach($r['recommendations'] as $rec){ps275(!array_diff(D::FIELDS,array_keys($rec)),'23 recommendation fields');ps275($rec['data_source']==='USER_SUPPLIED_PAGE_SET'&&$rec['project_id']===7,'source scope');}
foreach(['en','ru','ua'] as $lang){$view=V::render(['id'=>1,'result'=>$r,'created_at'=>'2026-10-23'],$lang);ps275(str_contains($view,'USER_SUPPLIED_PAGE_SET')&&!str_contains($view,'<link rel="alternate"'),'localized safe view '.$lang);}
$fixed=$pages;$fixed[1]['html']=$html('<p>A different substantial article that adds unique information for the reader and preserves the language variants.</p>',$links,'Different template');$r2=R::analyze($fixed,7);$delta=R::compare($r,$r2);ps275($r2['summary']['duplicate_groups']===0,'changed main text no duplicate');ps275(count($delta['resolved_issues'])===4,'duplicates and both sides of missing return resolved');
$spacing=$pages;$spacing[1]['html']=$html('<p>'.str_replace(' ','  ',$long).'</p>',$links,'Changed header');ps275(R::analyze($spacing,7)['summary']['duplicate_groups']===1,'whitespace and chrome ignored');
$inline=$pages;$inline[1]['html']=$html('<p>'.str_replace('meaningful','<span>meaning</span>ful',$long).'</p>',$links);ps275(R::analyze($inline,7)['summary']['duplicate_groups']===1,'inline boundaries preserve words');
$case=$pages;$case[1]['html']=$html('<p>'.strtoupper($long).'</p>',$links);ps275(R::analyze($case,7)['summary']['duplicate_groups']===0,'case preserved');
$empty=$pages;$empty[1]['html']=$html('<p></p>',$links);$re=R::analyze($empty,7);ps275($re['pages'][0]['checks'][0]['status']==='NOT_MEASURED','insufficient comparable pages not passed');ps275(count(R::compare($r,$re)['resolved_issues'])===2,'loss of content evidence not called duplicate fix');
$out=$fixed;$out[0]['html']=$html($long,$links.$tag('fr','https://external.example/fr'));$ro=R::analyze($out,7);ps275($ro['pages'][0]['checks'][1]['status']==='REVIEW','unseen target review, not broken');ps275($ro['pages'][0]['checks'][1]['evidence']['targets_not_provided']===['https://external.example/fr'],'outside evidence');
$wrong=$fixed;$wrong[1]['html']=$html($long,$tag('de',$b).$tag('fr',$a));ps275(R::analyze($wrong,7)['pages'][0]['checks'][1]['status']==='ISSUE','wrong return language');
$relative=$fixed;$relative[0]['html']=$html($long,$tag('en',$a).$tag('de','/de'));ps275(R::analyze($relative,7)['pages'][0]['checks'][1]['evidence']['invalid_annotations']===1,'fully qualified alternates required');
foreach(['ua','en-UK','zz','en-ZZ','en-419'] as $bad)ps275(F::extract($html($long,$tag($bad,$a)),$a,1)['invalid_annotations']===1,'invalid language/region '.$bad);
foreach(['uk-UA','en-GB','zh-Hant','zh-Hans-US','x-default'] as $good)ps275(count(F::extract($html($long,$tag($good,$a)),$a,1)['annotations'])===1,'supported language '.$good);
ps275(F::extract($html($long,$tag('en-Qaaa',$a)),$a,1)['unvalidated_annotations']===1,'unknown script not silently passed');
$ambiguous='<body><main>'.$long.'</main><main>'.$long.'</main></body>';ps275(F::extract($ambiguous,$a,1)['ambiguous_main'],'ambiguous main disclosed');
reject275(fn()=>R::analyze([$pages[0],$pages[0]],7),'duplicate URL rejected');reject275(fn()=>R::analyze([$pages[0]],7),'single page not compared');reject275(fn()=>F::extract(str_repeat('x',1048577),$a,1),'HTML budget');reject275(fn()=>F::extract('<main>'.str_repeat('<div>',140).'a'.str_repeat('</div>',140).'</main>',$a,1),'depth budget');
$changedScope=$fixed;$changedScope[1]['url_id']=3;ps275(R::compare($r,R::analyze($changedScope,7))['status']==='NOT_COMPARABLE','different selected set no fix claims');
$injection=$fixed;$injection[0]['url']='https://example.org/?x=%3Cscript%3E';$rv=R::analyze($injection,7);ps275(!str_contains(V::render(['id'=>1,'result'=>$rv,'created_at'=>'<script>alert(1)</script>'],'ru'),'<script>'),'view escapes malicious metadata');

$unknown=F::extract($html($long,$tag('en-Qaaa',$a)),$a,1);$uPages=$fixed;$uPages[0]['html']=$html($long,$tag('en-Qaaa',$a));$uPages[1]['html']=$html('Another sufficiently long unique content without annotations.');ps275(R::analyze($uPages,7)['pages'][0]['checks'][1]['status']==='REVIEW','unvalidated self language not called missing');
$xd=$fixed;$xd[0]['html']=$html($long,$links.$tag('x-default',$a));$xd[1]['html']=$html('Another sufficiently long unique content for the localized version.',$tag('de',$b).$tag('x-default',$a));ps275(R::analyze($xd,7)['pages'][0]['checks'][1]['status']==='ISSUE','x-default does not mask missing language return');
$metric=$r['metric_provenance']['duplicate_groups'];ps275($metric['unit']==='count'&&$metric['source']==='USER_SUPPLIED_PAGE_SET'&&isset($metric['period']['start']),'typed metric provenance');

echo "PASS page set v275: $n assertions; static supplied pages only\n";
