<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Bounded deterministic content evidence; never infers search ranking or AI citation probability. */
final class ContentEvidence {
 public static function inspect(string $text,array $headings,?string $sentenceText=null):array {
  if(strlen($text)>2097152||($sentenceText!==null&&strlen($sentenceText)>2097152)||count($headings)>2000)throw new \InvalidArgumentException('CONTENT_LIMIT_EXCEEDED');
  foreach([$text,$sentenceText] as $value)if($value!==null&&(str_contains($value,"\0")||preg_match('//u',$value)!==1))throw new \InvalidArgumentException('INVALID_CONTENT_TEXT');
  $normalized=trim(preg_replace('/\s+/u',' ',$text)??'');
  $words=preg_match_all('/[\p{L}\p{N}]+/u',$normalized,$unused)?:0;
  $sentences=preg_split('/(?<=[.!?。！？])\s+|\R+/u',$sentenceText??$text,-1,PREG_SPLIT_NO_EMPTY)?:[];
  $unique=[];$repeats=0;$lengths=[];
  foreach($sentences as $sentence){
   $sentence=trim($sentence);$count=preg_match_all('/[\p{L}\p{N}]+/u',$sentence,$unused)?:0;
   if($count<4)continue;
   $lengths[]=$count;
   $key=function_exists('mb_strtolower')?mb_strtolower($sentence,'UTF-8'):strtolower($sentence);
   if(isset($unique[$key]))$repeats++;else $unique[$key]=true;
  }
  $questionHeadings=0;$emptyHeadings=0;$headingTexts=[];$duplicateHeadings=0;
  foreach($headings as $heading){
   if(!is_array($heading)||!is_int($heading['level']??null)||($heading['level']<1||$heading['level']>6)||!is_string($heading['text']??null)||str_contains($heading['text'],"\0")||preg_match('//u',$heading['text'])!==1)throw new \InvalidArgumentException('INVALID_HEADING');
   $label=trim($heading['text']);if($label===''){$emptyHeadings++;continue;}
   if(preg_match('/[?？]\s*$/u',$label))$questionHeadings++;
   $key=function_exists('mb_strtolower')?mb_strtolower($label,'UTF-8'):strtolower($label);
   if(isset($headingTexts[$key]))$duplicateHeadings++;else $headingTexts[$key]=true;
  }
  return ['word_count'=>$words,'sentence_count_with_4plus_words'=>count($lengths),
   'longest_sentence_words'=>$lengths?max($lengths):null,
   'average_sentence_words'=>$lengths?round(array_sum($lengths)/count($lengths),1):null,
   'repeated_sentences'=> $repeats,'duplicate_heading_texts'=>$duplicateHeadings,
   'empty_headings'=>$emptyHeadings,'question_form_headings'=>$questionHeadings,
   'status'=>'SUPPLIED_HTML_TEXT_ONLY_NOT_SEO_OR_GEO_RANKING_VERIFIED'];
 }
}
