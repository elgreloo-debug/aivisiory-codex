<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/ServiceWorkbench/AIVisibilitySample.php';
try{
    $bytes=stream_get_contents(STDIN,4194305);
    if($bytes===false||strlen($bytes)>4194304)throw new InvalidArgumentException();
    $data=json_decode($bytes,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($data))throw new InvalidArgumentException();
    echo json_encode(\AIVisiory\ServiceWorkbench\AIVisibilitySample::report($data),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}catch(InvalidArgumentException|JsonException $e){
    fwrite(STDERR,"INVALID_VISIBILITY_SAMPLE\n");
    exit(1);
}
