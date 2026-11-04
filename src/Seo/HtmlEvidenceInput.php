<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Shared bounded input contract for local HTML analyzers; parsing and evidence rules remain versioned separately. */
final class HtmlEvidenceInput {
 public const VERSION='html-evidence-input-v1';
 public const HTML_MAX_BYTES=1048576;
 public const URL_MAX_BYTES=2048;

 public static function validate(string $html,string $url):void {
  if(!preg_match('//u',$html)||str_contains($html,"\0")||$html===''||preg_match('/^[\p{Z}\s]*$/u',$html)===1||strlen($html)>self::HTML_MAX_BYTES)throw new \InvalidArgumentException('INVALID_HTML');
  if(strlen($url)>self::URL_MAX_BYTES||preg_match('/[\x00-\x1F\x7F]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))throw new \InvalidArgumentException('INVALID_URL');
  $parts=parse_url($url);
  if(!is_array($parts)||!in_array(strtolower((string)($parts['scheme']??'')),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new \InvalidArgumentException('INVALID_URL');
 }
}
