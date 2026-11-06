<?php
declare(strict_types=1);
function eightTaskProof(string $filename,array $data):void{
 $relative=getenv('AIVISIORY_EIGHT_OUT');if(!$relative)return;$root=dirname(__DIR__,2);
 if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$relative)||str_contains($relative,'..')||!preg_match('/^[a-z0-9-]+\.json$/D',$filename))throw new RuntimeException('INVALID_REPORT_OUTPUT');$dir=realpath($root.'/'.$relative);if(!$dir||!str_starts_with($dir,$root.'/verification/'))throw new RuntimeException('INVALID_REPORT_OUTPUT');
 for($at=$dir;$at!==$root;$at=dirname($at))if(is_file($at.'/receipt.json')||is_file($at.'/ledger.json'))throw new RuntimeException('SEALED_REPORT_OUTPUT');$f=fopen($dir.'/'.$filename,'xb');if(!$f)throw new RuntimeException('REFUSE_EXISTING_REPORT');try{fwrite($f,json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n");}finally{fclose($f);}
}
