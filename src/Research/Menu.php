<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/Help.php';
require_once __DIR__.'/../Seo/FactorGuide.php';

final class Menu {
    /** UI priority only. No effect on service IDs, pricing or issue severity. */
    private const GROUPS=[
        ['Технический аудит и индексация','Технічний аудит та індексація','Crawl & indexing',
            'page_seo technical_seo indexability robots_sitemap broken_links internal_links pagespeed mobile schema images',[]],
        ['Трафик и потери','Трафік і втрати','Traffic & losses',
            'gsc ga4 decline_detection gsc_queries ctr_opportunities conversion_opportunities growth_opportunities',[58,59,72,87,91]],
        ['Позиции и семантика','Позиції та семантика','Rankings & keywords',
            'rank_tracking ranking_opportunities keyword_recommendations keyword_research cannibalization search_intent',[44,45,46,57,52,53,54,55,56,81]],
        ['Конкуренты и контент','Конкуренти та контент','Competitors & content',
            'competitor_analysis content_gaps content metadata ai_page_analysis',[47,48,49,50,51,71,82,83,84,85,86]],
        ['Ссылки и авторитет','Посилання й авторитет','Links & authority','backlinks',[60,61,62,63,64,65,66,67,68,69,70]],
        ['Видимость в ИИ · GEO','Видимість у ШІ · GEO','AI visibility · GEO','geo_readiness ai_mentions',[73,74,88]],
        ['Действия и проверка','Дії й перевірка','Actions & impact',
            'action_plan fix_verification post_fix_impact revenue_attribution seo_copilot',[89,90,92]],
        ['Локальное SEO и реклама','Локальне SEO та реклама','Local SEO & ads','',[78,79,80,75,76,77]],
        ['Мониторинг и отчёты','Моніторинг і звіти','Monitoring & reports','monitoring history reports',[]],
    ];
    public static function groups(string $lang):array {
        $labels=['ru'=>0,'uk'=>1,'ua'=>1,'en'=>2];
        $groups=[];
        foreach(self::GROUPS as $i=>$g){
            $groups[]=[($i+1).'. '.$g[$labels[$lang]],$g[3]?explode(' ',$g[3]):[],$g[4]];
        }
        return $groups;
    }
    /** Same catalog as the workspace. Only public labels and stable keys, never client data. */
    public static function directory(string $lang):array {
        require_once __DIR__.'/Study.php';
        require_once __DIR__.'/DecisionLab.php';
        $lang=$lang==='ua'?'uk':$lang;
        $index=match($lang){'ru'=>0,'uk'=>1,default=>2};
        $catalog=\AIVisiory\ServiceWorkbench\Catalog::all();
        $labs=json_decode(file_get_contents(__DIR__.'/../../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
        $sections=[];
        foreach(self::groups($lang) as [$title,$services,$numbers]){
            $entries=[];
            foreach($services as $key){
                $entry=$catalog[$key];
                $entries[]=['kind'=>isset($entry['parent_id'])?'feature':'service','id'=>$key,
                    'name'=>\AIVisiory\ServiceWorkbench\Catalog::title($key,$lang,$catalog),
                    'sources'=>\AIVisiory\ServiceWorkbench\ServicePageCopy::forService($key,$lang)['sources']??[]];
            }
            foreach($numbers as $n)$entries[]=['kind'=>'research','id'=>$n,'name'=>$labs[$n][$lang]];
            $sections[]=['title'=>$title,'entries'=>$entries];
        }
        foreach([
            [['Исследования и импорт','Дослідження та імпорт','Research and imports'],Study::TYPES],
            [['Бизнес-задачи','Бізнес-завдання','Business questions'],DecisionLab::NAMES]
        ] as [$head,$types]){
            $entries=[];
            foreach($types as $id=>$names)$entries[]=['kind'=>'study','id'=>$id,'name'=>explode('|',$names)[$index]];
            $sections[]=['title'=>$head[$index],'entries'=>$entries];
        }
        return $sections;
    }
    public static function display(int $project,string $lang,array $catalog,int $urlId=0):void {
        $demo=json_decode(file_get_contents(__DIR__.'/../../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
        $base='/aivisiory/analysis-workspace?project_id='.$project.'&amp;lang='.$lang;
        $e=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk','ua'=>$uk,default=>$en};
        $label=$t('Сервисы по приоритету','Сервіси за пріоритетом','Services by priority');
        $tiers=[
            1=>$t('Сначала проверить','Перевірити насамперед','Check first'),
            2=>$t('Найти точки роста','Знайти можливості зростання','Find opportunities'),
            3=>$t('Проверить результат','Перевірити результат','Verify results'),
        ];
        $primary=count(array_filter($catalog,static fn($r)=>!isset($r['parent_id'])));
        $factors=json_decode(file_get_contents(__DIR__.'/../../config/factors.json'),true,16,JSON_THROW_ON_ERROR);
        $ids=$urlId>0?'&amp;url_id='.$urlId:'';
        ?>
<nav id="seo-menu" aria-label="<?=$label?>">
<details><summary><?=$label?> <span class="menu-total"><?=$primary?> · <?=$t('основных','основних','core')?></span></summary>
<p class="menu-purpose"><?=$t('Выберите задачу для текущей страницы. Открытие сервиса не запускает платный анализ.',
    'Виберіть завдання для поточної сторінки. Відкриття сервісу не запускає платний аналіз.',
    'Choose a task for this page. Opening a service does not start a paid analysis.')?></p>
<div class="menu-steps" id="menu-steps" hidden role="group" aria-label="<?=$label?>">
<?php foreach([0=>$t('Все','Усі','All')]+$tiers as $num=>$name):?>
<button type="button" data-tier="<?=$num?>" aria-pressed="<?=$num?'false':'true'?>"><?=$num?$num.' · ':''?><?=$name?></button>
<?php endforeach?>
</div>
<label for="menu-kind" hidden><?=$t('Показывать','Показувати','Show')?>
<select id="menu-kind">
<option value="all"><?=$t('Все инструменты','Усі інструменти','All tools')?></option>
<option value="core"><?=$t('Основные сервисы','Основні сервіси','Core services')?> · <?=$primary?></option>
<option value="feature"><?=$t('Вложенные функции','Вкладені функції','Additional features')?> · <?=count($catalog)-$primary?></option>
<option value="project"><?=$t('Анализ проекта','Аналіз проєкту','Project tools')?> · <?=count($demo)?></option>
</select></label>
<label for="service-search" hidden><?=match($lang){'ru'=>'Найти сервис','uk'=>'Знайти сервіс',default=>'Find a service'}?>
<input id="service-search" type="search" maxlength="80" placeholder="GSC, GA4, GEO…" autocomplete="off"></label>
<span id="service-count" role="status"></span>
<div class="seo-groups">
<?php foreach(self::groups($lang) as $index=>[$group,$core,$labs]):
    $tier=match($index){0=>1,6,8=>3,default=>2};
?>
<div data-group-tier="<?=$tier?>"><h3><span><?=$tiers[$tier]?></span><?=$e($group)?></h3>
<?php foreach($core as $key):?>
<a data-service="<?=$e($key)?>" data-kind="<?=isset($catalog[$key]['parent_id'])?'feature':'core'?>" href="<?=$base?><?=$ids?>&amp;focus_service=<?=$e($key)?>#service-workbench"><?=$e($catalog[$key]['title_'.$lang]??$catalog[$key]['title_ru'])?><?php if(isset($catalog[$key]['parent_id'])):?><small> · <?=$t('Функция','Функція','Feature')?></small><?php endif?></a>
<?php endforeach?>
<?php foreach($labs as $n):?>
<a data-kind="project" data-demo="<?=$n?>" href="<?=$base?>&amp;research=<?=$n?>"><?=$e($demo[$n][$lang])?> <small>DEMO</small></a>
<?php endforeach?>
</div>
<?php endforeach?>
</div></details></nav>
<details id="page-factor-index" class="panel">
<summary><?=$t('Все факторы страницы','Усі фактори сторінки','All page factors')?> <span class="menu-total"><?=count($factors)?></span></summary>
<p id="factor-page-name" dir="auto"></p>
<p id="factor-page-note" role="status"><?=$t('Каталог проверок. Для результатов нужна сохранённая проверка страницы.',
    'Каталог перевірок. Для результатів потрібна збережена перевірка сторінки.',
    'Check catalog. Results require a saved page check.')?></p>
<div class="factor-links"><a id="factor-run" href="<?=$urlId?'#check-page':'#page-intake'?>"><?=$t('Перейти к проверке','Перейти до перевірки','Go to page check')?></a>
<a id="factor-open" hidden><?=$t('Открыть доказательства','Відкрити докази','Open evidence')?></a></div>
<div class="factor-tools" hidden>
<label><?=$t('Найти фактор','Знайти фактор','Find a factor')?><input type="search" id="factor-lookup" placeholder="A01, HTTP, CTR…" maxlength="80" autocomplete="off"></label>
<label><?=$t('Результат','Результат','Result')?><select id="factor-state" disabled>
<option value="all"><?=$t('Все факторы','Усі фактори','All factors')?></option>
<option value="NEEDS_REVIEW"><?=$t('Проверить вручную','Перевірити вручну','Review needed')?></option>
<option value="OBSERVED"><?=$t('Есть данные','Є дані','Observed')?></option>
<option value="NOT_MEASURED"><?=$t('Нет измерения','Немає вимірювання','Not measured')?></option>
</select></label>
</div>
<p id="factor-matches" role="status"></p>
<p id="factor-input-guide" hidden></p>
<script type="application/json" id="factor-input-data"><?=json_encode(\AIVisiory\Seo\FactorGuide::routes($lang),JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?></script>
<ol id="factor-index-rows"></ol>
<script type="application/json" id="factor-index-data"><?=json_encode(array_column($factors,'Factor','ID'),JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?></script>
<noscript><ol><?php foreach($factors as $f):?><li><?=$e($f['ID'].' · '.$f['Factor'])?></li><?php endforeach?></ol></noscript>
</details>
<?php
    }
}
