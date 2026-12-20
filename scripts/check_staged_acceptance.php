<?php
declare(strict_types=1);
// Read only the Git index. Detect staged changes to pinned files even with unstaged fixes.
if(PHP_SAPI!=='cli')exit(77);
use AIVisiory\Verification\AcceptanceRegression;
require_once __DIR__.'/AcceptanceRegression.php';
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
$prior=array_filter(explode("\0",gitIndex(['ls-tree','-rz','--name-only',$base,'--',$root])),'strlen');
foreach(array_diff($prior,$records) as $removed){
    if(preg_match('~^verification/full-acceptance/(factor|service)/[^/]+\.json$~D',$removed))
        throw new RuntimeException("Removed acceptance record $removed");
}
$overlay='config/local_acceptance_overlay_20261116.json';
if(isset($changed[$overlay])){
    AcceptanceRegression::general(
        json_decode(gitIndex(['show',"$base:$overlay"]),true,512,JSON_THROW_ON_ERROR),
        json_decode(gitIndex(['show',':'.$overlay]),true,512,JSON_THROW_ON_ERROR)
    );
}
$hashes=[];$bad=[];$checked=0;
foreach($records as $record){
    $row=json_decode(gitIndex(['show',':'.$record]),true,512,JSON_THROW_ON_ERROR);
    if(isset($changed[$record]) && in_array($record,$prior,true)){
        $old=json_decode(gitIndex(['show',$base.':'.$record]),true,512,JSON_THROW_ON_ERROR);
        AcceptanceRegression::gates(substr($record,strlen($root),-5),$old,$row);
        if(array_diff_assoc($old['sources'],$row['sources'])){
            $proof=$row['ci']['evidence']??'';
            if(($old['sha']??null)===($row['sha']??null) || ($row['ci']['sha']??null)!==$row['sha']
                || ($row['ci']['status']??null)!=='PASS' || !isset($row['evidence'][$proof])
                || isset($old['evidence'][$proof]))
                throw new RuntimeException("Changed sources without new reviewed CI evidence in $record");
        }
    }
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
foreach($bad as $path=>$ids)fwrite(STDERR,"Stale staged reference $path (".count($ids)." records)\n");
if($bad){
    fwrite(STDERR,"For a committed candidate run php scripts/recheck_acceptance.php plan SHA\n");
    exit(1);
}
echo "PASS staged acceptance references ($checked checked)\n";
