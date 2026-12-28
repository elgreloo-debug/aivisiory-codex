<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__."/SerpPanel.php";
final class ProjectAudit {
    public static function render(int $project,string $host,string $lang):void {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        require_once __DIR__.'/ServiceDigest.php';
        try {
            $identity=\AIVisiory\Security\Security::requireIdentity($_SESSION);
            // Reuse the workspace connection when dispatched at top level.
            $connection=($GLOBALS['db']??null) instanceof \PDO ? $GLOBALS['db'] : \AIVisiory\Infrastructure\Db::connect();
            $reports=ServiceDigest::read($connection,$identity['tenant_id'],$identity['user_id'],$project);
            $start=$reports?[]:ServiceDigest::startState($connection,$identity['tenant_id'],$identity['user_id'],$project);
            echo ServiceDigest::render($reports,$project,$lang,$start);
        } catch (\RuntimeException|\InvalidArgumentException|\JsonException $error) {
            // No personal data, query text or credentials in diagnostics.
            $code=(string)$error->getCode();
            error_log('PROJECT_DIGEST_UNAVAILABLE '.get_class($error).' '.(preg_match('/^[A-Z0-9]{1,5}$/D',$code)?$code:'UNKNOWN'));
            echo '<section class="panel" id="report-overview" data-state="unavailable"><p role="alert">',
                $t('Сводка отчётов недоступна. Обновите страницу.','Зведення звітів недоступне. Оновіть сторінку.','Reports unavailable. Reload this page.'),
                '</p><a href="/aivisiory/analysis-workspace?project_id=',$project,'&amp;lang=',htmlspecialchars($lang,ENT_QUOTES,'UTF-8'),'#report-overview">',
                $t('Обновить сводку проекта','Оновити зведення проєкту','Refresh project summary'),'</a></section>';
        }
        if(isset($reports)){
            require_once __DIR__.'/CompletedReviews.php';
            try{
                $reviews=CompletedReviews::recent($connection,$identity['tenant_id'],$identity['user_id'],$project);
                echo CompletedReviews::render($reviews,$project,$lang);
            }catch(\RuntimeException){
                echo '<p role="alert">',$t('Проверки задач недоступны','Перевірки завдань недоступні','Task checks unavailable'),'</p>';
            }
        }
        $safe=htmlspecialchars($host,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $base='/aivisiory/analysis-workspace?project_id='.$project.'&amp;lang='.$lang;
        require_once __DIR__.'/DecisionLab.php';
        $locale=match($lang){'ru'=>0,'uk','ua'=>1,default=>2};
        echo '<section class="panel" id="project-decisions"><h2>'.$t('Что проверить сегодня','Що перевірити сьогодні','What to check today').'</h2>';
        echo '<p>'.$t('Выберите вопрос о сайте. В тестовом режиме доступны примеры и свои данные.','Виберіть питання про сайт. У тестовому режимі доступні приклади та власні дані.','Choose a question. Examples and custom inputs are available in test mode.').'</p>';
        foreach(DecisionLab::NAMES as $number=>$label){
            if($number===25)echo '<details><summary>'.$t('Ещё 5 проверок','Ще 5 перевірок','5 more checks').'</summary>';
            echo '<p><a href="'.$base.'&amp;study='.$number.'">'.explode('|',$label)[$locale].' →</a></p>';
        }
        echo '</details></section>';
        SerpPanel::show($project,$host,$lang);
        ?>
<section class="panel" id="project-audit" data-host="<?=$safe?>" data-project="<?=$project?>">
 <div class="audit-head"><h2><?=$t('Аудит проекта','Аудит проєкту','Project audit')?> · <?=$safe?></h2>
 <strong id="audit-source" role="status"></strong></div>
 <p><?=$t('Демопример вымышленный. Импорт JSON виден только в этой вкладке до обновления страницы. Значения источников не проверены.',
 'Демоприклад вигаданий. Імпорт JSON доступний лише у цій вкладці до оновлення сторінки. Значення джерел не перевірені.',
 'Demo values are fictional. JSON imports stay in this tab until reload. Source values are unverified.')?></p>
 <button type="button" id="audit-csv" disabled><?=$t('Скачать аудит CSV','Завантажити аудит CSV','Download audit CSV')?></button>
 <div id="audit-content"></div>
 <noscript><?=$t('Для просмотра нужен JavaScript','Для перегляду потрібен JavaScript','Enable JavaScript to see metrics')?></noscript>
 <div class="audit-links">
 <a href="<?=$base?>&amp;view=site&amp;research=46">SERP →</a>
 <a href="<?=$base?>&amp;view=site&amp;research=60"><?=$t('Обратные ссылки','Зворотні посилання','Backlinks')?> →</a>
 <a href="<?=$base?>&amp;view=site&amp;research=73">AI Overviews →</a>
 <a id="research-link" href="<?=$base?>&amp;view=site&amp;research=44"><?=$t('Все 49 сервисов','Усі 49 сервісів','All 49 services')?> →</a>
 </div>
 <details><summary><?=$t('Источники и импорт JSON','Джерела та імпорт JSON','Sources & JSON import')?></summary>
 <p><?=$t('DA и Spam Score требуют данных Moz. Link propensity берётся из выгрузки. В инструментах открываются данные проекта. Примеры доступны отдельно.',
 'DA та Spam Score потребують даних Moz. Link propensity береться з експорту. Інструменти використовують дані проєкту. Приклади доступні окремо.',
 'DA and Spam Score require Moz data. Link propensity is supplied by the source. Tools open project reports. Samples are available separately.')?></p>
 <button type="button" id="audit-example"><?=$t('Скачать пример','Завантажити приклад','Download sample')?></button>
 <button type="button" id="audit-reset"><?=$t('Вернуть демо','Повернути демо','Reset demo')?></button>
 <label>JSON · 64 KiB<input type="file" accept=".json,application/json" id="audit-file"></label>
 <p id="audit-error" role="alert"></p></details>
</section>
<script defer src="/aivisiory/assets/js/report-csv.js"></script>
<script defer src="/aivisiory/assets/js/project-audit.js"></script>
<?php
    }
}
