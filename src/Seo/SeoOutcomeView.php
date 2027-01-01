<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Safe HTML fragment to embed alongside recommendations on the same results page. */
final class SeoOutcomeView {
 public static function render(array $outcome,string $locale='en'):string {
  $lang=match($locale){'uk','ua'=>'ua','ru'=>'ru',default=>'en'};
  $t=[
   'en'=>['heading'=>'Results after fixes','fixed'=>'Verified fixes','new'=>'New issues','remaining'=>'Remaining issues','no'=>'Connect Google Search Console / GA4 to see observed traffic and ranking changes','notice'=>'Changes are observed, not proof of causation.','before'=>'Before','after'=>'After','delta'=>'Change','unavailable'=>'Not enough comparable data'],
   'ru'=>['heading'=>'Результаты после исправлений','fixed'=>'Исправления подтверждены','new'=>'Новые проблемы','remaining'=>'Остались проблемы','no'=>'Подключите Google Search Console / GA4, чтобы увидеть изменения трафика и позиций','notice'=>'Изменения показателей не доказывают причинную связь с исправлениями.','before'=>'До','after'=>'После','delta'=>'Изменение','unavailable'=>'Недостаточно сопоставимых данных'],
   'ua'=>['heading'=>'Результати після виправлень','fixed'=>'Виправлення підтверджені','new'=>'Нові проблеми','remaining'=>'Залишилися проблеми','no'=>'Підключіть Google Search Console / GA4, щоб побачити зміни трафіку та позицій','notice'=>'Зміни показників не доводять причинного зв’язку з виправленнями.','before'=>'До','after'=>'Після','delta'=>'Зміна','unavailable'=>'Недостатньо порівнюваних даних']
  ][$lang];
  [$heading,$points,$names]=match($lang){
   'ru'=>['Показатель','п. п.',['Клики','Показы','CTR','Средняя позиция','Сеансы из поиска','Ключевые события','Доход']],
   'ua'=>['Показник','в. п.',['Кліки','Покази','CTR','Середня позиція','Сеанси з пошуку','Ключові події','Дохід']],
   default=>['Metric','pp',['Clicks','Impressions','CTR','Average position','Organic sessions','Key events','Revenue']]
  };
  $metricNames=array_combine(['clicks','impressions','ctr','average_position','organic_sessions','key_events','revenue'],$names);
  $number=static fn(float $n):string=>number_format(round($n,2),2,$lang==='en'?'.':',',' ');
  $numeric=static fn($n):bool=>is_numeric($n)&&is_finite((float)$n);
  $h=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $tech=$outcome['technical']??[];
  // The current report contract uses new_issues. Older callers supplied new.
  $tech['new']=$tech['new_issues']??$tech['new']??null;
  $html='<section class="card shadow-sm my-3" aria-label="'.$h($t['heading']).'"><div class="card-body"><h2 class="h4">'.$h($t['heading']).'</h2><div class="row g-2 mb-3">';
  foreach(['fixed'=>'fixed','new'=>'new','remaining'=>'remaining'] as $key=>$label)$html.='<div class="col-12 col-sm-4"><div class="border rounded p-3"><div class="small text-muted">'.$h($t[$label]).'</div><strong>'.(isset($tech[$key])?(int)$tech[$key]:'—').'</strong></div></div>';
  $html.='</div>';
  $metrics=$outcome['business_metrics']??[];
  if(!$metrics)$html.='<p class="text-muted">'.$h($t['no']).'</p>';
  else{
   $html.='<div class="table-responsive"><table class="table table-sm"><thead><tr>';
   foreach([$heading,$t['before'],$t['after'],$t['delta']] as $cell)$html.='<th scope="col">'.$h($cell).'</th>';
   $html.='</tr></thead><tbody>';
   foreach($metrics as $m){
    $metric=(string)($m['metric']??'');
    $valid=($m['status']??'')==='OBSERVED_CHANGE'&&$numeric($m['before']??null)&&$numeric($m['after']??null)&&$numeric($m['delta']??null);
    $label=($m['source']??'').' · '.($metricNames[$metric]??$metric);
    if($metric==='revenue'&&preg_match('/^[A-Z]{3}$/D',(string)($m['currency']??'')))$label.=' · '.$m['currency'];
    $html.='<tr><th scope="row">'.$h($label).'</th>';
    if($valid){
     $rate=$metric==='ctr';
     foreach(['before','after','delta'] as $key){
      $value=$number((float)$m[$key]*($rate?100:1));
      if($rate)$value.=$key==='delta'?' '.$points:'%';
      if($key==='delta'&&$numeric($m['relative_pct']??null))$value.=' ('.$number((float)$m['relative_pct']).'%)';
      $html.='<td>'.$h($value).'</td>';
     }
    }
    else $html.='<td colspan="3">'.$h($t['unavailable']).'</td>';
    $html.='</tr>';
   }
   $html.='</tbody></table></div>';
  }
  return $html.'<p class="small text-muted">'.$h($t['notice']).'</p></div></section>';
 }
}
