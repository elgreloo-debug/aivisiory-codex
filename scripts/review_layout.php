<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/ServiceWorkbench/LayoutObservation.php';
try{
    $body=stream_get_contents(STDIN,1048577);
    if($body===false||strlen($body)>1048576)throw new InvalidArgumentException();
    $data=json_decode($body,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($data))throw new InvalidArgumentException();
    echo json_encode(\AIVisiory\ServiceWorkbench\LayoutObservation::review($data),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}catch(InvalidArgumentException|JsonException $e){
    fwrite(STDERR,"INVALID_LAYOUT_SAMPLE\n");
    exit(1);
}
