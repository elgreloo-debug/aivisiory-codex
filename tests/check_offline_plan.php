<?php
declare(strict_types=1);
$dir=dirname(__DIR__);
$p=json_decode(file_get_contents($dir.'/verification/recheck-plans/7cf15c9.json'),true,512,JSON_THROW_ON_ERROR);
$tmp=tempnam(sys_get_temp_dir(),'plan');
try {
    $name=array_key_first($p['jobs']);
    foreach(['original','missing','coverage','unsupported','misbound'] as $case){
        $copy=$p;
        if($case==='missing')unset($copy['jobs'][$name]);
        if($case==='coverage')array_pop($copy['jobs'][$name]['coverage']);
        if($case==='unsupported')$copy['jobs'][$name]['status']='PASS';
        if($case==='misbound')$copy['jobs'][$name]['sources']['service/unknown']=['AGENTS.md'];
        file_put_contents($tmp,json_encode($copy,JSON_THROW_ON_ERROR));
        $proc=proc_open([PHP_BINARY,$dir.'/scripts/audit_recheck.php',$tmp],[['file','/dev/null','r'],['pipe','w'],['pipe','w']],$pipes);
        $out=stream_get_contents($pipes[1]);
        $err=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);
        $exit=proc_close($proc);
        if($case==='original'){
            $result=json_decode($out,true,512,JSON_THROW_ON_ERROR);
            if($exit||$result['groups']!==62||$result['criteria']!==1037||$result['ci_verified']!==false||$result['status_counts']!==['PENDING'=>62])throw new RuntimeException($err);
        }elseif($exit!==1||!str_contains($err,'FAIL')||$out!=='')throw new RuntimeException($case);
        echo "PASS $case\n";
    }
}finally{unlink($tmp);}
