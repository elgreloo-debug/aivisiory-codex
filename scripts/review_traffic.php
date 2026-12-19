<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/Google/SessionTraffic.php';
try{
    $body=stream_get_contents(STDIN,4194305);
    if($body===false)throw new InvalidArgumentException();
    $report=\AIVisiory\Google\SessionTraffic::read($body);
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}catch(InvalidArgumentException|UnexpectedValueException|JsonException $e){
    fwrite(STDERR,"INVALID_TRAFFIC_SAMPLE\n");
    exit(1);
}
