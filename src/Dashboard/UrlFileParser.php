<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
/** Bounded, no-dependency TXT / CSV / XLSX URL import. Never executes spreadsheet formulas. */
final class UrlFileParser {
 public const MAX_BYTES=2000000;
 public const MAX_ROWS=1000;
 public static function parse(string $path,string $extension):array {
  if(!is_file($path)||filesize($path)===false||filesize($path)>self::MAX_BYTES)throw new \InvalidArgumentException('FILE_TOO_LARGE');
  $extension=strtolower($extension);
  if(!in_array($extension,['txt','csv','xlsx'],true))throw new \InvalidArgumentException('UNSUPPORTED_FILE');
  if($extension==='xlsx')return self::xlsx($path);
  $data=file_get_contents($path);if($data===false||str_contains($data,"\0"))throw new \InvalidArgumentException('INVALID_FILE');
  $data=preg_replace('/^\xEF\xBB\xBF/','',$data);
  if(!preg_match('//u',$data))throw new \InvalidArgumentException('INVALID_ENCODING');
  if($extension==='txt')return self::textRows($data);
  $f=fopen('php://temp','w+');if($f===false)throw new \RuntimeException('FILE_READ_ERROR');
  fwrite($f,$data);rewind($f);$rows=[];
  try {while(($cols=fgetcsv($f,0,',','"',''))!==false){
   if(count($rows)>=self::MAX_ROWS)throw new \InvalidArgumentException('TOO_MANY_URLS');
   // Detect URL in any cell (header and extra metadata columns allowed).
   $candidate='';foreach($cols as $cell){$cell=trim((string)$cell);if(self::looksLikeUrl($cell)){$candidate=$cell;break;}}
   $rows[]=$candidate!==''?$candidate:(string)($cols[0]??'');
  }}finally{fclose($f);}return $rows;
 }
 public static function textRows(string $data):array {
  if($data==='')return [];
  // Keep one extra record plus the unsplit tail to distinguish a final separator from overflow.
  $rows=preg_split('/\r\n|\n|\r/',$data,self::MAX_ROWS+2);
  if(count($rows)>self::MAX_ROWS+1)throw new \InvalidArgumentException('TOO_MANY_URLS');
  // One final separator terminates the last record, just like fgetcsv.
  if(end($rows)==='')array_pop($rows);
  return self::bounded($rows);
 }
 private static function bounded(array $rows):array {if(count($rows)>self::MAX_ROWS)throw new \InvalidArgumentException('TOO_MANY_URLS');return $rows;}
 private static function looksLikeUrl(string $v):bool {return preg_match('~^(https?://|/|[a-z0-9-]+(?:\.[a-z0-9-]+)+(?::|/|$))~i',$v)===1;}
 private static function xlsx(string $path):array {
  if(!class_exists('ZipArchive')||!function_exists('simplexml_load_string'))throw new \RuntimeException('XLSX_SUPPORT_UNAVAILABLE');
  $zip=new \ZipArchive();if($zip->open($path)!==true)throw new \InvalidArgumentException('INVALID_XLSX');
  try {
   if($zip->numFiles>150)throw new \InvalidArgumentException('INVALID_XLSX');
   $xmls=[];$total=0;
   for($i=0;$i<$zip->numFiles;$i++){$s=$zip->statIndex($i);$name=$s['name'];$size=$s['size'];$total+=$size;
    if($total>12000000||$size>6000000||str_contains($name,'..')||str_starts_with($name,'/'))throw new \InvalidArgumentException('INVALID_XLSX');
    if($name==='xl/sharedStrings.xml'||preg_match('~^xl/worksheets/sheet[0-9]+\.xml$~',$name))$xmls[$name]=$zip->getFromIndex($i);
   }
   if(!isset($xmls['xl/worksheets/sheet1.xml']))throw new \InvalidArgumentException('INVALID_XLSX');
   $flags=LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING;
   $shared=[];
   if(isset($xmls['xl/sharedStrings.xml'])){
    $sx=simplexml_load_string($xmls['xl/sharedStrings.xml'],'SimpleXMLElement',$flags);if($sx===false)throw new \InvalidArgumentException('INVALID_XLSX');
    foreach($sx->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main')->si as $si){$parts=$si->xpath('.//*[local-name()="t"]');$text='';foreach($parts?:[] as $part)$text.=(string)$part;$shared[]=$text;if(count($shared)>20000)throw new \InvalidArgumentException('INVALID_XLSX');}
   }
   $sx=simplexml_load_string($xmls['xl/worksheets/sheet1.xml'],'SimpleXMLElement',$flags);if($sx===false)throw new \InvalidArgumentException('INVALID_XLSX');
   $rows=[];foreach($sx->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]')?:[] as $row){
    if(count($rows)>=self::MAX_ROWS)throw new \InvalidArgumentException('TOO_MANY_URLS');$values=[];
    foreach($row->xpath('./*[local-name()="c"]')?:[] as $cell){
     $type=(string)$cell['t'];if($type==='e')continue;
     $v=$cell->xpath('./*[local-name()="v"]');$raw=isset($v[0])?(string)$v[0]:'';
     if($type==='s'){$index=ctype_digit($raw)?(int)$raw:-1;$raw=$shared[$index]??'';}
     elseif($type==='inlineStr'){$textParts=$cell->xpath('.//*[local-name()="t"]');$raw='';foreach($textParts?:[] as $p)$raw.=(string)$p;}
     // Formula cached values are untrusted; do not evaluate or use them.
     if($cell->xpath('./*[local-name()="f"]'))continue;
     $values[]=trim($raw);
    }
    $candidate='';foreach($values as $v){if(self::looksLikeUrl($v)){$candidate=$v;break;}}
    $rows[]=$candidate!==''?$candidate:($values[0]??'');
   }
   return $rows;
  }finally{$zip->close();}
 }
}
