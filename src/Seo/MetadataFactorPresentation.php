<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
final class MetadataFactorPresentation {
 public static function dictionary(string $lang):array {
  $lang=$lang==='ua'?'uk':$lang;if(!in_array($lang,['en','ru','uk'],true))$lang='en';
  static $data=null;$data??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/metadata_display_20261103.json'),true,512,JSON_THROW_ON_ERROR);
  $out=[];foreach($data as $group=>$rows)foreach($rows as $key=>$translations)$out[$group][$key]=$translations[$lang];return $out;
 }
 public static function key(string $id,string $status,array $evidence):string {
  if($status==='NOT_MEASURED')return 'collect';
  if($status==='OBSERVED')return 'verify';
  if($status!=='NEEDS_REVIEW')return 'review';
  foreach(['B01'=>['title_count','empty_title_count','title'],'B02'=>['description_count','empty_description_count','description']] as $factor=>[$count,$empty,$prefix])if($id===$factor){
   if(($evidence[$count]??null)===0)return $prefix.'_missing';
   if(is_int($evidence[$empty]??null)&&$evidence[$empty]>0)return $prefix.'_empty';
   if(is_int($evidence[$count]??null)&&$evidence[$count]>1)return $prefix.'_duplicate';
  }
  if($id==='B03'){if(($evidence['h1_count']??null)===0)return 'h1_missing';if(($evidence['empty_h1_count']??0)>0)return 'h1_empty';}
  if($id==='B04'){if(($evidence['empty_secondary_headings']??0)>0)return 'headings_empty';if(($evidence['heading_level_jumps']??0)>0)return 'headings_jump';}
  return 'review';
 }
}
