<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/AcceptanceBatch.php';
try{
    $file=$argv[1]??__DIR__.'/../verification/recheck-plans/7cf15c9.json';
    $review=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    chdir(dirname(__DIR__));
    $batch=new AcceptanceBatch($review['target']);
    $plan=$batch->plan();
    foreach(['target','affected','changed_sources','objects_by_source','blocked'] as $field)
        if(($review[$field]??null)!==$plan[$field])throw new RuntimeException("Mismatch $field");
    if($plan['blocked']||!$plan['jobs']||array_keys($review['jobs'])!==array_keys($plan['jobs']))
        throw new RuntimeException('Blocked, empty or incomplete plan');
    $jobs=[];$gates=[];$workflows=[];
    foreach($plan['jobs'] as $name=>$job){
        $row=$review['jobs'][$name];
        if(($row['coverage']??null)!==$job['coverage'] || !in_array($row['status']??null,['PASS','PENDING','FAILED'],true))
            throw new RuntimeException("Invalid coverage or status $name");
        foreach($job['coverage'] as $object=>$checks)foreach($checks as $gate){
            $key="$object/$gate";
            if(isset($gates[$key]))throw new RuntimeException("Double count $key");
            $gates[$key]=true;
        }
        $missing=[];
        foreach($job['results'] as $case=>$_)if(trim($row['results'][$case]??'')==='')$missing[]=$case;
        if(empty($row['runs']))$missing[]='workflow';
        if(!is_array($row['runs']??null)||!is_array($row['sources']??null))throw new RuntimeException("Invalid job $name");
        foreach($row['runs'] as $path=>$id){
            if(!is_int($id)||$id<1||!preg_match('~^\.github/workflows/[\w.-]+\.ya?ml$~D',$path))throw new RuntimeException("Invalid run $name");
            $workflows[$path]=true;
        }
        foreach($row['sources'] as $object=>$files){
            if(!isset($job['coverage'][$object])||!is_array($files)||!array_is_list($files))throw new RuntimeException("Extra scope $object");
            foreach($files as $path){
                if(!is_string($path)||!preg_match('~^[a-zA-Z0-9_./-]+$~D',$path)||str_contains($path,'..')||str_starts_with($path,'verification/'))
                    throw new RuntimeException('Invalid source');
                AcceptanceBatch::command(['git','cat-file','-e',$batch->sha.':'.$path]);
            }
        }
        if($row['status']==='PASS'&&($missing||trim($review['reviewer']??'')===''))throw new RuntimeException("Unsupported PASS $name");
        $jobs[$name]=['status'=>$row['status'],'missing'=>$missing];
    }
    foreach(array_keys($workflows) as $path)AcceptanceBatch::command(['git','cat-file','-e',$batch->sha.':'.$path]);
    if(count($gates)!==$plan['affected']['gates'])throw new RuntimeException('Missing gates');
    echo json_encode(['scope'=>'STRUCTURE_ONLY','ci_verified'=>false,'target'=>$batch->sha,
        'groups'=>count($jobs),'criteria'=>count($gates),'status_counts'=>array_count_values(array_column($jobs,'status')),
        'jobs'=>$jobs],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
}catch(Throwable $e){fwrite(STDERR,"FAIL ".$e->getMessage()."\n");exit(1);}
