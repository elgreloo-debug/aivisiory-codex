<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
use AIVisiory\Services\LocalPageAnalyzer;
if(!class_exists('DOMDocument') || !class_exists('DOMXPath')) {echo "SKIP: ext-dom unavailable; positive HTML assertions must run on XAMPP with DOM enabled\n";exit(0);}
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$html='<!doctype html><html><head><title>Real page</title><meta name="description" content="Useful summary"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex,follow"><link rel="canonical" href="https://example.org/canonical"><script type="application/ld+json">{}</script></head><body><h1>Visible heading</h1><img src="a.jpg" alt=""><img src="b.jpg" alt="ok"><a href="/ok">OK</a><a>Missing</a><a href="#">Empty</a><p>Visible words here</p><script>secret words here</script><div hidden>hidden words here</div></body></html>';
$n=0;
foreach(LocalPageAnalyzer::SUPPORTED as $service){
 $input=['url'=>'https://example.org/page','html'=>$html];
 if($service==='search_intent')$input['query']='page';
 if($service==='fix_verification')$input['baseline']=['title'=>'Old title','h1_count'=>0,'description'=>'Useful summary'];
 $result=$gateway->executeLocal($service,$input);
 if($result['service']!==$service || $result['execution_kind']!=='LOCAL_HTML_PROCESSOR')throw new RuntimeException('Wrong service: '.$service);
 if(!is_array($result['metrics']) || !is_array($result['recommendations']))throw new RuntimeException('Missing results: '.$service);
 if($service==='page_seo'){
  foreach(['title'=>'Real page','h1_count'=>1,'image_count'=>2,'images_missing_alt'=>1,'link_count'=>3,'empty_links'=>2,'viewport_present'=>true,'robots_meta'=>'noindex,follow','json_ld_blocks'=>1] as $key=>$value){if(($result['metrics'][$key]??null)!==$value)throw new RuntimeException('Metric '.$key);$n++;}
  $codes=array_column($result['findings'],'code');if(!in_array('NOINDEX_META',$codes,true)||!in_array('EMPTY_LINKS',$codes,true)||!in_array('MISSING_IMAGE_ALT',$codes,true))throw new RuntimeException('Findings');$n++;
 }
 if($service==='search_intent')$input['query']='page';
 if($service==='fix_verification'){
  $cmp=$result['baseline_comparison'];if(($cmp['changed_count']??null)!==2 || ($cmp['fields']['description']['changed']??null)!==false)throw new RuntimeException('Baseline comparison');$n++;
 }
 $n++;
}
echo "PASS $n HTML positive assertions\n";
