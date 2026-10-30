<?php
declare(strict_types=1);
namespace AIVisiory\Registry;
final class Registry {
 public static function read(string $name):array {
  if(!in_array($name,['routes','services'],true))throw new \InvalidArgumentException('Unknown registry');
  $raw=file_get_contents(__DIR__.'/../../config/'.$name.'.json');
  if($raw===false)throw new \RuntimeException('Registry unreadable');
  return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
 }
 public static function byId(string $name,string $id):array {
  foreach(self::read($name) as $item)if($item['id']===$id)return $item;
  throw new \OutOfBoundsException('Unknown identifier');
 }
}
