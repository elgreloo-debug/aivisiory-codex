<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/Analytics/FunnelSample.php';
try{
    $body=stream_get_contents(STDIN,1048577);
    if($body===false||strlen($body)>1048576)throw new InvalidArgumentException();
    $data=json_decode($body,true,12,JSON_THROW_ON_ERROR);
    $results=[];
    foreach(\AIVisiory\ServiceWorkbench\Input::rows($data,100) as $row)
        $results[]=\AIVisiory\Analytics\FunnelSample::transition($row);
    echo json_encode($results,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}catch(InvalidArgumentException|JsonException $e){
    fwrite(STDERR,"INVALID_FUNNEL_SAMPLE\n");
    exit(1);
}
