<?php
declare(strict_types=1);
require_once __DIR__.'/support/Eight33.php';
$dir=sys_get_temp_dir().'/store-'.bin2hex(random_bytes(7));
if(!mkdir($dir,0700))exit(1);
function storeProbe(string $dir,bool $expect):void{
    $p=proc_open([PHP_BINARY,__DIR__.'/../scripts/check_store_exports.php',$dir],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
    $text=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit=proc_close($p);
    $r=json_decode($text,true,20,JSON_THROW_ON_ERROR);
    if($exit!==($expect?0:1)||$r['provider_verified']!==false||$r['all_consistent_same_project']!==$expect||str_contains($text,'test-only'))throw new RuntimeException('Unexpected export verdict');
}
try{
    storeProbe($dir,false);
    $sets=eight33(7)['reference_after']['schema_review']['exports'];
    foreach($sets as $id=>$set){
        file_put_contents("$dir/$id.manifest.json",json_encode($set['manifest'],JSON_THROW_ON_ERROR));
        file_put_contents("$dir/$id.json",$set['json']);
    }
    storeProbe($dir,true);
    foreach($sets as $id=>$set){
        file_put_contents("$dir/$id.json",$set['json']."\n");
        storeProbe($dir,false);
        file_put_contents("$dir/$id.json",$set['json']);
    }
    $foreign=eight33(8)['reference_after']['schema_review']['exports']['M18'];
    file_put_contents("$dir/M18.manifest.json",json_encode($foreign['manifest'],JSON_THROW_ON_ERROR));
    file_put_contents("$dir/M18.json",$foreign['json']);
    storeProbe($dir,false);
    echo "PASS M11 M18 M22 synthetic exports, missing, integrity, project separation, no provider attestation\n";
}finally{
    foreach(glob("$dir/*.json") as $path)unlink($path);
    rmdir($dir);
}

// A correct digest must not make unrelated columns or ambiguous records admissible.
$denied=0;
$invalid=static function(string $factor,Closure $mutate)use(&$denied):void {
    $sample=eight33(7)['reference_after']['schema_review']['exports'][$factor];
    $m=$sample['manifest'];
    $json=json_decode($sample['json'],true,12,JSON_THROW_ON_ERROR);
    $mutate($m,$json);
    $bytes=json_encode($json,JSON_THROW_ON_ERROR);
    $m['sha256']=hash('sha256',$bytes);
    $m['row_count']=count($json['rows']);
    try{\AIVisiory\Seo\StoreExportPreflight::check($m,$bytes,time());}
    catch(InvalidArgumentException){$denied++;return;}
    throw new RuntimeException('Unexpected private or malformed export accepted '.$factor);
};
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/Seo/StoreExportPreflight.php';
foreach(['M11','M18','M22'] as $kind){
 $invalid($kind,static function(&$m,&$j){$m['captured_at']=$j['captured_at'].="\0";});
 $invalid($kind,static function(&$m,&$j){$j['rows'][0]['customer_email']='example@example.invalid';});
 $invalid($kind,static function(&$m,&$j){$m['operator_name']='unneeded';});
 $invalid($kind,static function(&$m,&$j){$j['phone']='unneeded';});
 $invalid($kind,static function(&$m,&$j){$j['rows'][]=null;});
}
foreach(['M11','M18'] as $kind){
 $invalid($kind,static function(&$m,&$j){$j['rows'][]=['sku'=>'other']+$j['rows'][0];$j['rows'][]=$j['rows'][1];});
 $invalid($kind,static function(&$m,&$j){$j['rows'][]=['sku'=>'other','variant'=>'red','warehouse'=>'a'];});
}
$invalid('M11',static function(&$m,&$j){$j['rows'][]=['price'=>'bad','sku'=>'other']+$j['rows'][0];});
$invalid('M18',static function(&$m,&$j){$j['rows'][]=['status'=>'unknown','sku'=>'other']+$j['rows'][0];});
$invalid('M22',static function(&$m,&$j){$j['rows'][0]['order']='premature';});
$invalid('M22',static function(&$m,&$j){$m['from'].="\0";});
$invalid('M22',static function(&$m,&$j){$j['rows'][1]['at'].="\0";});
echo "PASS $denied malformed or overbroad exports rejected after independent digest checks\n";

// Matching numbers on an aggregate or unrelated node cannot verify a single SKU offer.
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
foreach([
 ['Offer',true],['https://schema.org/Offer',true],[['Offer','http://schema.org/Offer'],true],
 [null,false],['Organization',false],['AggregateOffer',false],[['Offer','https://schema.org/AggregateOffer'],false],
 [['Offer',['Organization']],false],[['Offer',123],false]
] as [$type,$known]){
 $data=eight33(7)['reference_after'];
 $offer=['price'=>'0','priceCurrency'=>'USD','availability'=>'InStock'];
 if($type!==null)$offer['@type']=$type;
 $product=['@type'=>'Product','sku'=>'T1','offers'=>$offer];
 $data['html']='<script type="application/ld+json">'.json_encode($product,JSON_THROW_ON_ERROR).'</script><p>Tea</p>';
 $result=\AIVisiory\ServiceWorkbench\Executor::run('schema',$data,7,'en',['url'=>'https://example.org/page']);
 $checks=array_column($result['checks'],null,'code');
 foreach(['M11','M18','M22'] as $id){
  $measured=$known||$id==='M22';
  $row=$checks[$id];
  if($row['status']!==($measured?'OBSERVED':'NOT_MEASURED')||$row['evidence']['review_errors']!==($measured?0:null)
   ||$row['evidence']['provider_verified']!==false)throw new RuntimeException($id.' unexpected verdict for '.json_encode($type));
 }
}
// The syntax checker also rejects malformed types. Exercise the offer guard independently.
$individualOffer=new ReflectionMethod(\AIVisiory\Seo\SchemaReview::class,'individualOffer');
foreach([null,false,1,['Organization']] as $badType){
 if($individualOffer->invoke(null,['@type'=>['Offer',$badType]]))throw new RuntimeException('Mixed Offer type accepted');
}
echo "PASS single Offer binding for M11 and M18, independent M22 funnel\n";

// Colons and escaped quotes inside a string are not JSON field separators.
$escaped=['url'=>'https://example.org:8443/a:b','note'=>'"status":"first"\\','items'=>[['sku'=>'a:b'],['sku'=>'c:d']]];
$decode=[\AIVisiory\Seo\StoreExportPreflight::class,'decode'];
if($decode(json_encode($escaped,JSON_THROW_ON_ERROR))!==$escaped)throw new RuntimeException('Escaped values rejected');
foreach(['{"rows":[{"status":"A","stat\u0075s":"B"}]}','{"rows":{"0":{"sku":"a"}}}',
         '{"rows":[{"event":"a","event":"a"}]}','{"price":"1","price":"2"}'] as $raw){
 try{$decode($raw);}
 catch(InvalidArgumentException $e){if($e->getMessage()==='ambiguous_fields')continue;throw $e;}
 throw new RuntimeException('Ambiguous shop JSON accepted');
}
echo "PASS escaped values, repeated and escaped field names, numeric object instead of rows\n";

// A feed link may open search results. Visible prices, MPNs and links alone
// cannot establish the single Product/Offer match required by M11.
$url='https://example.org/search/?query=AX7_42';
$source=['factor'=>'M11','project'=>'7','page_url'=>$url,'source'=>'test-only','captured_at'=>gmdate('Y-m-d\TH:i:s\Z',time()-10)];
$item=['sku'=>'AX7_42','price'=>'125.80','currency'=>'UAH','variant'=>'uk:UA'];
$json=json_encode($source+['rows'=>[$item]],JSON_THROW_ON_ERROR);
$manifest=$source+$item+['row_count'=>1,'max_age_seconds'=>86400,'sha256'=>hash('sha256',$json)];
$review=['store'=>true,'feed_sku'=>$item['sku'],'feed_currency'=>'UAH','feed_price'=>'125.80',
 'exports'=>['M11'=>compact('manifest','json')]];
foreach(['ru','uk','en'] as $locale){
 foreach([['','NOT_MEASURED'],['AX7','NOT_MEASURED'],['AX7_42','OBSERVED']] as [$sku,$expected]){
  $html='<main><a href="'.$url.'">AX7</a> 125,80 грн</main>';
  if($sku!==''){
   $product=['@type'=>'Product','mpn'=>'AX7','sku'=>$sku,'offers'=>['@type'=>'Offer','price'=>'125.8','priceCurrency'=>'UAH']];
   $html.='<script type="application/ld+json">'.json_encode($product,JSON_THROW_ON_ERROR).'</script>';
  }
  $report=\AIVisiory\ServiceWorkbench\Executor::run('schema',['html'=>$html,'schema_review'=>$review],7,$locale,['url'=>$url]);
  $checks=array_column($report['checks'],null,'code');
  $e=$checks['M11']['evidence'];
  if($checks['M11']['status']!==$expected||$e['page_bound']!==1||$e['provider_verified']!==false||
     $e['review_errors']!==($expected==='OBSERVED'?0:null)||$checks['M18']['status']!=='NOT_MEASURED'||
     $checks['M22']['status']!=='NOT_MEASURED')throw new RuntimeException("Unexpected search result attribution $locale $sku");
 }
}
echo "PASS M11 search landing, distinct MPN and exact offer in three languages\n";
