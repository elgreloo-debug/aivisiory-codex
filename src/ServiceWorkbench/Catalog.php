<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
final class Catalog {
 public static function all():array {$r=json_decode((string)file_get_contents(__DIR__.'/../../config/services.json'),true,32,JSON_THROW_ON_ERROR);$out=[];foreach($r as $v){$out[$v['id']]=$v;foreach($v['features']??[] as $f)$out[$f['id']]=$f+['parent_id'=>$v['id']];}return $out;}
 public static function get(string $id):array {return self::all()[$id]??throw new \InvalidArgumentException('UNKNOWN_SERVICE');}
}
