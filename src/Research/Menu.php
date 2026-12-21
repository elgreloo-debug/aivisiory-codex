<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/Help.php';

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
    public static function display(int $project,string $lang,array $catalog):void {
        $demo=json_decode(file_get_contents(__DIR__.'/../../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
        $base='/aivisiory/analysis-workspace?project_id='.$project.'&amp;lang='.$lang;
        $e=static fn($s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $label=match($lang){'ru'=>'Сервисы по приоритету SEO','uk'=>'Сервіси за пріоритетом SEO',default=>'Services by SEO priority'};
        ?>
<nav id="seo-menu" aria-label="<?=$label?>">
<details><summary><?=$label?></summary>
<label for="service-search" hidden><?=match($lang){'ru'=>'Найти сервис','uk'=>'Знайти сервіс',default=>'Find a service'}?>
<input id="service-search" type="search" maxlength="80" placeholder="GSC, GA4, GEO…" autocomplete="off"></label>
<span id="service-count" role="status"></span>
<div class="seo-groups">
<?php foreach(self::groups($lang) as [$group,$core,$labs]):?>
<div><h3><?=$e($group)?></h3>
<?php foreach($core as $key):?>
<a data-service="<?=$e($key)?>" href="<?=$base?>&amp;focus_service=<?=$e($key)?>#service-workbench"><?=$e($catalog[$key]['title_'.$lang]??$catalog[$key]['title_ru'])?></a>
<?php endforeach?>
<?php foreach($labs as $n):?>
<a data-demo="<?=$n?>" href="<?=$base?>&amp;research=<?=$n?>"><?=$e($demo[$n][$lang])?> <small>DEMO</small></a>
<?php endforeach?>
</div>
<?php endforeach?>
</div></details></nav>
<?php
    }
}
