<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;
require_once __DIR__.'/RecommendationEngine.php';
/** Maps observed HTML signals to reviewable actions; never claims live rankings or crawl status. */
final class HtmlRecommendationBridge {
 public static function fromSignals(array $signals,int $projectId,int $pageId,string $observedAt):array {
  if($projectId<1||$pageId<1||!preg_match('/^\d{4}-\d{2}-\d{2}T/',$observedAt))throw new \InvalidArgumentException('Invalid provenance');
  if(($signals['source']??null)!=='HTML_ONLY')throw new \InvalidArgumentException('HTML_ONLY signals required');
  $on=$signals['on_page']??[];$images=$signals['images']??[];$content=$signals['content_structure']??[];
  $rules=[
   ['missing_title','high','No title element','title_count',0,'eq','Add a unique descriptive HTML title.','Confirm the rendered head contains a meaningful title.'],
   ['duplicate_title','medium','Multiple title elements','title_count',1,'gt','Keep one intentional title element in the document head.','Inspect the final HTML head.'],
   ['empty_title','high','Empty title element','empty_title_count',0,'gt','Provide descriptive text for the empty title element.','Check the title text in HTML.'],
   ['missing_description','medium','Missing meta description','meta_description_count',0,'eq','Write a useful summary for search snippets; Google may choose another snippet.','Inspect meta description in the head.'],
   ['empty_description','medium','Empty meta description','empty_meta_description_count',0,'gt','Write a useful non-empty summary when a meta description is intentionally provided.','Inspect the meta description content attribute.'],
   ['empty_h1','medium','Empty H1 heading','empty_h1_count',0,'gt','Provide meaningful text for empty primary headings.','Inspect H1 text in the rendered page.'],
   ['missing_h1','medium','No H1 heading','h1_count',0,'eq','Add a clear primary heading appropriate to the page.','Check the document heading hierarchy.'],
   ['multiple_h1','low','Multiple H1 headings','h1_count',1,'gt','Review heading hierarchy and ensure primary topic is clear; multiple H1 elements are not automatically a ranking defect.','Review headings for clarity.'],
  ];
  $out=[];
  $emit=static function(string $code,string $severity,string $title,string $path,int $value,string $action,string $verify)use(&$out,$projectId,$pageId,$observedAt):void {
   $out[]=RecommendationEngine::create(['id'=>'html-'.$pageId.'-'.$code,'project_id'=>$projectId,'page_id'=>$pageId,'check_id'=>$code,'severity'=>$severity,'title'=>$title,'problem'=>$title.' (observed: '.$value.')','why'=>'HTML structure or accessibility should be reviewed; no ranking impact has been established.','action'=>$action,'verification'=>$verify,'effort'=>'low','evidence'=>[['type'=>'FACT','source'=>'HTML_ONLY:'.$path,'observed_at'=>$observedAt,'value'=>$value]]]);
  };
  foreach($rules as [$code,$severity,$title,$key,$threshold,$operator,$action,$verify]){
   if(!array_key_exists($key,$on)||!is_int($on[$key])||$on[$key]<0)continue;
   $v=$on[$key];if(($operator==='eq'&&$v===$threshold)||($operator==='gt'&&$v>$threshold))$emit($code,$severity,$title,'on_page.'.$key,$v,$action,$verify);
  }
  if(isset($images['missing_alt_attribute'])&&is_int($images['missing_alt_attribute'])&&$images['missing_alt_attribute']>0)$emit('image_alt_missing','medium','Images missing alt attributes','images.missing_alt_attribute',$images['missing_alt_attribute'],'Provide meaningful alternative text for informative images; use empty alt for decorative images.','Inspect image purpose and alt attributes.');
  $anchors=$content['anchors']??[];
  if(isset($anchors['empty_text'])&&is_int($anchors['empty_text'])&&$anchors['empty_text']>0)$emit('empty_link_text','high','Links without accessible text','content_structure.anchors.empty_text',$anchors['empty_text'],'Give links an accessible name using visible text or suitable accessibility attributes.','Inspect link accessible names in the rendered page.');
  if(isset($anchors['generic_text'])&&is_int($anchors['generic_text'])&&$anchors['generic_text']>0)$emit('generic_link_text','low','Generic link anchor text','content_structure.anchors.generic_text',$anchors['generic_text'],'Use descriptive link text when context does not clarify destination.','Review link labels in page context.');
  // Only flag confirmed structural observations; a skipped heading level is a review cue, not a ranking penalty.
  $jumps=$content['heading_level_jumps']??null;
  if(is_array($jumps)&&count($jumps)>0)$emit('heading_level_jump','low','Skipped heading levels','content_structure.heading_level_jumps',count($jumps),'Review the heading outline for a logical hierarchy; skipping a level is not automatically an SEO penalty.','Inspect heading sequence in the rendered document.');
  $internal=$signals['internal_linking']??[];
  if(is_array($internal)){
   foreach(['internal_nofollow_links'=>['internal_nofollow','medium','Internal links marked nofollow','Review whether nofollow is intentional for internal navigation.','Inspect rel attributes on internal links.'], 'repeated_raw_internal_hrefs'=>['repeated_internal_links','low','Repeated internal links','Review repeated links in page context; repetition can be intentional.','Inspect unique destinations and their page context.']] as $field=>$rule){
    $value=$internal[$field]??null;
    if(is_int($value)&&$value>0)$emit($rule[0],$rule[1],$rule[2],'internal_linking.'.$field,$value,$rule[3],$rule[4]);
   }
  }
  return RecommendationEngine::prioritize($out);
 }
}
