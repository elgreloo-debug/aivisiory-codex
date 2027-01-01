<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/Text.php';

/** Customer-facing copy. The registry does not assert provider connectivity or change analysis evidence. */
final class ServicePageCopy
{
    private static function registry():array
    {
        static $rows=null;
        return $rows??=json_decode((string)file_get_contents(__DIR__.'/../../config/service_page_copy.json'),true,32,JSON_THROW_ON_ERROR);
    }

    public static function locale(string $lang):string
    {
        return match($lang){'ru'=>'ru','uk','ua'=>'uk',default=>'en'};
    }

    public static function labels(string $lang):array
    {
        $keys=['about','input','sources','local','google','google_note','external','provider_note','php_mail','results','conclusion','needs','partial','no_recs','recommendations','recheck','next','related','plan','original','no_metrics'];
        return array_combine($keys,match(self::locale($lang)){
            'ru'=>['Что это и для чего','Анализ: необходимые данные','Источники данных и подключения','Локальная проверка предоставленных данных','Открыть подключения Google','Наличие доступа и выбор ресурса проверяются в статистике проекта. Импорт в этот сервис выполняется отдельно.','Внешний источник','В этом локальном режиме используйте выгрузку или наблюдения. Подключение и платный запуск не подтверждены.','Почта через PHP mail() на хостинге. Доставка уведомлений не проверена.','Результаты и оценки','Выводы','Недостаточно данных или требуется источник. Не делайте вывод об исправности по отсутствию результатов.','Вывод относится только к измеренной части предоставленных данных. Рекомендаций в отчёте: %d.','Рекомендаций по предоставленным данным нет. Это не подтверждает отсутствие проблем.','Как решить каждую проблему','Перепроверить','Что делать дальше','Связанные сервисы','Открыть план проекта по отчёту','Исходные сведения, импортированные тексты и отдельные исторические рекомендации могут быть сохранены на языке оригинала.','Числовых показателей в этом отчёте нет.'],
            'uk'=>['Що це і для чого','Аналіз: необхідні дані','Джерела даних і підключення','Локальна перевірка наданих даних','Відкрити підключення Google','Наявність доступу й вибір ресурсу перевіряються у статистиці проєкту. Імпорт до цього сервісу виконується окремо.','Зовнішнє джерело','У цьому локальному режимі використовуйте вивантаження або спостереження. Підключення та платний запуск не підтверджено.','Пошта через PHP mail() на хостингу. Доставку сповіщень не перевірено.','Результати й оцінки','Висновки','Недостатньо даних або потрібне джерело. Не робіть висновок про справність за відсутності результатів.','Висновок стосується лише виміряної частини наданих даних. Рекомендацій у звіті: %d.','Рекомендацій за наданими даними немає. Це не підтверджує відсутність проблем.','Як вирішити кожну проблему','Перевірити повторно','Що робити далі','Пов’язані сервіси','Відкрити план проєкту за звітом','Вихідні відомості, імпортовані тексти й окремі історичні рекомендації можуть зберігатися мовою оригіналу.','Числових показників у цьому звіті немає.'],
            default=>['What it is and why it matters','Analysis: required inputs','Data sources and connections','Local checks of supplied data','Open Google connections','Check access and select the property in project statistics. Import into this tool separately.','External source','Use an export or observations in this local mode. Connection and paid dispatch are not verified.','Email via PHP mail() on the host. Notification delivery is unverified.','Results and assessments','Conclusions','More data or a source is required. Missing results do not establish that everything is healthy.','This conclusion covers only the measured portion of the supplied data. Recommendations in this report: %d.','No recommendations from supplied data. This does not establish that there are no issues.','How to address each issue','Recheck','What to do next','Related services','Open the project plan for this report','Source material, imported text and some historical recommendations may remain in their original language.','This report contains no numeric metrics.']
        });
    }

