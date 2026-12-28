<?php
declare(strict_types=1);
namespace AIVisiory\Research;

require_once __DIR__.'/../ServiceWorkbench/ServicePageCopy.php';
use AIVisiory\ServiceWorkbench\ServicePageCopy;

final class Help {
    public static function labels(string $lang):array {
        return match($lang){
            'ru'=>['Что это такое и что это даст','Как исправить ошибку или проблему'],
            'uk','ua'=>['Що це і що це дасть','Як виправити помилку або проблему'],
            default=>['What this means and why it matters','How to fix the issue']
        };
    }
    public static function about(string $lang,int|string $key):string {
        if(is_string($key)&&($copy=ServicePageCopy::forService($key,$lang)))return $copy['about'];
        $group=is_int($key)?match(true){
            in_array($key,[73,74,88])=>'ai',in_array($key,[51,82,83,84,85,86])=>'content',
            in_array($key,[48,72,87,91])=>'money',$key<=59=>'serp',$key<=70=>'links',
            $key===71=>'content',$key<=77=>'ads',$key<=80=>'local',$key===81=>'serp',default=>'action'
        }:match($key){
            'gsc','keyword_research','cannibalization','gsc_queries','rank_tracking','ranking_opportunities','ctr_opportunities','search_intent','keyword_recommendations','competitor_analysis'=>'serp',
            'internal_links','broken_links','backlinks'=>'links',
            'ai_mentions','geo_readiness'=>'ai',
            'content','content_gaps','metadata','ai_page_analysis'=>'content',
            'ga4','conversion_opportunities','revenue_attribution'=>'money',
            'decline_detection','history','monitoring','post_fix_impact','reports'=>'trend',
            'action_plan','seo_copilot','fix_verification','growth_opportunities'=>'action',
            default=>'tech'
        };
        $line=match($group){
            'serp'=>'Запросы и позиции показывают, как сайт находят в поиске. Сравнивайте один регион и устройство, чтобы выбрать страницы для улучшения.|Запити й позиції показують, як знаходять сайт. Порівнюйте один регіон і пристрій для вибору сторінок.|Search queries and ranks show how users find the site. Compare one region and device to prioritize pages.',
            'links'=>'Ссылки связывают страницы и домены. Проверьте источник и адрес перехода, чтобы вернуть потерянные переходы. Оценка не является санкцией.|Посилання пов’язують сторінки й домени. Перевірте джерело та адресу, щоб відновити переходи. Оцінка не є санкцією.|Links connect pages and sites. Review source and destination to restore lost visits. A score does not prove a penalty.',
            'ai'=>'Упоминание показывает, что бренд назван. Цитата содержит ссылку. Сравните источники, чтобы понять, где не хватает подтверждающих материалов.|Згадка називає бренд, цитата містить посилання. Звірте джерела, щоб знайти прогалини в матеріалах.|Mentions name a brand. Citations link to it. Compare sources to identify missing supporting material.',
            'content'=>'Сопоставьте содержание страницы с вопросами аудитории. Так проще выбрать, что дописать и где обновить факты.|Зіставте зміст із запитами аудиторії, щоб вибрати теми й оновити факти.|Match page content to audience questions to decide what to expand or update.',
            'money'=>'Сопоставьте спрос, трафик и цели бизнеса, чтобы сравнить варианты вложений. Расчётные значения не гарантируют выручку.|Порівняйте попит, трафік і цілі бізнесу для вибору інвестицій. Оцінки не гарантують дохід.|Compare demand, visits and goals to prioritize investments. Estimates do not guarantee revenue.',
            'ads'=>'Это рекламная выдача. Сравните запросы и предложения, чтобы выбрать темы для теста. Расходы конкурента неизвестны.|Це рекламна видача. Порівняйте запити й пропозиції для тесту. Витрати конкурента невідомі.|Compare paid placements and offers to plan a test. Competitor spend is unknown.',
            'local'=>'Локальные результаты зависят от места поиска. Проверьте район и отзывы, чтобы улучшить карточку компании.|Місце пошуку впливає на результати. Перевірте район та відгуки, щоб поліпшити картку.|Local results vary by location. Compare neighborhoods and feedback to improve the listing.',
            'trend'=>'Сравнение периодов помогает заметить изменения и проверить результат работы. Само изменение не доказывает причину.|Порівняння періодів допомагає помітити зміни й оцінити результат. Зміна не доводить причину.|Compare equivalent periods to track changes and evaluate fixes. A change alone cannot establish cause.',
            'action'=>'План связывает наблюдения с задачами. Выберите приоритет и зафиксируйте исходную метрику для повторной проверки.|План пов’язує спостереження із завданнями. Виберіть пріоритет і запишіть метрику для перевірки.|The plan turns observations into tasks. Choose a priority and save a baseline for rechecking.',
            default=>'Проверка показывает, что мешает загрузке или обработке страницы. Исправляйте подтверждённые препятствия и повторяйте замер.|Перевірка показує перешкоди для завантаження чи обробки сторінки. Виправте їх і повторіть вимір.|Checks identify obstacles to loading and processing a page. Address confirmed issues and retest.'
        };
        return explode('|',$line)[['ru'=>0,'uk'=>1,'ua'=>1,'en'=>2][$lang]??2];
    }

    public static function fix(Reports $s,int $id,array $rows):?string {
        if(!$rows)return null;
        $t=static fn(...$texts)=>$s->t(implode('|',$texts));
        return match(true){
            $id===67=>'P1 · '.$rows[0][1].' · HTTP '.$rows[0][2].' · '.$t('Проверьте перенос. Верните страницу или задайте 301 на соответствующий URL. Проверьте конечный ответ 200 и переход от донора.','Перевірте перенесення. Відновіть сторінку або налаштуйте 301 на відповідний URL. Перевірте відповідь 200 й перехід.','Check for a move. Restore the page or redirect to an equivalent URL. Verify a 200 and a working referral.'),
            $id===64=>'P2 · '.$rows[0][0].' · '.$t('Проверьте анкор вручную. При платном размещении запросите rel=sponsored и перепроверьте разметку. Не отклоняйте ссылки по одному признаку.','Перевірте анкор. Для платного посилання попросіть rel=sponsored і перевірте розмітку. Однієї ознаки замало для відхилення.','Review the anchor. For paid placement request rel=sponsored and verify markup. Do not disavow based on one signal.'),
            $id===51=>'P2 · '.$rows[0][0].' · '.$t('Сравните ответы в первой десятке. Дополните посадочную страницу недостающими фактами. Через месяц сравните позицию в том же регионе.','Порівняйте відповіді у десятці. Доповніть сторінку фактами. За місяць перевірте позицію в тому самому регіоні.','Compare top ten answers. Add missing facts to the landing page. Recheck the same market in a month.'),
            $id===80&&min(array_column($rows,0))<=2=>'P2 · Velo · '.$t('Изучите отзывы с оценкой до двух звёзд. Проверьте сроки доставки и ответьте клиентам. Сравните новые отзывы через месяц.','Перевірте відгуки до двох зірок та строки доставки. Дайте відповідь і порівняйте нові відгуки за місяць.','Review low ratings and delivery times. Reply to customers and compare new feedback next month.'),
            $id===44&&$rows[6][1]>$rows[5][1]=>'P2 · '.$s->ideas[$s->q]['keyword'].' · '.$t('Сверьте выдачу и изменения URL. До правок проверьте, сохраняется ли падение неделю.','Звірте видачу та зміни URL. Перед змінами перевірте, чи триває падіння тиждень.','Compare search results and URL changes. Confirm the drop persists for a week before editing.'),
            default=>null
        };
    }
}
