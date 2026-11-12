<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Supplied document only: URL-reference syntax, never target reachability or indexability. */
final class MetadataCanonical {
 public const VERSION='metadata-20261112-url-syntax';
 public static function checks(string $html):array {
  $previous=libxml_use_internal_errors(true);$doc=new \DOMDocument();
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
  $xp=new \DOMXPath($doc);$targets=[];
  foreach($xp->query('//head/link[@rel]') as $node)if(preg_match('/(?:^|[\x20\t\r\n\f])canonical(?:$|[\x20\t\r\n\f])/i',$node->getAttribute('rel')))$targets[]=trim($node->getAttribute('href'));
  $invalid=count(array_filter($targets,static fn(string $v):bool=>!self::valid($v)));
  $common=['factors'=>['A07','A31'],'severity'=>'high','source'=>'USER_SUPPLIED_HTML'];
  return [
   ['code'=>'CANONICAL_CONFLICT','status'=>count(array_unique($targets))>1?'ISSUE':($targets?'PASS':'NOT_MEASURED'),'evidence'=>['count'=>count($targets),'distinct'=>count(array_unique($targets))]]+$common,
   ['code'=>'CANONICAL_TARGET','status'=>!$targets?'NOT_MEASURED':($invalid?'ISSUE':'PASS'),'evidence'=>['invalid_targets'=>$invalid,'scope'=>'syntax_only_no_target_fetch']]+$common
  ];
 }
 private static function valid(string $value):bool {
  // These characters must be percent-encoded, including in relative references.
  // parse_url() alone accepts them; a parsed path is not proof of valid syntax.
  if($value===''||preg_match('/[\p{Z}\s]/u',$value)||preg_match('/[\x00-\x20\x7f\\\\#<>"{}|^`]/',$value)||preg_match('/%(?![a-fA-F0-9]{2})/',$value))return false;
  $parts=parse_url($value);if($parts===false||isset($parts['user'])||isset($parts['pass']))return false;
  if(isset($parts['scheme']))return in_array(strtolower($parts['scheme']),['http','https'],true)&&filter_var($value,FILTER_VALIDATE_URL)!==false;
  if(str_starts_with($value,'//'))return filter_var('https:'.$value,FILTER_VALIDATE_URL)!==false;
  // Root/path/query references resolve against the supplied document URL; no fetch occurs.
  return true;
 }
}
