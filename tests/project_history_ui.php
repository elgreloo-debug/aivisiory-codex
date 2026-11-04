<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectHistoryView.php';
use AIVisiory\Dashboard\ProjectHistoryView as V;
$n=0;foreach(['en'=>'Project lifecycle history','ru'=>'История состояния проекта','uk'=>'Історія стану проєкту','ua'=>'Історія стану проєкту'] as $lang=>$title){
 $rows=[['id'=>9,'event_type'=>'ARCHIVED','actor_user_id'=>7,'before_archived_at'=>null,'after_archived_at'=>'2026-11-03 00:00:00','recorded_at'=>'2026-11-03 00:00:00']];$html=V::render($rows,3,$lang,true);if(!str_contains($html,$title)||!str_contains($html,'before_id=9')||!str_contains($html,'project_id=3')||substr_count($html,'scope="col"')!==5)throw new RuntimeException('history layout '.$lang);$n++;
 $rows[0]['event_type']='<script>alert(1)</script>';if(str_contains(V::render($rows,3,$lang),'<script>'))throw new RuntimeException('event escaping');$n++;if(str_contains(V::render([],3,$lang),'before_id='))throw new RuntimeException('empty cursor');$n++;
}
echo "PASS $n project history UI checks\n";
