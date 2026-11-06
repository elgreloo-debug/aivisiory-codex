<?php
declare(strict_types=1);
// Run unchanged legacy expectations, redirecting their hard-coded historical outputs only.
if($argc===1){foreach(['factor_semantics_v515.php','http_factor_semantics_v518.php'] as $legacy){if(!str_contains(file_get_contents(__DIR__.'/'.$legacy),'/verification/v'))throw new RuntimeException('LEGACY_OUTPUT_GUARD_CHANGED');}echo "PASS legacy output redirect preconditions; explicit legacy runs are separate.\n";return;}
$file=$argv[1]??'';$version=match($file){'factor_semantics_v515.php'=>'v515','http_factor_semantics_v518.php'=>'v518',default=>throw new InvalidArgumentException('INVALID_LEGACY_TEST')};
$out=dirname(__DIR__).'/verification/declarations-2026-11-06/legacy-'.$version;if(is_file(dirname($out).'/receipt.json')||is_dir($out))throw new RuntimeException('NEW_PROOF_REQUIRED');mkdir($out,0775,true);
$source=file_get_contents(__DIR__.'/'.$file);$needle='/verification/'.$version;$count=0;$adapted=str_replace($needle,'/verification/declarations-2026-11-06/legacy-'.$version,$source,$count);if($count<1)throw new RuntimeException('OUTPUT_REDIRECT_MISSING');file_put_contents($out.'/source.json',json_encode(['original_test'=>'tests/'.$file,'sha256'=>hash('sha256',$source),'only_change'=>'Historical output directory redirected; assertions unchanged.','replacements'=>$count],JSON_PRETTY_PRINT).PHP_EOL);
eval(substr($adapted,5));
