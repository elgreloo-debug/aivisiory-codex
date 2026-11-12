<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ContentEvidence.php';
use AIVisiory\Seo\ContentEvidence as C;
$n=0;
function guardCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function guardReject(callable $fn,string $code):void{try{$fn();throw new LogicException('INVALID_INPUT_ACCEPTED');}catch(InvalidArgumentException $e){guardCheck($e->getMessage()===$code,'expected '.$code);}}
foreach(["\xff","\xc3","x\0y"] as $bad){
 guardReject(fn()=>C::inspect($bad,[]),'INVALID_CONTENT_TEXT');
 guardReject(fn()=>C::inspect('valid',[],$bad),'INVALID_CONTENT_TEXT');
 guardReject(fn()=>C::inspect('valid',[['level'=>2,'text'=>$bad]]),'INVALID_HEADING');
}
$max=str_repeat('x',2097152);
guardCheck(C::inspect($max,[])['word_count']===1,'exact text byte limit');
guardCheck(C::inspect('one',[],$max)['word_count']===1,'separate sentence input at limit');
guardReject(fn()=>C::inspect($max.'x',[]),'CONTENT_LIMIT_EXCEEDED');
guardReject(fn()=>C::inspect('one',[],$max.'x'),'CONTENT_LIMIT_EXCEEDED');
guardCheck(C::inspect('one',array_fill(0,2000,['level'=>2,'text'=>'']))['empty_headings']===2000,'exact heading limit');
guardReject(fn()=>C::inspect('one',array_fill(0,2001,['level'=>2,'text'=>''])),'CONTENT_LIMIT_EXCEEDED');
foreach(['one two three four. one two three four.'=>8,'один два три чотири.'=>4,'один два три четыре.'=>4] as $text=>$words){
 $r=C::inspect($text,[]);guardCheck($r['word_count']===$words,'independent Unicode word count');
 guardCheck($r['average_sentence_words']===4.0,'four words per sentence');
}
$empty=C::inspect('',[]);guardCheck($empty['word_count']===0&&$empty['average_sentence_words']===null,'valid empty differs from corrupt text');
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Invalid UTF8/NUL and exact byte/heading boundaries; lexical observations only, not B10 content-depth acceptance']).PHP_EOL;
