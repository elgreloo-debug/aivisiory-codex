<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/UrlFileParser.php';
use AIVisiory\Dashboard\UrlFileParser;
function eq60($condition,$label){if(!$condition)throw new RuntimeException($label);}
$dir=sys_get_temp_dir().'/aivisiory_v60_'.bin2hex(random_bytes(4));mkdir($dir);
try{
 file_put_contents($dir.'/a.txt',"\xEF\xBB\xBFhttps://example.com/a\r\n/b\r\n");
 eq60(UrlFileParser::parse($dir.'/a.txt','txt')[0]==='https://example.com/a','BOM TXT');
 file_put_contents($dir.'/a.csv',"Title,URL,Notes\n\"SEO, article\",https://example.com/seo,ok\nsecond,/path,yes\n");
 $csv=UrlFileParser::parse($dir.'/a.csv','csv');eq60($csv[1]==='https://example.com/seo'&&$csv[2]==='/path','quoted CSV and URL column');
 file_put_contents($dir.'/bad.txt',"x\0y");try{UrlFileParser::parse($dir.'/bad.txt','txt');throw new RuntimeException('NUL accepted');}catch(InvalidArgumentException $e){}
 file_put_contents($dir.'/many.txt',str_repeat("/a\n",1001));try{UrlFileParser::parse($dir.'/many.txt','txt');throw new RuntimeException('oversize accepted');}catch(InvalidArgumentException $e){}
 if(class_exists('ZipArchive')&&function_exists('simplexml_load_string')){
  $z=new ZipArchive();$z->open($dir.'/a.xlsx',ZipArchive::CREATE);
  $z->addFromString('xl/worksheets/sheet1.xml','<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Title</t></is></c><c r="B1" t="inlineStr"><is><t>URL</t></is></c></row><row r="2"><c r="A2" t="inlineStr"><is><t>Page</t></is></c><c r="B2" t="inlineStr"><is><t>https://example.com/x</t></is></c></row></sheetData></worksheet>');$z->close();
  $xlsx=UrlFileParser::parse($dir.'/a.xlsx','xlsx');eq60($xlsx[1]==='https://example.com/x','XLSX URL');
 }else echo "XLSX runtime test skipped: install PHP zip and SimpleXML extensions.\n";
 echo "OK: TXT CSV validation and XLSX capability test\n";
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