    public static function codeLabels(string $lang):array
    {
        $keys=['PASS','ISSUE','NEEDS_REVIEW','NOT_MEASURED','NOT_APPLICABLE','critical','high','medium','low','OPEN','RESOLVED','NOT_ASSESSED','NOT_ESTIMATED','REQUIRES_REVIEW','UNKNOWN_NOT_ZERO','QUOTE_REQUIRED','DISABLED_UNPRICED','NOT_BILLABLE','SOURCE_PERIOD_NOT_PROVIDED','USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED','SERVER_RECORD_WITH_ORIGINAL_SOURCE_LIMITS'];
        return array_combine($keys,match(self::locale($lang)){
            'ru'=>['Проверка пройдена','Проблема','Нужна проверка','Не измерено','Не применимо','Критическая','Высокая','Средняя','Низкая','Открыта','Устранена','Не оценено','Не рассчитано','Требуется проверка','Стоимость неизвестна','Требуется подтверждение цены','Платный запуск отключён','Без списания','Период источника не указан','Предоставленные данные не проверены независимо','Сохранённая запись с ограничениями исходного источника'],
            'uk'=>['Перевірку пройдено','Проблема','Потрібна перевірка','Не виміряно','Не застосовується','Критична','Висока','Середня','Низька','Відкрита','Усунена','Не оцінено','Не розраховано','Потрібна перевірка','Вартість невідома','Потрібне підтвердження ціни','Платний запуск вимкнено','Без списання','Період джерела не вказано','Надані дані не перевірено незалежно','Збережений запис з обмеженнями початкового джерела'],
            default=>['Passed','Issue','Needs review','Not measured','Not applicable','Critical','High','Medium','Low','Open','Resolved','Not assessed','Not estimated','Requires review','Cost unknown','Quote confirmation required','Paid dispatch disabled','No charge','Source period not supplied','Supplied data not independently verified','Saved record subject to original source limitations']
        });
    }

    public static function code(string $value,string $lang):string
    {
        return self::codeLabels($lang)[$value]??$value;
    }

    public static function forService(string $id,string $lang):?array
    {
        $entry=self::registry()[$id]??null;
        if(!$entry)return null;
        $locale=self::locale($lang);
        return $entry[$locale]+['sources'=>$entry['sources'],'related'=>$entry['related']];
    }

    public static function all(string $lang):array
    {
        $out=[];
        foreach(self::registry() as $id=>$_)$out[$id]=self::forService($id,$lang);
        return $out;
    }

    private static function e(string $text):string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function serviceUrl(int $project,string $lang,string $id,int $urlId=0):string
    {
        Catalog::get($id);
        return '/aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$project,'lang'=>self::locale($lang),'focus_service'=>$id]+($urlId>0?['url_id'=>$urlId]:[])).'#service-workbench';
    }

