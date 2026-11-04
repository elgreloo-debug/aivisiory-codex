<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FactorPresentation.php';
use AIVisiory\Seo\FactorPresentation as F;
$checks=0;
foreach(['en','ru','uk','ua'] as $lang){$d=F::dictionary($lang);if(count($d['limitations'])!==35)throw new RuntimeException('35 explicit factor explanations');
 foreach($d['limitations'] as $id=>$limit)foreach(['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'] as $status){
  $check=['code'=>$id,'source'=>'USER_IMPORTED_DATA','status'=>$status,'evidence'=>['value'=>null],'limitation'=>'Original technical statement','recommendation'=>'Original recommendation'];$before=$check;$display=F::check($check,$lang);
  if($display['limitation']!==$limit||$display['recommendation']!==$d['recommendations'][$status]||$display['display_status']!==$d['states'][$status]||$display['evidence']!==['value'=>null]||$check!==$before)throw new RuntimeException($id.' translation must preserve evidence and original record');$checks++;
 }
}
if(F::dictionary('ua')!==F::dictionary('uk'))throw new RuntimeException('UA alias');
$foreign=['code'=>'I01','source'=>'HTML_ONLY','status'=>'OBSERVED','limitation'=>'HTML-only meaning'];if(F::check($foreign,'ru')!==$foreign)throw new RuntimeException('Do not substitute imported width semantics for HTML viewport semantics');
$unknown=['code'=>'A02','source'=>'USER_IMPORTED_DATA','status'=>'NOT_MEASURED','limitation'=>'Unknown'];if(F::check($unknown,'ru')!==$unknown)throw new RuntimeException('No fabricated translation for an unreviewed factor');
echo "PASS $checks factor locale/source-scope contracts\n";
