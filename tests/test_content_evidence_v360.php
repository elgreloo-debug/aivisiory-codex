<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ContentEvidence.php';
use AIVisiory\Seo\ContentEvidence;
function check(bool $condition,string $label):void {if(!$condition)throw new RuntimeException($label);}
$r=ContentEvidence::inspect('Useful guidance is included here. Useful guidance is included here. A different sentence explains the example.',[['level'=>2,'text'=>'How does it work?'],['level'=>3,'text'=>'How does it work?'],['level'=>3,'text'=>'']]);
check($r['repeated_sentences']===1,'repeated sentence');
check($r['duplicate_heading_texts']===1,'duplicate headings');
check($r['question_form_headings']===2,'questions');
check($r['empty_headings']===1,'empty headings');
check($r['average_sentence_words']!==null,'average');
try{ContentEvidence::inspect('x',[['level'=>9,'text'=>'Bad']]);throw new RuntimeException('should reject invalid level');}catch(InvalidArgumentException $e){}
$source=file_get_contents(__DIR__.'/../src/Seo/HtmlSignals.php');
check(str_contains($source,"'content_evidence'=>ContentEvidence::inspect"),'HTML integration');
echo "PASS content evidence v360\n";
