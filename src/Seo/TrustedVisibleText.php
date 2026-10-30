<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/HtmlTextEvidence.php';
/** Extract only text visible in the HTML content tree; never accept text from the request. */
final class TrustedVisibleText {
 public static function extract(string $html):string {
  if(strlen($html)>2097152)throw new \InvalidArgumentException('HTML_TOO_LARGE');
  if(!class_exists('DOMDocument'))throw new \RuntimeException('DOM_EXTENSION_REQUIRED');
  $doc=new \DOMDocument();$old=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
  return HtmlTextEvidence::fromDocument($doc)['text'];
 }
}
