<?php
declare(strict_types=1);
namespace AIVisiory\Locale;
final class Translator {
 public const LANGUAGES=['en','uk','ru'];
 public static function valid(string $language):bool{return in_array($language,self::LANGUAGES,true);}
 public static function fromPath(string $path):string { $part=explode('/',trim($path,'/'))[0]??''; return $part==='ua'?'uk':(self::valid($part)?$part:'en'); }
 public static function text(string $language,string $key):string {
  if(!self::valid($language))throw new \InvalidArgumentException('Unsupported locale');
  $dictionary=require __DIR__.'/'.$language.'.php';
  if(!array_key_exists($key,$dictionary))throw new \OutOfBoundsException('Missing translation: '.$key);
  return $dictionary[$key];
 }
 public static function escape(string $text):string{return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
}
