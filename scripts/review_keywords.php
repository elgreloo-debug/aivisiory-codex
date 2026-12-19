<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/ServiceWorkbench/KeywordReview.php';
try{
    $body=stream_get_contents(STDIN,1048577);
    if($argc!==2||$body===false||strlen($body)>1048576)throw new InvalidArgumentException();
    $data=json_decode($body,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($data))throw new InvalidArgumentException();
    $result=\AIVisiory\ServiceWorkbench\KeywordReview::review($data,$argv[1]);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
}catch(InvalidArgumentException|JsonException $e){
    fwrite(STDERR,"INVALID_KEYWORD_SAMPLE\n");
    exit(1);
}