    public static function sources(array $sources,int $project,string $lang):string
    {
        $t=self::labels($lang);$out='<ul>';
        $names=['gsc'=>'Google Search Console','ga4'=>'Google Analytics 4','dataforseo'=>'DataForSEO','ai'=>'AI / Groq','pagespeed'=>'PageSpeed Insights'];
        $google=false;$external=false;
        foreach($sources as $source){
            if($source==='local')$out.='<li>'.self::e($t['local']).'</li>';
            elseif($source==='php_mail')$out.='<li>'.self::e($t['php_mail']).'</li>';
            elseif(isset($names[$source])){
                $out.='<li>'.self::e($t['external'].': '.$names[$source]).'</li>';
                if(in_array($source,['gsc','ga4'],true))$google=true;else $external=true;
            }
        }
        $out.='</ul>';
        if($google){
            if($project>0)$out.='<a class="button secondary" href="'.self::e('/aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$project,'lang'=>self::locale($lang),'google'=>1])).'">'.self::e($t['google']).'</a>';
            $out.='<p class="muted">'.self::e($t['google_note']).'</p>';
        }
        if($project>0&&in_array('pagespeed',$sources,true))$out.='<a class="button secondary" href="#pagespeed-connect">Google PageSpeed Insights</a>';
        if($external)$out.='<p class="muted">'.self::e($t['provider_note']).'</p>';
        return $out;
    }

    public static function intro(string $id,int $project,string $lang):string
    {
        $copy=self::forService($id,$lang);
        if(!$copy)return '';
        $t=self::labels($lang);
        return '<h3>'.self::e(Catalog::title($id,$lang)).'</h3><p class="av-help-subtitle">'.self::e($copy['about']).'</p>'
            .'<details open class="av-help-note"><summary>'.self::e($t['about']).'</summary><p>'.self::e($copy['purpose']).'</p><p><strong>'.self::e($t['next']).'</strong> '.self::e($copy['next']).'</p></details>'
            .'<h4>'.self::e($t['input']).'</h4><p>'.self::e($copy['input']).'</p><h4>'.self::e($t['sources']).'</h4>'
            .self::sources($copy['sources'],$project,$lang);
    }

    public static function conclusion(array $r,string $lang,?int $total=null):string
    {
        $t=self::labels($lang);
        $needs=in_array($r['status']??null,['NEEDS_DATA','NEEDS_CONNECTION'],true)||!empty($r['detail']['data_quality']['recommendations_suppressed']);
        return '<section class="service-conclusion"><h4>'.self::e($t['conclusion']).'</h4><p>'
            .self::e($needs?$t['needs']:sprintf($t['partial'],$total??count($r['recommendations']??[]))).'</p>'
            .'</section>';
    }

    public static function related(string $id,int $project,string $lang,int $urlId=0,bool $hasJourney=false):string
    {
        $copy=self::forService($id,$lang);
        if(!$copy||$project<1)return '';
        $t=self::labels($lang);$out='<section class="service-related">'.($hasJourney?'':'<h4>'.self::e($t['next']).'</h4><p>'.self::e($copy['next']).'</p>').'<h4>'.self::e($t['related']).'</h4><ul>';
        foreach($copy['related'] as $other){
            $otherCopy=self::forService($other,$lang);
            $out.='<li><a href="'.self::e(self::serviceUrl($project,$lang,$other,$urlId)).'">'.self::e(Catalog::title($other,$lang)).'</a>'
                .($otherCopy?' — '.self::e($otherCopy['about']):'').'</li>';
        }
        return $out.'</ul></section>';
    }

    public static function journey(array $guide,int $project,string $lang,int $report):string
    {
        if($project<1)return '';
        [$title,$plan,$previous,$missing,$measured]=$guide['labels'];
        $t=self::labels($lang);
        $out='<section class="service-next"><h4>'.self::e($title).'</h4>';
        if(!empty($guide['problem']))$out.='<strong data-brief-role="problem">'.self::e($guide['problem']).'</strong>';
        $out.='<p data-brief-role="action">'.self::e($guide['action']).'</p><p data-brief-role="verification">'.self::e($guide['tip']).'</p>';
        if(!empty($guide['previous'])){
            $out.='<a href="'.self::e(Text::link($project,$lang,(int)$guide['previous']).'#service-content').'">'.self::e($previous.' #'.$guide['previous']).'</a>'
                .'<p>'.self::e(empty($guide['changes'])?$missing:$measured).'</p>';
            if(!empty($guide['changes'])){
                $out.='<ul>';foreach($guide['changes'] as $line)$out.='<li>'.self::e($line).'</li>';$out.='</ul>';
            }
        }
        $upload=$guide['export_upload']??null;
        $anchor=!empty($guide['export_ga_table'])?'#ga4-table':(empty($guide['export_links'])?'#standard-google-export':'#gsc-external-links');
        if(!empty($guide['export_gsc_table']))$anchor='#gsc-table';
        $target=$upload?Text::link($project,$lang).$anchor:Text::link($project,$lang,$report).'#service-workbench';
        $out.='<div class="line"><a href="'.self::e($target).'">'.self::e($upload??$t['recheck']).'</a>';
        if(empty($guide['needs_data'])&&!empty($guide['problem']))$out.='<a href="'.self::e(self::planUrl($project,$lang,$report)).'">'.self::e($plan).' →</a>';
        return $out.'</div></section>';
    }

    public static function planUrl(int $project,string $lang,int $report):string
    {
        return '/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'lang'=>self::locale($lang),'plan'=>1,'from_report'=>$report]).'#service-step';
    }
}
