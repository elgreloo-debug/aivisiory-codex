<?php
declare(strict_types=1);
require_once __DIR__.'/support/Eight33.php';
$dir=sys_get_temp_dir().'/store-'.bin2hex(random_bytes(7));
if(!mkdir($dir,0700))exit(1);
function storeProbe(string $dir,bool $expect):void{
    $p=proc_open([PHP_BINARY,__DIR__.'/../scripts/check_store_exports.php',$dir],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
    $text=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit=proc_close($p);
    $r=json_decode($text,true,20,JSON_THROW_ON_ERROR);
    if($exit!==($expect?0:1)||$r['provider_verified']!==false||$r['all_consistent_same_project']!==$expect||str_contains($text,'test-only'))throw new RuntimeException('Unexpected export verdict');
}
try{
    storeProbe($dir,false);
    $sets=eight33(7)['reference_after']['schema_review']['exports'];
    foreach($sets as $id=>$set){
        file_put_contents("$dir/$id.manifest.json",json_encode($set['manifest'],JSON_THROW_ON_ERROR));
        file_put_contents("$dir/$id.json",$set['json']);
    }
    storeProbe($dir,true);
    foreach($sets as $id=>$set){
        file_put_contents("$dir/$id.json",$set['json']."\n");
        storeProbe($dir,false);
        file_put_contents("$dir/$id.json",$set['json']);
    }
    $foreign=eight33(8)['reference_after']['schema_review']['exports']['M18'];
    file_put_contents("$dir/M18.manifest.json",json_encode($foreign['manifest'],JSON_THROW_ON_ERROR));
    file_put_contents("$dir/M18.json",$foreign['json']);
    storeProbe($dir,false);
    echo "PASS M11 M18 M22 synthetic exports, missing, integrity, project separation, no provider attestation\n";
}finally{
    foreach(glob("$dir/*.json") as $path)unlink($path);
    rmdir($dir);
}
