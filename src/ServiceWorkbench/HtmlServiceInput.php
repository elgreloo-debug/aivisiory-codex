<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Input.php';

/** Strict supplied-HTML envelope for metadata/content; capture schemas remain authoritative. */
final class HtmlServiceInput {
 public const MAX_MARKUP_DELIMITERS=10000;
 public const VERSION='html-input-20261106-v2';
 /** Bind supplied markup before replay lookup as well as direct execution. */
 public static function bindUrl(string $service,array $data,string $selected):void {
  if(!array_key_exists('html',$data)||!array_key_exists('url',$data))return;
  $url=Input::url($selected);
  if($service==='page_seo'&&!empty($data['http_evidence'])&&$data['url']!==$url)
   throw new \InvalidArgumentException('HTTP_CAPTURE_URL_MISMATCH');
  if(Input::url($data['url'])!==$url)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
 }
 public static function validate(array $data):void {
  if($data===[])return;
  if(array_diff(array_keys($data),['html','url','http_evidence','crawl_evidence','_input_origin']))throw new \InvalidArgumentException('INVALID_HTML_INPUT');
  if(!array_key_exists('html',$data)||!is_string($data['html']))throw new \InvalidArgumentException('INVALID_HTML');
  foreach(['http_evidence','crawl_evidence'] as $key)if(array_key_exists($key,$data)&&!is_array($data[$key]))throw new \InvalidArgumentException('INVALID_HTML_INPUT');
  if(array_key_exists('_input_origin',$data)&&$data['_input_origin']!=='USER_IMPORTED')throw new \InvalidArgumentException('INVALID_HTML_INPUT');
  if(array_key_exists('url',$data))try{Input::url($data['url']);}catch(\InvalidArgumentException){throw new \InvalidArgumentException('INVALID_HTML_INPUT');}
  self::noNull($data);
  $delimiters=substr_count($data['html'],'<');
  if($delimiters<=128)return;
  // Templates may include many short hydration markers alongside a small DOM.
  // Keep an absolute pre-parse bound and never discount comment-like text in scripts.
  if($delimiters>2*self::MAX_MARKUP_DELIMITERS)throw new \InvalidArgumentException('HTML_COMPLEXITY_LIMIT');
  $old=libxml_use_internal_errors(true);
  $doc=new \DOMDocument();
  try{
   $doc->loadHTML('<?xml encoding="UTF-8">'.$data['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
   foreach(libxml_get_errors() as $error){
    if(preg_match('/excessive depth|resource limit|huge text node/i',$error->message))
     throw new \InvalidArgumentException('HTML_COMPLEXITY_LIMIT');
   }
   if($delimiters>self::MAX_MARKUP_DELIMITERS){
    $markers=0;
    foreach((new \DOMXPath($doc))->query('//comment()') as $node){
     $value=$node->nodeValue;
     if(strlen($value)<=16&&!str_contains($value,'<'))$markers++;
    }
    if($markers>self::MAX_MARKUP_DELIMITERS||$delimiters-$markers>self::MAX_MARKUP_DELIMITERS)
     throw new \InvalidArgumentException('HTML_COMPLEXITY_LIMIT');
   }
  }finally{
   libxml_clear_errors();
   libxml_use_internal_errors($old);
  }
 }
 private static function noNull(array $data):void {
  foreach($data as $value){if($value===null)throw new \InvalidArgumentException('INVALID_HTML_INPUT');if(is_array($value))self::noNull($value);}
 }
}
