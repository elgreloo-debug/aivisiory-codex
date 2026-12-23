<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** A shortlist derived from the full, validated study, before SQL sorting and paging. */
final class StudyFocus
{
    public static function select(int $type,array $rows):array
    {
        [$test,$tip]=match($type) {
            10=>[fn($r)=>$r['conflict']||$r['pages']>1,
                'Сравните URL по одному запросу. Проверьте намерение до объединения страниц.|Зіставте URL за одним запитом. Перевірте намір до об’єднання сторінок.|Compare URLs for the same query. Check intent before merging pages.'],
            11=>[fn($r)=>$r['conflict']===true,
                'Сверьте утверждение ИИ с эталоном и проверьте источник перед правкой.|Звірте твердження ШІ з еталоном і перевірте джерело перед зміною.|Compare AI claims to approved facts and check the source before editing.'],
            12=>[fn($r)=>!empty($r['quality'])||$r['classification']==='unverified agent'||($r['status']??0)>=400,
                'Проверьте ограничения GA4, ошибки HTTP и подлинность робота. Запрос робота не подтверждает цитирование.|Перевірте обмеження GA4, помилки HTTP і справжність робота. Запит робота не доводить цитування.|Check GA4 limitations, HTTP errors and bot identity. A crawl does not prove citation.'],
            13=>[fn($r)=>$r['action']!=='monitor',
                'Перепроверьте источник и целевой URL перед восстановлением ссылки.|Перевірте джерело й цільовий URL перед відновленням посилання.|Recheck the source and target URL before recovering the link.'],
            14=>[fn($r)=>$r['alert'],
                'Сравните сдвиг относительно конкурента в том же регионе и на том же устройстве.|Зіставте зміну щодо конкурента в тому ж регіоні й на тому ж пристрої.|Review changes versus the competitor in the same region and device group.'],
            15=>[fn($r)=>$r['model']==='net'&&$r['amount']<=0,
                'Проверьте возвраты по URL. Сравнивайте суммы в одной валюте.|Перевірте повернення за URL. Порівнюйте суми в одній валюті.|Check refunds per URL. Compare amounts within one currency.'],
            16=>[fn($r)=>$r['action']!=='monitor'||($r['lowProfit']??$r['low'])<0,
                'Проверьте полноту данных, сезонную базу и риск убытка в нижнем сценарии.|Перевірте повноту даних, сезонну базу й ризик збитку в нижньому сценарії.|Check completeness, seasonal baseline and downside risk.'],
            17=>[fn($r)=>$r['effect']<0,
                'Изменение ниже контрольного. Проверьте направление метрики и сопоставимость групп.|Зміна нижча за контрольну. Перевірте напрям показника й порівнюваність груп.|Change below control. Check metric direction and group comparability.'],
            18=>[fn($r)=>$r['action']!=='match',
                'Проверьте отсутствующие карточки и расхождения с эталоном филиала.|Перевірте відсутні картки й розбіжності з еталоном філії.|Check missing listings and differences from branch records.'],
            19=>[fn($r)=>$r['stage']!=='reviewed',
                'Проверьте черновики ответов. Начните с низких оценок.|Перевірте чернетки відповідей. Почніть з низьких оцінок.|Review pending responses, starting with low ratings.'],
            20=>[fn($r)=>!$r['own']&&$r['gap']>0,
                'Изучите конкурентов, которые выше вас в той же точке карты.|Перегляньте конкурентів, які випереджають вас у цій точці карти.|Review competitors ahead of you at the same map point.'],
            default=>[null,'']
        };
        return [$test?array_values(array_filter($rows,$test)):[],$tip];
    }
}
