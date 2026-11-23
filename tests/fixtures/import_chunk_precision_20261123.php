<?php
declare(strict_types=1);
/** 250 distinct valid GSC rows; each round-trip JSON row is exactly 1999 bytes. */
function importChunkPrecisionFixture():array {
 $rows=[];
 for($i=0;$i<250;$i++){
  $row=['date'=>'2026-01-01','query'=>sprintf('q%03d',$i),'url'=>'https://example.org/','device'=>'all','country'=>'all','clicks'=>1,'impressions'=>10,'position'=>1.23456];
  $base=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  $row['url'].=str_repeat('x',1999-strlen($base));$rows[]=$row;
 }
 return ['metadata'=>['start'=>'2026-01-01','end'=>'2026-01-02'],'rows'=>$rows];
}
