<?php
declare(strict_types=1);
/** Test-only Identity-H/bfchar reader, independent of the production font encoder. */
final class PdfUnicodeText {
 public static function extract(string $pdf):string {
  if(!preg_match('~/ToUnicode\s+(\d+)\s+0\s+R~',$pdf,$ref)||!preg_match('~(?:^|\n)'.preg_quote($ref[1],'~').' 0 obj\s*<<[^>]*>>\s*stream\r?\n(.*?)\r?\nendstream~s',$pdf,$object))throw new RuntimeException('PDF_TOUNICODE_REQUIRED');
  $map=[];preg_match_all('~\d+ beginbfchar(.*?)endbfchar~s',$object[1],$blocks);
  foreach($blocks[1] as $block){preg_match_all('~<([0-9A-Fa-f]{4})>\s*<([0-9A-Fa-f]+)>~',$block,$pairs,PREG_SET_ORDER);foreach($pairs as $pair)$map[strtoupper($pair[1])]=mb_convert_encoding(hex2bin($pair[2]),'UTF-8','UTF-16BE');}
  if(!$map)throw new RuntimeException('PDF_UNICODE_MAP_EMPTY');
  preg_match_all('~<([0-9A-Fa-f]*)>\s*Tj~',$pdf,$runs);$text=[];
  foreach($runs[1] as $run){if(strlen($run)%4!==0)throw new RuntimeException('INVALID_PDF_CID_WIDTH');$part='';foreach(str_split(strtoupper($run),4) as $cid){if(!array_key_exists($cid,$map))throw new RuntimeException('UNMAPPED_PDF_CID');$part.=$map[$cid];}$text[]=$part;}
  return implode(' ',$text);
 }
}
