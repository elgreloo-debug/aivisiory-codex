<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
$dir=sys_get_temp_dir().'/staging-review-'.bin2hex(random_bytes(12));
if(!mkdir($dir,0700)) throw new RuntimeException('fixture');
putenv('AIVISIORY_RAW_SOURCE_DIR='.$dir);
function probeStage(int $status):array {
    $lines=[];
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../scripts/retention_review.php').' --staging 2>&1',$lines,$code);
    $body=implode("\n",$lines);
    if($code!==$status || str_contains($body,'private') || str_contains($body,'staging-review-')
        || str_contains($body,str_repeat('a',32))) throw new RuntimeException('status or disclosure');
    if($status===1) return [];
    $data=json_decode($body,true,16,JSON_THROW_ON_ERROR);
    if($data['deletion_authorized']!==false || !$data['read_only'] || $data['review_required']!==($status===3))
        throw new RuntimeException('mode');
    return $data;
}
try {
    probeStage(0);
    $source=$dir.'/source-'.str_repeat('a',32).'.json';
    $attempt=$dir.'/attempt-'.str_repeat('b',64);
    foreach([$source,$attempt,$dir.'/allocation.lock'] as $file){
        file_put_contents($file,'private');
        chmod($file,0600);
    }
    if(probeStage(0)['source_bytes']!==7) throw new RuntimeException('bytes');
    foreach(range(1,7) as $index){
        $path=$dir.'/source-'.sprintf('%032x',$index).'.ndjson';
        touch($path);
        chmod($path,0600);
    }
    if(probeStage(3)['recognized']['source']!==8) throw new RuntimeException('capacity');
    foreach(glob($dir.'/*.ndjson') as $path) unlink($path);
    $handle=fopen($source,'rb');
    if(!flock($handle,LOCK_EX)) throw new RuntimeException('lock');
    touch($source,time()-4000);
    touch($attempt,time()-4000);
    if(probeStage(3)['older_than_hour']!==['source'=>1,'attempt'=>1]) throw new RuntimeException('age');
    symlink($source,$dir.'/source-'.str_repeat('d',32).'.csv');
    link($attempt,$dir.'/private');
    chmod($dir.'/allocation.lock',0644);
    if(probeStage(3)['unexpected']!==4 || file_get_contents($source)!=='private') throw new RuntimeException('links or mutation');
    fclose($handle);
    for($i=0;$i<1025;++$i) {
        if(!touch($dir.'/private-'.$i)) throw new RuntimeException('fixture capacity');
    }
    probeStage(1);
    foreach(glob($dir.'/private-*') as $file) unlink($file);
    chmod($dir,0755);
    probeStage(1);
    echo "PASS staging metadata, active writer, expired timestamps, links, modes and redaction\n";
} finally {
    chmod($dir,0700);
    foreach(glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
}
