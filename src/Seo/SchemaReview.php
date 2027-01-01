<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Audit\SchemaAudit;
use AIVisiory\Crawl\UrlReference;
require_once __DIR__.'/../Crawl/UrlReference.php';
require_once __DIR__.'/StoreJourney.php';

require_once __DIR__.'/StoreReferences.php';
require_once __DIR__.'/SchemaValues.php';
final class SchemaReview {
 public const VERSION='schema-review-20270101-offers';
 public const EXTRA=[
  'Service'=>['name','provider'],'WebPage'=>['name','url'],'CollectionPage'=>['name','url'],
  'ItemList'=>['itemListElement'],'ProductGroup'=>['name','hasVariant','variesBy'],
  'Review'=>['author','reviewBody'],'ContactPoint'=>['contactType','telephone'],
  'Person'=>['name'],'Brand'=>['name'],'ImageObject'=>['contentUrl']
 ];
 private static function text(mixed $v):string {
  return is_string($v)?mb_strtolower(trim(preg_replace('/[\s\p{Z}]+/u',' ',$v)),'UTF-8'):'';
 }
 private static function listOf(mixed $v):array {
  return is_array($v)&&array_is_list($v)?$v:[$v];
 }
 private static function url(mixed $v):bool {
  return is_string($v)&&preg_match('~^https?://~i',$v)&&filter_var($v,FILTER_VALIDATE_URL);
 }
 private static function field(string $key,mixed $v):bool {
  return match($key){
   'url','contentUrl'=>self::url($v),
   'author','provider'=>self::text($v)!==''||self::text($v['name']??null)!==''||self::url($v['@id']??null),
   'itemListElement','hasVariant'=>is_array($v)&&$v!==[]&&self::every($v,fn($e)=>is_array($e)&&
     (self::text($e['name']??null)!==''||self::url($e['@id']??null)||self::url($e['item']??null))),
   'variesBy'=>self::every($v,fn($e)=>self::text($e)!==''),
   default=>self::text($v)!==''
  };
 }
 private static function every(mixed $items,callable $test):bool {
  $items=self::listOf($items);
  foreach($items as $item)if(!$test($item))return false;
  return $items!==[];
 }
 private static function validate(mixed $r):void {
  $reject=static function(){throw new \InvalidArgumentException('INVALID_SERVICE_INPUT');};
  if(!is_array($r)||array_is_list($r))$reject();
  foreach($r as $key=>$v){
   if($key==='expected_types'){
    if(!is_array($v)||!array_is_list($v)||!$v||count($v)>10)$reject();
    foreach($v as $t)if(!is_string($t)||!isset(self::EXTRA[$t]))$reject();
    if(count(array_unique($v))!==count($v))$reject();
   }elseif(in_array($key,['seller_pages','compatibility','exports'],true)){
    if(!is_array($v)||!$v)$reject();
   }elseif($key==='journeys'){
    StoreJourney::validate($r);
   }elseif($key==='store'){
    if($v!==true)$reject();
   }elseif($key==='funnel'){
    if(!is_array($v)||!array_is_list($v)||count($v)!==4)$reject();
    foreach($v as $n)if(!is_int($n)||$n<0||$n>1000000000)$reject();
   }elseif(in_array($key,['registration','quote','lead','category','facet_canonical','catalog','checkout','feed_sku','feed_currency','feed_price','stock_sku','stock_status'],true)){
    if(!is_string($v)||self::text($v)===''||strlen($v)>512)$reject();
    if(in_array($key,['facet_canonical','catalog','checkout'],true)&&!self::url($v))$reject();
   }else $reject();
  }
  if(!isset($r['store'])&&array_diff(array_keys($r),['expected_types']))$reject();
  foreach([['feed_sku','feed_currency','feed_price'],['stock_sku','stock_status']] as $keys)
   if(array_intersect($keys,array_keys($r))&&array_diff($keys,array_keys($r)))$reject();
  if(isset($r['feed_sku'])&&(!preg_match('/^[A-Z]{3}$/D',$r['feed_currency'])||!self::price($r['feed_price'])))$reject();
  if(isset($r['stock_sku'])&&!self::available($r['stock_status']))$reject();
 }
 public static function apply(array &$out,array $canonical,array $data,string $lang,string $url,int $project):void {
  if(array_key_exists('schema_review',$data))self::validate($data['schema_review']);
  $r=$data['schema_review']??[];
  $doc=new \DOMDocument();
  $prior=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$data['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
  finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
  $xp=new \DOMXPath($doc);
  $groups=[];
  $checks=SchemaAudit::run($xp,$groups)['checks'];
  $syntax=array_shift($checks);
  $valid=$syntax['status']==='PASS';
  foreach(iterator_to_array($xp->query('//script|//style|//template|//noscript|//*[@hidden or @aria-hidden="true"]')) as $n)$n->parentNode?->removeChild($n);
  $body=self::text(implode(' ',array_map(fn($n)=>$n->textContent,iterator_to_array($xp->query('//body//text()')))));
  $texts=PageElements::texts($lang);
  $exports=isset($r['exports'])?StoreReferences::exports($r['exports'],$r,$project,$url):[];
  $emit=static function($id,?int $errors,int $count,array $more=[])use(&$out,$canonical,$texts,$data,$r,$exports){
   $more+=($exports[$id]??[]);
   $factor=$canonical[$id];
   $hasLog=($more['journey_records']??0)>0;
   if($hasLog){
    $errors+=array_sum($more)-$more['journey_records'];
   }
   $factor['source']=$hasLog||isset($more['reference_rows'])||in_array($id,['M11','M18','M22'],true)&&$errors!==null?'USER_IMPORTED_DATA':'HTML_ONLY';
   $factor['status']=$errors===null?'NOT_MEASURED':($errors?'NEEDS_REVIEW':'OBSERVED');
   $factor['evidence']=['measurement_version'=>PageElements::VERSION,'review_version'=>self::VERSION,
    'html_sha256'=>hash('sha256',$data['html']),'review_sha256'=>hash('sha256',json_encode($r,JSON_THROW_ON_ERROR)),
    'checked_items'=>$count,'review_errors'=>$errors]+$more;
   $factor['limitation']=$texts[str_starts_with($id,'M')?'store_limit':'schema_limit'];
   $factor['recommendation']['type']=$errors===null?'COLLECT_EVIDENCE':($errors?'REVIEW':'MONITOR');
   $factor['recommendation']['text']=$texts[$id];
   $factor['recommendation']['verification_method']=$texts[$id];
   $out[$id]=$factor;
  };
  $extra=array_intersect_key($groups,self::EXTRA);
  $absent=array_diff($r['expected_types']??[],array_keys($extra));
  $fields=[];$issues=count($absent);$seen=0;
  foreach($extra as $type=>$nodes)foreach($nodes as $node){
   $seen++;
   foreach(self::EXTRA[$type] as $key)if(!self::field($key,$node[$key]??null)){
    $issues++;$fields[$type.'.'.$key]=true;
   }
  }
  $unknown=array_diff_key($groups,self::EXTRA,SchemaAudit::PROFILES);
  $emit('L15',$valid&&($seen||$absent)?$issues:null,$seen,[
   'absent_types'=>implode(', ',$absent),'unprofiled_types'=>count($unknown),'missing_advisory_fields'=>implode(', ',array_keys($fields))]);
  $bad=count(array_filter($checks,fn($c)=>$c['status']==='ISSUE'));
  $miss=0;$compared=0;
  $known=array_intersect_key($groups,self::EXTRA+SchemaAudit::PROFILES);
  $budget=8000000;$partial=false;
  foreach($known as $nodes)foreach($nodes as $node){
   $label=self::text($node['headline']??$node['name']??$node['title']??null);
   if($label===''||$body==='')continue;
   if(($budget-=strlen($body))<0){$partial=true;break 2;}
   $compared++;
   if(strlen($label)>512){$partial=true;continue;}
   if(!preg_match('~(?<![\pL\pN])'.preg_quote($label,'~').'(?![\pL\pN])~u',$body))$miss++;
  }
  $errors=$bad+$issues+$miss;
  $syntaxBad=$syntax['status']==='ISSUE';
  $count=$valid&&$known&&($errors||(!$partial&&$compared))?$errors:null;
  if($syntaxBad&&!$syntax['evidence']['bounded_limit_reached'])
   $count=$syntax['evidence']['invalid_blocks']+$syntax['evidence']['invalid_type_values'];
  $emit('A24',$count,$compared,[
   'invalid_blocks'=>$syntax['evidence']['invalid_blocks'],'invalid_type_values'=>$syntax['evidence']['invalid_type_values'],
   'bad_profiles'=>$bad,'label_conflicts'=>$miss,'unprofiled_types'=>count($unknown)]);
  SchemaValues::review($groups,$syntax,$checks,static function($id,$errors,$count,$more=[])use(&$out,$emit){
   $emit($id,$errors,$count,$more+($out[$id]['evidence']??[]));
  });
  if(isset($r["store"])||isset($groups["Product"])||isset($groups["ProductGroup"])||isset($groups["Offer"]))self::store($xp,$valid?$groups:[],$body,$r,$emit,$url);
 }
 private static function price(mixed $p):bool {
  return StoreExportPreflight::amount($p)!==null;
 }
 private static function available(mixed $s):bool {
  return is_string($s)&&preg_match('~^(?:https?://schema\.org/)?(?:InStock|OutOfStock|PreOrder|BackOrder|Discontinued|InStoreOnly|LimitedAvailability|OnlineOnly|PreSale|SoldOut|Reserved|MadeToOrder)$~D',$s);
 }
 private static function individualOffer(mixed $node):bool {
  if(!is_array($node)||!isset($node['@type']))return false;
  $offer=false;
  foreach(self::listOf($node['@type']) as $type){
   if(!is_string($type))return false;
   $name=preg_replace('~^https?://schema\.org/~','',$type);
   if($name==='AggregateOffer')return false;
   if($name==='Offer')$offer=true;
  }
  return $offer;
 }
 // Match the rendered destination, including query and fragment. Never fetch it.
 private static function destination(string $raw,?string $base=null):?string {
  $ref=trim($raw);
  if($ref==='')return null;
  try{
   $target=$base===null?UrlReference::absolute($ref):UrlReference::resolve($base,$ref);
   $hash=strpos($ref,'#');
   return $target.($hash===false?'':substr($ref,$hash));
  }catch(\InvalidArgumentException){return null;}
 }
 private static function store(\DOMXPath $xp,array $groups,string $body,array $r,callable $emit,string $url):void {
  $products=$groups['Product']??[];
  $n=count($products);
  $title=self::text($xp->evaluate('string(//title)'));
  $h1=self::text($xp->evaluate('string(//h1)'));
  $unique=$xp->evaluate('count(//title)=1 and count(//h1)=1');
  $images=[];$links=[];
  $baseTag=$xp->query('//base[@href]')->item(0);
  $baseRef=$baseTag?trim($baseTag->getAttribute('href')):'';
  $base=$baseRef===''?$url:self::destination($baseRef,$url);
  foreach($xp->query('//img[@src and @alt]') as $img){
   if(self::text($img->getAttribute('alt'))==='')continue;
   $src=self::destination($img->getAttribute('src'),$base);
   if($src!==null)$images[$src]=true;
  }
  foreach($xp->query('//a[@href]') as $a){
   if(self::text($a->textContent)==='')continue;
   $href=self::destination($a->getAttribute('href'),$base);
   if($href!==null)$links[$href]=true;
  }
  $match=fn($s)=>self::text($s)!==''&&str_contains($body,self::text($s));
  $bad=array_fill(1,22,0);$offers=[];$skus=[];
  // Cap repeated text searches independently of the overall HTML size limit.
  $bounded=$n<=100&&$n*(strlen($title)+strlen($h1)+strlen($body))<=8000000;
  foreach($products as $p){
   $sku=$p['sku']??null;
   if(is_string($sku))$skus[$sku][]=$p;
   $name=self::text($p['name']??null);
   if($bounded){
    if(!$unique||$name===''||!str_contains($title,$name)||!str_contains($h1,$name))$bad[1]++;
    if(!$match($p['description']??null)||self::text($p['description']??null)===$name)$bad[2]++;
   }
   if(!self::every($p['additionalProperty']??null,fn($a)=>self::text($a['name']??null)!==''&&
    (self::text($a['value']??null)!==''||is_numeric($a['value']??null))))$bad[3]++;
   if(!self::every($p['image']??null,static function($i)use($images){
    $src=is_array($i)?($i['contentUrl']??$i['url']??null):$i;
    return self::url($src)&&isset($images[self::destination($src)]);
   }))$bad[6]++;
   if(!self::every($p['review']??null,fn($a)=>self::field('author',$a['author']??null)&&self::text($a['reviewBody']??null)!==''))$bad[7]++;
   if(!self::every($p['isAccessoryOrSparePartFor']??null,fn($a)=>self::text($a['sku']??null)!==''&&$a['sku']!==$sku))$bad[19]++;
  }
  $containers=$products?:[["offers"=>$groups["Offer"]??[]]];
  foreach($containers as $p){
   $rows=self::listOf($p["offers"]??null);
   foreach($rows as $o){
    $offers[]=$o;
    if(!self::available($o['availability']??null))$bad[4]++;
    if(!self::price($o['price']??null)||!is_string($o['priceCurrency']??null)||!preg_match('/^[A-Z]{3}$/D',$o['priceCurrency']))$bad[5]++;
    if(!self::every($o['shippingDetails']??null,fn($s)=>self::text($s['shippingDestination']['addressCountry']??null)!==''
     &&self::price($s['shippingRate']['value']??null)&&self::text($s['shippingRate']['currency']??null)!==''&&$s['shippingRate']['currency']===($o['priceCurrency']??null)))$bad[15]++;
    if(!self::url($o['hasMerchantReturnPolicy']['merchantReturnLink']??null)||!self::url($o['warranty']['url']??null))$bad[16]++;
   }
  }
  foreach([1,2,3,4,5,6,7,15,16,19] as $i){
   $count=in_array($i,[4,5,15,16],true)?count($offers):$n;
   $known=$count&&(!in_array($i,[1,2],true)||($bounded&&$body!==''&&$n===1));
   $more=[];
   if($i===19&&isset($r['compatibility'])){
    $more=StoreReferences::models($r['compatibility'],$products);
    $bad[$i]+=$more['model_conflicts'];
    if($more['unknown_pairs']&&!$bad[$i])$known=false;
   }
   $emit(sprintf('M%02d',$i),$known?$bad[$i]:null,$known?$count:0,$more);
  }
  $categories=$groups['ItemList']??[];
  $items=$categories[0]['itemListElement']??[];
  $ok=$unique&&isset($r['category'])&&str_contains($title,self::text($r['category']))&&str_contains($h1,self::text($r['category']))
   &&self::every($items,fn($i)=>self::url($i['item']??null)&&isset($links[self::destination($i['item'])]));
  $emit('M08',isset($r['category'])&&count($categories)===1?(int)!$ok:null,count($categories));
  $canon=$xp->query('//head/link[translate(normalize-space(@rel),"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]');
  $emit('M09',isset($r['facet_canonical'])?(int)!($canon->length===1&&$canon->item(0)->getAttribute('href')===$r['facet_canonical']):null,$canon->length);
  $sets=$groups['ProductGroup']??[];
  foreach($sets as $group){
   $variants=self::listOf($group['hasVariant']??null);
   $codes=[];
   foreach($variants as $v)if(self::text($v['sku']??null)!=='')$codes[trim($v['sku'])]=true;
   if(count($variants)<2||count($variants)!==count($codes)||!self::field('variesBy',$group['variesBy']??null))$bad[10]++;
  }
  $emit('M10',$sets?$bad[10]:null,count($sets));
  foreach(['feed'=>'M11','stock'=>'M18'] as $prefix=>$id){
   $rows=$skus[$r[$prefix.'_sku']??'']??[];
   $list=self::listOf($rows[0]['offers']??null);
   $o=$list[0]??null;
   $known=isset($r[$prefix.'_sku'])&&count($rows)===1&&count($list)===1&&self::individualOffer($o);
   $details=[];
   if($known){
    $details['offer_sku_conflicts']=(int)(array_key_exists('sku',$o)&&$o['sku']!==$r[$prefix.'_sku']);
    if($prefix==='feed'){
     $details['currency_conflicts']=(int)(($o['priceCurrency']??null)!==$r['feed_currency']);
     $details['price_conflicts']=(int)(StoreExportPreflight::amount($o['price']??null)!==StoreExportPreflight::amount($r['feed_price']));
    }else{
     $details['availability_conflicts']=(int)(!self::available($o['availability']??null)||basename($o['availability'])!==basename($r['stock_status']));
    }
   }
   $emit($id,$known?(int)(array_sum($details)>0):null,$known?1:0,$details);
  }
  foreach(['registration'=>'M12','quote'=>'M13','lead'=>'M14'] as $key=>$id){
   $forms=[];
   foreach($xp->query('//form[@id]') as $form)if($form->getAttribute('id')===($r[$key]??null))$forms[]=$form;
   $ok=count($forms)===1&&StoreJourney::controls($xp,$forms[0]);
   $emit($id,isset($r[$key])?(int)!$ok:null,count($forms),StoreJourney::compare($key,$r,$skus));
  }
  $orgs=$groups['Organization']??[];
  $orgBound=count($orgs)*strlen($body)<=4000000;
  if($orgBound)foreach($orgs as $org)if(!$match($org['name']??null)||!filter_var(is_string($org['email']??null)?$org['email']:'',FILTER_VALIDATE_EMAIL)||!$match($org['email']))$bad[17]++;
  $seller=isset($r['seller_pages'])?StoreReferences::sellers($r['seller_pages'],$orgs,$url):[];
  $known=$orgBound&&$orgs&&(!$seller||count($orgs)===1);
  $emit('M17',$known?$bad[17]+($seller['seller_conflicts']??0):null,count($orgs),$seller);
  foreach(['catalog'=>'M20','checkout'=>'M21'] as $key=>$id)
   $emit($id,isset($r[$key])?(int)!isset($links[self::destination($r[$key])]):null,count($links),StoreJourney::compare($key,$r,$skus));
  $flow=$r['funnel']??null;$losses=[];
  if($flow)for($i=1;$i<4;$i++){
   if($flow[$i]>$flow[$i-1])$bad[22]++;
   $losses[['cart_loss','checkout_loss','order_loss'][$i-1]]=$flow[$i-1]-$flow[$i];
  }
  if($flow)$losses+=array_combine(['funnel_views','funnel_carts','funnel_checkouts','funnel_purchases'],$flow);
  $emit('M22',$flow&&($flow[0]||$bad[22])?$bad[22]:null,$flow?4:0,$bad[22]?[]:$losses);
 }
}
