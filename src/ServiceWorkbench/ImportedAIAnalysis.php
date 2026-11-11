<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Input.php';require_once __DIR__.'/../AI/GroqImportReceipt.php';
/** Review-only findings; never substitutes for native metrics or source verification. */
final class ImportedAIAnalysis {
 public static function run(string $id,array $d):array {
    $at=Input::stamp($d['observed_at']??null);$provider=Input::text($d['provider']??null,80);$model=Input::text($d['model']??null,100);$facts=Input::rows($d['facts']??null,100);$ids=[];foreach($facts as $f){$key=Input::text($f['id']??null,64);if(isset($ids[$key]))throw new \InvalidArgumentException('DUPLICATE_FACT');$ids[$key]=Input::text($f['observation']??null,2000);}$out=[];
    foreach(Input::rows($d['suggestions']??null,100,true) as $s){$refs=$s['fact_ids']??null;if(!is_array($refs)||!array_is_list($refs)||!$refs||count($refs)>20)throw new \InvalidArgumentException('FACT_REFERENCES_REQUIRED');foreach($refs as $ref)if(!is_string($ref)||!isset($ids[$ref]))throw new \InvalidArgumentException('UNKNOWN_FACT_REFERENCE');$draft=Input::text($s['suggested_content']??null,8000);if(preg_match('/<script\b|\s+on[a-z]+\s*=|javascript\s*:/i',$draft))throw new \InvalidArgumentException('UNSAFE_AI_DRAFT');$out[]=['problem'=>Input::text($s['problem']??null,2000),'suggested_content'=>$draft,'fact_ids'=>$refs];}
    return ['groq_import_receipt'=>\AIVisiory\AI\GroqImportReceipt::validate($d,$id),'observed_at'=>$at,'provider'=>$provider,'model'=>$model,'facts'=>$ids,'suggestions'=>$out,'metrics'=>['reviewable_suggestions'=>count($out)],'method'=>'Validated imported model output with known fact references; truth not independently verified, no model called, never applied automatically'];
 }
}
