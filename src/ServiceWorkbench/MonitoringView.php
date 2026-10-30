<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
final class MonitoringView {
 public static function text(string $lang):array {
  $keys=['title','notice','key','source','metric','operator','threshold','interval','save','refresh','rules','alerts','stop','resume','active','paused','empty','error','saved','next','previous'];
  return array_combine($keys,match($lang){
   'ru'=>['Мониторинг показателей','Правила проверяют последние сохранённые данные проекта. Уведомления доступны здесь; внешние данные автоматически не обновляются, письма не отправляются.','Название правила','Источник','Показатель','Условие','Порог','Интервал, секунд','Сохранить правило','Обновить','Мои правила','Уведомления проекта','Остановить','Возобновить','Активно','Приостановлено','Записей нет','Не удалось выполнить действие. Проверьте данные и доступ.','Сохранено','Далее','Назад'],
   'uk','ua'=>['Моніторинг показників','Правила перевіряють останні збережені дані проєкту. Сповіщення доступні тут; зовнішні дані автоматично не оновлюються, листи не надсилаються.','Назва правила','Джерело','Показник','Умова','Поріг','Інтервал, секунд','Зберегти правило','Оновити','Мої правила','Сповіщення проєкту','Зупинити','Відновити','Активно','Призупинено','Записів немає','Не вдалося виконати дію. Перевірте дані й доступ.','Збережено','Далі','Назад'],
   default=>['Metric monitoring','Rules evaluate the latest saved project data. Alerts are available here; external data is not refreshed automatically and no email is sent.','Rule name','Source','Metric','Condition','Threshold','Interval, seconds','Save rule','Refresh','My rules','Project alerts','Pause','Resume','Active','Paused','No records','Unable to complete the action. Check input and access.','Saved','Next','Previous']});
 }
 public static function render(string $lang):string {
  $t=self::text($lang);$e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');ob_start();?>
<section class="panel" id="monitor-panel"><details><summary><?=$e($t['title'])?></summary><p><?=$e($t['notice'])?></p>
<form id="monitor-form" class="filters"><label><?=$e($t['key'])?><input name="rule_key" required maxlength="64" pattern="[a-zA-Z0-9_-]{1,64}"></label>
<label><?=$e($t['source'])?><select name="source_service"><option value="gsc">GSC</option><option value="gsc_queries">GSC Queries</option><option value="ga4">GA4</option></select></label>
<label><?=$e($t['metric'])?><select name="metric"><?php foreach(['clicks','impressions','sessions','conversions'] as $m):?><option><?=$e($m)?></option><?php endforeach;?></select></label>
<label><?=$e($t['operator'])?><select name="operator"><option value="lt">&lt;</option><option value="gt">&gt;</option></select></label>
<label><?=$e($t['threshold'])?><input name="threshold" type="number" min="0" max="1000000000000" step="any" required></label>
<label><?=$e($t['interval'])?><input name="interval_seconds" type="number" min="60" max="86400" step="1" value="3600" required></label><button id="monitor-save"><?=$e($t['save'])?></button></form>
<p id="monitor-message" role="status"></p><button type="button" id="monitor-refresh" class="secondary"><?=$e($t['refresh'])?></button>
<h3><?=$e($t['rules'])?></h3><ul class="records" id="monitor-rules"></ul><nav class="pagination" id="monitor-rules-pages"></nav>
<h3><?=$e($t['alerts'])?></h3><ul class="records" id="monitor-alerts"></ul><nav class="pagination" id="monitor-alerts-pages"></nav></details></section>
<?php return (string)ob_get_clean();
 }
}
