<?php
declare(strict_types=1);
// Read only the Git index. Detect staged changes to pinned files even with unstaged fixes.
if(PHP_SAPI!=='cli')exit(77);
chdir(dirname(__DIR__));
function gitIndex(array $args):string{
    $process=proc_open(['git',...$args],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
    if(!is_resource($process))throw new RuntimeException('Cannot start Git');
    $data=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if(proc_close($process)!==0||$data===false)throw new RuntimeException('Cannot read Git index');
    return $data;
}
$base=$argv[1]??"HEAD";
if(!preg_match("~^(?:HEAD|[0-9a-f]{7,40})$~D",$base))throw new InvalidArgumentException("Expected base commit SHA");
$changed=array_filter(explode("\0",gitIndex(['diff','--cached','--name-only','--no-renames','-z',$base])),'strlen');
$changed=array_fill_keys($changed,true);
$root='verification/full-acceptance/';
$records=array_filter(explode("\0",gitIndex(['ls-files','-z','--',$root])),fn($f)=>preg_match('~^verification/full-acceptance/(factor|service)/[^/]+\.json$~D',$f));
if(!$records)throw new RuntimeException('Missing acceptance records');
$hashes=[];$bad=[];$checked=0;
foreach($records as $record){
    $row=json_decode(gitIndex(['show',':'.$record]),true,512,JSON_THROW_ON_ERROR);
    foreach(['sources','evidence'] as $kind){
        if(empty($row[$kind])||!is_array($row[$kind]))throw new RuntimeException("Invalid $kind in $record");
        foreach($row[$kind] as $path=>$expected){
            if(!isset($changed[$path])&&!isset($changed[$record]))continue;
            if(!is_string($path)||!preg_match('~^[a-zA-Z0-9_./-]+$~D',$path)||str_contains($path,'..'))
                throw new RuntimeException("Invalid path in $record");
            $actual=$hashes[$path]??=hash('sha256',gitIndex(['show',':'.$path]));
            if($actual!==$expected)$bad[$path][]=$row['object'];
            $checked++;
        }
    }
}
foreach($bad as $path=>$ids)fwrite(STDERR,"Stale staged reference $path in ".implode(', ',$ids)."\n");
if($bad)exit(1);
echo "PASS staged acceptance references ($checked checked)\n";
