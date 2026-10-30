<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Safe HTML fragment to embed alongside recommendations on the same results page. */
final class SeoOutcomeView {
 public static function render(array $outcome,string $locale='en'):string {
  $lang=in_array($locale,['en','ru','ua'],true)?$locale:'en';
  $t=[
   'en'=>['heading'=>'Results after fixes','fixed'=>'Verified fixes','new'=>'New issues','remaining'=>'Remaining issues','no'=>'Connect Google Search Console / GA4 to see observed traffic and ranking changes','notice'=>'Changes are observed, not proof of causation.','before'=>'Before','after'=>'After','delta'=>'Change','unavailable'=>'Not enough comparable data'],
   'ru'=>['heading'=>'Результаты после исправлений','fixed'=>'Исправления подтверждены','new'=>'Новые проблемы','remaining'=>'Остались проблемы','no'=>'Подключите Google Search Console / GA4, чтобы увидеть изменения трафика и позиций','notice'=>'Изменения показателей не доказывают причинную связь с исправлениями.','before'=>'До','after'=>'После','delta'=>'Изменение','unavailable'=>'Недостаточно сопоставимых данных'],
   'ua'=>['heading'=>'Результати після виправлень','fixed'=>'Виправлення підтверджені','new'=>'Нові проблеми','remaining'=>'Залишилися проблеми','no'=>'Підключіть Google Search Console / GA4, щоб побачити зміни трафіку та позицій','notice'=>'Зміни показників не доводять причинного зв’язку з виправленнями.','before'=>'До','after'=>'Після','delta'=>'Зміна','unavailable'=>'Недостатньо порівнюваних даних']
  ][$lang];
  $h=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $tech=$outcome['technical']??[];
  $html='<section class="card shadow-sm my-3" aria-label="'.$h($t['heading']).'"><div class="card-body"><h2 class="h4">'.$h($t['heading']).'</h2><div class="row g-2 mb-3">';
  foreach(['fixed'=>'fixed','new'=>'new','remaining'=>'remaining'] as $key=>$label)$html.='<div class="col-12 col-sm-4"><div class="border rounded p-3"><div class="small text-muted">'.$h($t[$label]).'</div><strong>'.(int)($tech[$key]??0).'</strong></div></div>';
  $html.='</div>';
  $metrics=$outcome['business_metrics']??[];
  if(!$metrics)$html.='<p class="text-muted">'.$h($t['no']).'</p>';
  else{
   $html.='<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Metric</th><th>'.$h($t['before']).'</th><th>'.$h($t['after']).'</th><th>'.$h($t['delta']).'</th></tr></thead><tbody>';
   foreach($metrics as $m){$valid=($m['status']??'')==='OBSERVED_CHANGE';$number=static fn($n):string=>number_format((float)$n,2,'.',' ');
    $html.='<tr><th scope="row">'.$h(($m['source']??'').' · '.($m['metric']??'')).'</th>';
    if($valid){$html.='<td>'.$h($number($m['before']??0)).'</td><td>'.$h($number($m['after']??0)).'</td><td>'.$h($number($m['delta']??0)).(isset($m['relative_pct'])?' ('.$h($number($m['relative_pct'])).'%)':'').'</td>';}
    else $html.='<td colspan="3">'.$h($t['unavailable']).'</td>';
    $html.='</tr>';
   }
   $html.='</tbody></table></div>';
  }
  return $html.'<p class="small text-muted">'.$h($t['notice']).'</p></div></section>';
 }
}
