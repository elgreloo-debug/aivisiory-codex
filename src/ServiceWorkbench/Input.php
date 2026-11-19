<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Crawl/UrlReference.php';
final class Input {
 public static function text(mixed $v,int $max=500,bool $empty=false):string {if(!is_string($v)||strlen($v)>$max||!preg_match('//u',$v)||str_contains($v,"\0"))throw new \InvalidArgumentException('INVALID_TEXT');$text=preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u','',$v)??'';if(!$empty&&$text==='')throw new \InvalidArgumentException('INVALID_TEXT');return $text;}
 public static function number(mixed $v,float $max=1000000000000):int|float {if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>$max)throw new \InvalidArgumentException('INVALID_METRIC');return $v;}
 public static function integer(mixed $v,int $min=0,int $max=1000000000000):int {if(!is_int($v)||$v<$min||$v>$max)throw new \InvalidArgumentException('INVALID_INTEGER');return $v;}
 public static function rows(mixed $v,int $max=1000,bool $allowEmpty=false):array {if(!is_array($v)||!array_is_list($v)||count($v)>$max||(!$allowEmpty&&!$v))throw new \InvalidArgumentException('INVALID_ROWS');foreach($v as $row)if(!is_array($row)||array_is_list($row))throw new \InvalidArgumentException('INVALID_ROW');return $v;}
 public static function date(mixed $v):string {$s=self::text($v,10);$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$s,new \DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d')!==$s)throw new \InvalidArgumentException('INVALID_DATE');return $s;}
 public static function stamp(mixed $v):string {$s=self::text($v,20);$d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$s,new \DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d\TH:i:s\Z')!==$s)throw new \InvalidArgumentException('INVALID_TIME');return $s;}
 public static function period(array $d):array {$a=self::date($d['start']??null);$b=self::date($d['end']??null);if($a>$b)throw new \InvalidArgumentException('INVALID_PERIOD');return ['start'=>$a,'end'=>$b,'kind'=>'SUPPLIED_DATE_RANGE'];}
 public static function url(mixed $v):string {return \AIVisiory\Crawl\UrlReference::absolute(self::text($v,2048));}
 public static function clean(array $data,int $depth=0):void {if($depth>16)throw new \InvalidArgumentException('INPUT_DEPTH');foreach($data as $k=>$v){if(is_float($v)&&!is_finite($v))throw new \InvalidArgumentException('INVALID_METRIC');if(is_string($k)&&!preg_match('//u',$k))throw new \InvalidArgumentException('INVALID_TEXT');if(is_string($v)&&!preg_match('//u',$v))throw new \InvalidArgumentException($k==='html'?'INVALID_HTML':'INVALID_TEXT');if(is_string($k)&&in_array(strtolower(trim($k)),['password','api_key','access_token','refresh_token','authorization','cookie','client_secret','private_key'],true))throw new \InvalidArgumentException('SECRET_FIELD_NOT_ALLOWED');if(is_array($v))self::clean($v,$depth+1);elseif(!is_scalar($v)&&$v!==null)throw new \InvalidArgumentException('INVALID_VALUE');}}
 public static function key(string $s):string {return mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u',' ',$s)??''),'UTF-8');}
}
