<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/Google/OfflinePageSpeed.php';
try{
    if($argc!==4||!preg_match('/^[1-5][0-9]{2}$/D',$argv[3]))throw new InvalidArgumentException();
    $body=stream_get_contents(STDIN,16777217);
    if($body===false)throw new InvalidArgumentException();
    $result=\AIVisiory\Google\OfflinePageSpeed::read((int)$argv[3],$body,$argv[1],$argv[2]);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
    exit($result['available']?0:2);
}catch(InvalidArgumentException|UnexpectedValueException|JsonException $e){
    fwrite(STDERR,"INVALID_PAGESPEED_IMPORT\n");
    exit(1);
}
