<?php
declare(strict_types=1);
use AIVisiory\Seo\ObservationReview;
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Seo/ObservationReview.php';
try{
 if(($argv[1]??null)==='--fields'){
  echo json_encode(ObservationReview::FIELDS,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
  exit;
 }
 $raw=stream_get_contents(STDIN,1048577);
 if(strlen($raw)>1048576)throw new LengthException();
 $request=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
 if(!is_array($request)||!$request||count($request)>48)throw new InvalidArgumentException();
 $rows=[];
 foreach($request as $code=>$fields)$rows[]=ObservationReview::review($code,$fields);
 echo json_encode(['scope'=>'LOCAL_OBSERVATIONS','accepted'=>false,'checks'=>$rows],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION),"\n";
}catch(InvalidArgumentException|LengthException|JsonException|TypeError $e){
 fwrite(STDERR,"INVALID_OBSERVATION_INPUT\n");exit(2);
}
