<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
final class MonitoringView {
 public static function text(string $lang):array {
  $keys=['title','notice','key','source','metric','operator','threshold','interval','save','refresh','rules','alerts','stop','resume','active','paused','empty','error','saved','next','previous'];
  $t=array_combine($keys,match($lang){
   'ru'=>['Мониторинг показателей','Правила проверяют последние сохранённые данные проекта. Уведомления доступны здесь. Внешние данные автоматически не обновляются, письма не отправляются.','Название правила','Источник','Показатель','Условие','Порог','Интервал, секунд','Сохранить правило','Обновить','Мои правила','Уведомления проекта','Остановить','Возобновить','Активно','Приостановлено','Записей нет','Не удалось выполнить действие. Проверьте данные и доступ.','Сохранено','Далее','Назад'],
   'uk','ua'=>['Моніторинг показників','Правила перевіряють останні збережені дані проєкту. Сповіщення доступні тут. Зовнішні дані автоматично не оновлюються, листи не надсилаються.','Назва правила','Джерело','Показник','Умова','Поріг','Інтервал, секунд','Зберегти правило','Оновити','Мої правила','Сповіщення проєкту','Зупинити','Відновити','Активно','Призупинено','Записів немає','Не вдалося виконати дію. Перевірте дані й доступ.','Збережено','Далі','Назад'],
   default=>['Metric monitoring','Rules evaluate the latest saved project data. Alerts are available here. External data is not refreshed automatically and no email is sent.','Rule name','Source','Metric','Condition','Threshold','Interval, seconds','Save rule','Refresh','My rules','Project alerts','Pause','Resume','Active','Paused','No records','Unable to complete the action. Check input and access.','Saved','Next','Previous']});
  $labels=array_combine(['search','sort','more','loading','state','value','created','measured','next_check','report','asc','desc','shown','stale','metric_first','threshold_first','condition_first','waiting','clicks','impressions','sessions','conversions','queries','shared','rule','show_conditions'],match($lang){
   'ru'=>['Поиск','Сортировка','Показать ещё','Загрузка…','Статус','Значение','Дата уведомления','Дата измерения','Следующая проверка','Отчёт','По возрастанию','По убыванию','Показано','Список изменился. Нажмите «Обновить».','Первый показатель','Первый порог','Первое условие','Нет отчёта','Клики','Показы','Сеансы','Конверсии','Поисковые запросы','Уведомление проекта','Правило','Все условия'],
   'uk','ua'=>['Пошук','Сортування','Показати ще','Завантаження…','Статус','Значення','Дата сповіщення','Дата вимірювання','Наступна перевірка','Звіт','За зростанням','За спаданням','Показано','Список змінився. Натисніть «Оновити».','Перший показник','Перший поріг','Перша умова','Немає звіту','Кліки','Покази','Сеанси','Конверсії','Пошукові запити','Сповіщення проєкту','Правило','Усі умови'],
   default=>['Search','Sort by','Show more','Loading…','Status','Value','Alert date','Measurement date','Next check','Report','Ascending','Descending','Shown','List changed. Select Refresh.','First metric','First threshold','First condition','No report','Clicks','Impressions','Sessions','Conversions','Search queries','Project alert','Rule','All conditions']});
  [$labels['number'],$labels['every'],$labels['seconds']]=match($lang){
   'ru'=>['Номер','Каждые','с'],'uk','ua'=>['Номер','Кожні','с'],default=>['Number','Every','s']};
  $labels['metrics']=array_intersect_key($labels,array_flip(['clicks','impressions','sessions','conversions']));
  $labels['sources']=['gsc'=>'Google Search Console','gsc_queries'=>'GSC · '.$labels['queries'],'ga4'=>'Google Analytics 4'];
  return $t+$labels;
 }
 public static function sorts(string $kind):array {
  return $kind==='rules'?['id'=>'number','name'=>'key','source'=>'source','state'=>'state','metric'=>'metric_first','operator'=>'condition_first','threshold'=>'threshold_first','interval'=>'interval','due'=>'next_check','report'=>'report']:
    ['id'=>'number','date'=>'created','observed'=>'measured','rule'=>'rule','metric'=>'metric','operator'=>'operator','value'=>'value','threshold'=>'threshold','report'=>'report'];
 }
 public static function render(string $lang):string {
  $t=self::text($lang);$e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');ob_start();?>
<section class="panel" id="monitor-panel"><details><summary><?=$e($t['title'])?></summary><p><?=$e($t['notice'])?></p>
<form id="monitor-form" class="filters"><label><?=$e($t['key'])?><input name="rule_key" required maxlength="64" pattern="[a-zA-Z0-9_-]{1,64}"></label>
<label><?=$e($t['source'])?><select name="source_service"><?php foreach($t['sources'] as $value=>$text):?><option value="<?=$value?>"><?=$e($text)?></option><?php endforeach;?></select></label>
<label><?=$e($t['metric'])?><select name="metric"><?php foreach($t['metrics'] as $m=>$name):?><option value="<?=$m?>"><?=$e($name)?></option><?php endforeach;?></select></label>
<label><?=$e($t['operator'])?><select name="operator"><option value="lt">&lt;</option><option value="gt">&gt;</option></select></label>
<label><?=$e($t['threshold'])?><input name="threshold" type="number" min="0" max="1000000000000" step="any" required></label>
<label><?=$e($t['interval'])?><input name="interval_seconds" type="number" min="60" max="86400" step="1" value="3600" required></label><button id="monitor-save"><?=$e($t['save'])?></button></form>
<p id="monitor-message" role="status"></p><button type="button" id="monitor-refresh" class="secondary"><?=$e($t['refresh'])?></button>
<?php foreach(['rules','alerts'] as $kind):$id='monitor-'.$kind;?>
<section class="monitor-list" aria-labelledby="<?=$id?>-title">
 <h3 id="<?=$id?>-title"><?=$e($t[$kind])?></h3>
 <div class="monitor-tools">
  <label><?=$e($t['search'])?><input type="search" maxlength="100" id="<?=$id?>-q" aria-controls="<?=$id?>" autocomplete="off"></label>
  <label><?=$e($t['sort'])?><select id="<?=$id?>-sort" aria-controls="<?=$id?>">
   <?php foreach(self::sorts($kind) as $key=>$label):?><option value="<?=$key?>"><?=$e($t[$label]??$label)?></option><?php endforeach;?>
  </select></label>
  <label class="monitor-direction"><span><?=$e($t['sort'])?> · <?=$e($t[$kind])?></span><select id="<?=$id?>-dir" aria-label="<?=$e($t['sort'].' · '.$t[$kind])?>" aria-controls="<?=$id?>">
    <option value="desc">↓ <?=$e($t['desc'])?></option><option value="asc">↑ <?=$e($t['asc'])?></option>
  </select></label>
 </div>
 <p class="monitor-count" id="<?=$id?>-count" role="status"></p>
 <ul class="monitor-entries" id="<?=$id?>"></ul>
 <div class="monitor-next" id="<?=$id?>-pages">
   <button type="button" class="secondary" aria-controls="<?=$id?>" hidden><svg aria-hidden="true" width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M10 3v13m-6-6 6 6 6-6"/></svg><?=$e($t['more'])?></button>
 </div>
</section>
<?php endforeach;?></details></section>
<?php return (string)ob_get_clean();
 }
}
