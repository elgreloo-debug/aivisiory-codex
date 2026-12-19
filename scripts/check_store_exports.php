<?php
declare(strict_types=1);
use AIVisiory\Seo\StoreExportPreflight;
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/Seo/StoreExportPreflight.php';
// A local-only check. Neither raw exports nor identifiers go to stdout.
$dir=$argv[1]??'';
if(!is_dir($dir)||$dir===''||$argc!==2){fwrite(STDERR,"Expected private directory containing Mxx.manifest.json and Mxx.json\n");exit(64);}
$failed=0;$now=time();$projects=[];$results=[];
foreach(['M11','M18','M22'] as $id){
    try{
        $inputs=[];
        foreach(['.manifest.json'=>65536,'.json'=>1048576] as $suffix=>$max){
            $path=$dir.'/'.$id.$suffix;
            if(!is_file($path)||is_link($path))throw new InvalidArgumentException('missing');
            $raw=file_get_contents($path,false,null,0,$max+1);
            if($raw===false||strlen($raw)>$max)throw new InvalidArgumentException('size');
            $inputs[]=$raw;
        }
        $m=json_decode($inputs[0],true,12,JSON_THROW_ON_ERROR);
        if(!is_array($m)||($m['factor']??null)!==$id)throw new InvalidArgumentException('factor');
        $results[$id]=StoreExportPreflight::check($m,$inputs[1],$now);
        $projects[]=$m['project'];
    }catch(Throwable $e){
        $results[$id]=['consistent'=>false,'reason'=>$e instanceof InvalidArgumentException?$e->getMessage():'invalid'];
        $failed++;
    }
}
$combined=count(array_unique($projects))===1&&$failed===0;
echo json_encode(['scope'=>'LOCAL_ONLY','all_consistent_same_project'=>$combined,'provider_verified'=>false,'checks'=>$results],JSON_THROW_ON_ERROR),"\n";
exit($combined?0:1);
