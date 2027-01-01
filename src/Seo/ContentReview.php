<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\Crawl\UrlReference;
use AIVisiory\ServiceWorkbench\Input;
require_once __DIR__.'/HtmlTextEvidence.php';
require_once __DIR__.'/QueryReview.php';
require_once __DIR__.'/PageObservations.php';
require_once __DIR__.'/MarketReview.php';
require_once __DIR__.'/EditorialReview.php';
require_once __DIR__.'/../ServiceWorkbench/Input.php';

/** Bounded static review. Only the selected page is parsed, other sources are declared lists. */
final class ContentReview
{
    private const TIPS=[
        'A33'=>['Check inspection URL.','Проверьте URL инспекции.','Перевірте URL перевірки.'],
        'O04'=>['Check task status and search region.','Проверьте статус задачи и регион выдачи.','Перевірте стан завдання й регіон видачі.'],
        'K10'=>['Check snippet after a description edit.','Проверьте сниппет после правки описания.','Перевірте сніпет після зміни опису.'],
        'K11'=>['Check product feature for this URL.','Проверьте товарный блок для URL.','Перевірте товарний блок для URL.'],
        'K12'=>['Check carousel for the query.','Проверьте карусель для запроса.','Перевірте карусель для запиту.'],
        'K13'=>['Check non-overlapping appearance groups.','Проверьте разделение групп показа.','Перевірте розподіл груп показу.'],
        'K17'=>['Check change in annual search volume.','Проверьте изменение годового спроса.','Перевірте зміну річного попиту.'],
        'P09'=>['Check transactional share (%).','Проверьте долю транзакционных визитов (%).','Перевірте частку транзакційних візитів (%).'],
        'P15'=>['Check margin and demand below rank ten.','Проверьте маржу и спрос за первой десяткой.','Перевірте маржу й попит за першою десяткою.'],
        'P17'=>['Check featured snippet.','Проверьте выделенный ответ.','Перевірте виділену відповідь.'],
        'P20'=>['Check missing warranty for the same model.','Проверьте отсутствие гарантии той же модели.','Перевірте відсутність гарантії тієї ж моделі.'],
        'N01'=>['Check verified branch profile.','Проверьте профиль филиала.','Перевірте профіль філії.'],
        'N02'=>['Check service area list.','Проверьте список городов обслуживания.','Перевірте перелік міст обслуговування.'],
        'N03'=>['Check branch phone digits.','Проверьте цифры телефона филиала.','Перевірте цифри телефону філії.'],
        'N07'=>['Check review location and date.','Проверьте место и дату отзыва.','Перевірте місце та дату відгуку.'],
        'N08'=>['Check branch address and hours.','Проверьте адрес и часы работы.','Перевірте адресу й години роботи.'],
        'N09'=>['Check page region.','Проверьте регион страницы.','Перевірте регіон сторінки.'],
        'N13'=>['Check shipping regions.','Проверьте регионы доставки.','Перевірте регіони доставки.'],
        'N14'=>['Check translated facts in order.','Проверьте порядок фактов в переводе.','Перевірте порядок фактів у перекладі.'],
        'H01'=>['Check audience and problem in the opening.','Проверьте аудиторию и проблему в начале.','Перевірте аудиторію та проблему на початку.'],
        'H03'=>['Check action verb and object.','Проверьте глагол и объект действия.','Перевірте дієслово й об’єкт дії.'],
        'H04'=>['Check offer position before scrolling.','Проверьте положение предложения до прокрутки.','Перевірте положення пропозиції до прокрутки.'],
        'H06'=>['Check seller registry identifier.','Проверьте номер продавца в реестре.','Перевірте номер продавця у реєстрі.'],
        'H07'=>['Check total before refunds.','Проверьте сумму до возвратов.','Перевірте суму до повернень.'],
        'H09'=>['Check checkout sequence.','Проверьте порядок оформления.','Перевірте порядок оформлення.'],
        'H12'=>['Check error reason and retained form state.','Проверьте причину ошибки и сохранность формы.','Перевірте причину помилки та збереження форми.'],
        'H14'=>['Check review order number.','Проверьте заказ из отзыва.','Перевірте замовлення з відгуку.'],
        'H15'=>['Check return deadlines and exceptions.','Проверьте сроки и исключения возврата.','Перевірте строки й винятки повернення.'],
        'I08'=>['Check focus after Escape.','Проверьте фокус после Escape.','Перевірте фокус після Escape.'],
        'I09'=>['Check vertical shift in CSS pixels.','Проверьте сдвиг по вертикали в CSS-пикселях.','Перевірте зсув по вертикалі в CSS-пікселях.'],
        'I10'=>['Check required announcements.','Проверьте обязательные сообщения.','Перевірте обов’язкові повідомлення.'],
        'I11'=>['Check engaged session share (%).','Проверьте долю вовлечённых сеансов (%).','Перевірте частку залучених сеансів (%).'],
        'I12'=>['Check visits reaching 75% scroll.','Проверьте визиты с прокруткой от 75%.','Перевірте візити з прокруткою від 75%.'],
        'I13'=>['Check button activation rate (%).','Проверьте долю нажатий кнопки (%).','Перевірте частку натискань кнопки (%).'],
        'I14'=>['Check return visits on distinct days.','Проверьте повторные визиты в разные дни.','Перевірте повторні візити в різні дні.'],
        'I15'=>['Check visit order and ties.','Проверьте порядок визитов и совпадения времени.','Перевірте порядок візитів і збіги часу.'],
        'I16'=>['Check form width and actions.','Проверьте ширину и действия формы.','Перевірте ширину й дії форми.'],
        'I17'=>['Check unique rejected attempts.','Проверьте уникальные отклонённые попытки.','Перевірте унікальні відхилені спроби.'],
        'I18'=>['Check empty navigation labels.','Проверьте пустые подписи навигации.','Перевірте порожні підписи навігації.'],
        'P18'=>['Check mobile button overflow.','Проверьте выход кнопки за экран.','Перевірте вихід кнопки за межі екрана.'],
        'O12'=>['Check unique event keys.','Проверьте уникальные ключи событий.','Перевірте унікальні ключі подій.'],
        'O09'=>['Check completed registrations.','Проверьте завершённые регистрации.','Перевірте завершені реєстрації.'],
        'O10'=>['Check GA4 channel classification.','Проверьте классификацию канала GA4.','Перевірте класифікацію каналу GA4.'],
        'H24'=>['Check distinct orders.','Проверьте уникальные заказы.','Перевірте унікальні замовлення.'],
        'H19'=>['Check losses between consecutive stages.','Проверьте потери между этапами.','Перевірте втрати між етапами.'],
        'H21'=>['Check entry and purchase visit IDs.','Проверьте визиты входа и покупки.','Перевірте візити входу й покупки.'],
        'H22'=>['Check unfinished forms after closing.','Проверьте незавершённые формы за период.','Перевірте незавершені форми за період.'],
        'H23'=>['Check repeated mandatory logins.','Проверьте повторные обязательные входы.','Перевірте повторні обов’язкові входи.'],
        'H29'=>['Check cart drop-off (%).','Проверьте потери из корзины (%).','Перевірте втрати з кошика (%).'],
        'H08'=>['Check mobile purchase rate (%).','Проверьте долю мобильных покупок (%).','Перевірте частку мобільних покупок (%).'],
        'H17'=>['Check randomization and primary outcome.','Проверьте случайное распределение и цель.','Перевірте випадковий розподіл і мету.'],
        'H30'=>['Check qualified share among decided leads (%).','Проверьте долю квалифицированных заявок среди рассмотренных (%).','Перевірте частку кваліфікованих заявок серед розглянутих (%).'],
        'O07'=>['Check lead and campaign IDs.','Проверьте идентификаторы заявки и кампании.','Перевірте ідентифікатори заявки й кампанії.'],
        'O08'=>['Check net revenue by attribution model.','Проверьте выручку по модели атрибуции.','Перевірте дохід за моделлю атрибуції.'],
        'H28'=>['Check average order after refunds.','Проверьте средний заказ за вычетом возвратов.','Перевірте середнє замовлення після повернень.'],
        'H32'=>['Check profit and full expense list.','Проверьте прибыль и полноту затрат.','Перевірте прибуток і повноту витрат.'],
        'P12'=>['Check scenario loss in the original currency.','Проверьте оценку потерь в исходной валюте.','Перевірте оцінку втрат у вихідній валюті.'],
        'P19'=>['Check checkouts without purchases.','Проверьте оформления без покупок.','Перевірте оформлення без покупок.'],
        'G02'=>['Check search bot access and indexing rules.','Проверьте доступ поискового бота и индексацию.','Перевірте доступ пошукового бота та індексацію.'],
        'G08'=>['Check required constraints in the answer.','Проверьте ограничения в ответе.','Перевірте обмеження у відповіді.'],
        'G10'=>['Check claim against reference.','Проверьте утверждение по эталону.','Перевірте твердження за еталоном.'],
        'G11'=>['Check manufacturer and test method.','Проверьте производителя и метод испытания.','Перевірте виробника й метод випробування.'],
        'G12'=>['Check distinct new results.','Проверьте новые уникальные результаты.','Перевірте нові унікальні результати.'],
        'G13'=>['Check price and stock at observation time.','Проверьте цену и наличие на дату ответа.','Перевірте ціну та наявність на дату відповіді.'],
        'G17'=>['Check missing subtopics.','Проверьте недостающие подтемы.','Перевірте відсутні підтеми.'],
        'G29'=>['Check company description.','Проверьте описание компании.','Перевірте опис компанії.'],
        'O06'=>['Check answer origin and completeness.','Проверьте происхождение и полноту ответа.','Перевірте походження та повноту відповіді.'],
        'G22'=>['Check coverage of planned questions (%).','Проверьте охват запланированных вопросов (%).','Перевірте охоплення запланованих питань (%).'],
        'G03'=>['Check exact page in AI Overview.','Проверьте страницу в AI Overview.','Перевірте сторінку в AI Overview.'],
        'G04'=>['Check host in AI Mode.','Проверьте хост в AI Mode.','Перевірте хост в AI Mode.'],
        'G05'=>['Check host in ChatGPT links.','Проверьте хост в ссылках ChatGPT.','Перевірте хост у посиланнях ChatGPT.'],
        'G06'=>['Check page cited by Perplexity.','Проверьте страницу в Perplexity.','Перевірте сторінку в Perplexity.'],
        'G07'=>['Check page cited by Copilot.','Проверьте страницу в Copilot.','Перевірте сторінку в Copilot.'],
        'K14'=>['Check brand phrase in AI Overview.','Проверьте название бренда в AI Overview.','Перевірте назву бренду в AI Overview.'],
        'G19'=>['Check AI referral sessions.','Проверьте сеансы с переходами из ИИ.','Перевірте сеанси з переходами з ШІ.'],
        'G23'=>['Check answers citing the competitor (%).','Проверьте долю ответов со ссылкой на конкурента (%).','Перевірте частку відповідей з посиланням на конкурента (%).'],
        'G24'=>['Check whole brand phrase.','Проверьте полное название бренда.','Перевірте повну назву бренду.'],
        'G25'=>['Check explicit recommendation and negation.','Проверьте рекомендацию и отрицание.','Перевірте рекомендацію й заперечення.'],
        'G26'=>['Check claim against quotation.','Проверьте тезис по цитате.','Перевірте тезу за цитатою.'],
        'G28'=>['Check the non-empty share of completed replies (%).','Проверьте долю непустых ответов среди завершённых (%).','Перевірте частку непорожніх відповідей серед завершених (%).'],
        'P10'=>['Check citation type, date and domain.','Проверьте тип цитаты, дату и домен.','Перевірте тип цитати, дату й домен.'],
        'B24'=>['Check offer terms against the price query.','Сверьте условия предложения с запросом цены.','Звірте умови пропозиції із запитом ціни.'],
        'J06'=>['Review distinct organic hosts.','Проверьте разные хосты в органике.','Перевірте різні хости в органіці.'],
        'J10'=>['Check the organic position without ads.','Сверьте позицию без рекламы.','Звірте позицію без реклами.'],
        'J14'=>['Verify the local pack for this city.','Проверьте местный блок для города.','Перевірте місцевий блок для міста.'],
        'J16'=>['Check peak months over two full years.','Сверьте пики за два полных года.','Звірте піки за два повні роки.'],
        'J17'=>['Verify price and delivery cues.','Сверьте признаки цены и доставки.','Звірте ознаки ціни й доставки.'],
        'J11'=>['Check the rival test method and date.','Уточните метод и дату теста конкурента.','Уточніть метод і дату тесту конкурента.'],
        'O03'=>['Repeat the lab score on the same device type.','Повторите замер баллов на том же типе устройства.','Повторіть вимір балів на тому ж типі пристрою.'],
        'C10'=>['Compare bytes saved and legibility.','Сверьте экономию байтов и читаемость.','Звірте економію байтів і читабельність.'],
        'C14'=>['Check Cache-Status on a repeat visit.','Проверьте Cache-Status при повторе.','Перевірте Cache-Status при повторі.'],
        'C17'=>['Check mobile lab LCP in ms.','Проверьте мобильный лабораторный LCP в мс.','Перевірте мобільний лабораторний LCP у мс.'],
        'C18'=>['Compare desktop field p75 in ms.','Сверьте полевой p75 для компьютеров в мс.','Звірте польовий p75 для комп’ютерів у мс.'],
        'C21'=>['Inspect tasks over 50 ms.','Проверьте задачи дольше 50 мс.','Перевірте завдання довші за 50 мс.'],
        'B09'=>['Check attribution of matching text.','Проверьте ссылку на источник совпадения.','Перевірте посилання на джерело збігу.'],
        'B23'=>['Check the reference and variant.','Сверьте эталон и вариант.','Звірте еталон і варіант.'],
        'B30'=>['Verify the original test method.','Уточните метод собственного опыта.','Уточніть метод власного досліду.'],
        'B31'=>['Check compatible parts and steps.','Сверьте совместимость деталей и шаги.','Звірте сумісність деталей і кроки.'],
        'D01'=>['Check setup and measurements.','Сверьте установку и замеры.','Звірте встановлення й виміри.'],
        'D02'=>['Verify author credentials.','Проверьте квалификацию автора.','Перевірте кваліфікацію автора.'],
        'D03'=>['Check independence of the association.','Проверьте независимость ассоциации.','Перевірте незалежність асоціації.'],
        'D04'=>['Verify the dated correction and source.','Сверьте дату исправления и источник.','Звірте дату виправлення і джерело.'],
        'D10'=>['Check method, source and sample.','Сверьте метод, источник и выборку.','Звірте метод, джерело й вибірку.'],
        'D11'=>['Check the dated product specification.','Сверьте спецификацию товара на дату.','Звірте специфікацію товару на дату.'],
        'D13'=>['Review baseline, change and result.','Сверьте исходное значение, изменение и итог.','Звірте початкове значення, зміну й підсумок.'],
        'D14'=>['Verify documented consent separately.','Проверьте документ согласия отдельно.','Перевірте документ згоди окремо.'],
        'D15'=>['Reconcile rating totals and unique reviews.','Сверьте оценки и уникальные отзывы.','Звірте оцінки й унікальні відгуки.'],
        'D16'=>['Confirm publisher and editor.','Уточните издателя и редактора.','Уточніть видавця й редактора.'],
        'D17'=>['Review correction and dating rules.','Сверьте правила правок и датировки.','Звірте правила правок і датування.'],
        'D19'=>['Verify the same entity across sources.','Сверьте объект в разных источниках.','Звірте об’єкт у різних джерелах.'],
        'D20'=>['Check seller identity on returns.','Сверьте продавца при возврате.','Звірте продавця під час повернення.'],
        'D21'=>['Check the discount percentage against price history.','Сверьте процент скидки с историей цены.','Звірте відсоток знижки з історією ціни.'],
        'P16'=>['Review the cited version.','Проверьте версию цитируемого источника.','Перевірте версію цитованого джерела.'],
        'B21'=>['Check the model and subject in the body.','Сверьте модель и предмет сравнения в тексте.','Звірте модель і предмет порівняння у тексті.'],
        'B28'=>['Check links in both directions for each article.','Проверьте двусторонние ссылки каждой статьи.','Перевірте двосторонні посилання кожної статті.'],
        'B29'=>['Verify missing names and aliases.','Сверьте недостающие названия и синонимы.','Звірте відсутні назви й синоніми.'],
        'B32'=>['Check the number, unit and model together.','Сверьте число, единицу и модель в ответе.','Звірте число, одиницю й модель у відповіді.'],
        'J09'=>['Compare synonyms before adding topics.','Сверьте синонимы до добавления тем.','Звірте синоніми перед додаванням тем.'],
        'J12'=>['Check heading levels against sections.','Сверьте уровни заголовков с разделами.','Звірте рівні заголовків з розділами.'],
        'B07'=>['Verify query intent in context.','Проверьте цель запроса в контексте.','Перевірте мету запиту в контексті.'],
        'J01'=>['Check whether a guide is needed.','Проверьте потребность в инструкции.','Перевірте потребу в інструкції.'],
        'J02'=>['Check which options to compare.','Уточните варианты для сравнения.','Уточніть варіанти для порівняння.'],
        'J03'=>['Verify an explicit order request.','Проверьте явный запрос заказа.','Перевірте явний запит замовлення.'],
        'J04'=>['Confirm the target destination.','Уточните целевой сайт.','Уточніть цільовий сайт.'],
        'J05'=>['Verify the region separately.','Уточните регион отдельно.','Уточніть регіон окремо.'],
        'P04'=>['Check the missing target terms in context.','Проверьте недостающие слова в контексте.','Перевірте відсутні слова в контексті.'],
        'B08'=>['Verify each required attribute against the brief.','Сверьте каждую характеристику с заданием.','Звірте кожну характеристику із завданням.'],
        'P06'=>['Review gaps shared by both competitors in the same market and language.','Сверьте общие пробелы по двум конкурентам на одном рынке и языке.','Звірте спільні прогалини за двома конкурентами на одному ринку й однією мовою.'],
        'P08'=>['Check incoming links in a complete crawl.','Проверьте входящие ссылки по полному обходу.','Перевірте вхідні посилання за повним обходом.'],
        'P11'=>['Confirm the robots directives on a fresh HTTP 200 snapshot.','Сверьте директивы robots на свежем снимке HTTP 200.','Звірте директиви robots на свіжому знімку HTTP 200.'],
        'P13'=>['Check that each topic has one hub.','Проверьте, что у каждой темы один центр.','Перевірте, що кожна тема має один центр.']
    ];

    private static function check(bool $valid):void
    {
        if(!$valid)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
    }

    private static function terms(mixed $list,bool $allowEmpty=false):array
    {
        self::check(is_array($list)&&array_is_list($list)&&count($list)<=100&&($allowEmpty||$list!==[]));
        $set=[];
        foreach($list as $term){
            $word=Input::key(Input::text($term,120));
            self::check(preg_match('/[\p{L}\p{N}]/u',$word)===1);
            $set[':'.$word]=$word;
        }
        ksort($set,SORT_STRING);
        return $set;
    }

    private static function gaps(mixed $comparison,string $url):array
    {
        self::check(is_array($comparison)&&!array_diff(array_keys($comparison),['own','rivals']));
        $rivals=$comparison['rivals']??null;
        self::check(is_array($rivals)&&array_is_list($rivals)&&count($rivals)<=2);
        $hosts=$lists=$markets=[];
        foreach([$comparison['own']??null,...$rivals] as $i=>$row){
            self::check(is_array($row)&&!array_diff(array_keys($row),['url','language','market','phrases']));
            $page=Input::url($row['url']??null);
            self::check($i!==0||$page===$url);
            $host=preg_replace('/^www\./','',strtolower(rtrim(parse_url($page,PHP_URL_HOST),'.')));
            $hosts[$host]=true;
            $markets[]=[Input::key(Input::text($row['language']??null,35)),Input::key(Input::text($row['market']??null,80))];
            $lists[]=self::terms($row['phrases']??null,true);
        }
        $same=count($hosts)===3&&$markets[0]===$markets[1]&&$markets[0]===$markets[2];
        $missing=$same?array_values(array_diff_key(array_intersect_key($lists[1],$lists[2]),$lists[0])):null;
        return [$missing,['distinct_hosts'=>count($hosts),'comparable'=>$same,'language'=>$markets[0][0],'market'=>$markets[0][1]]];
    }

    private static function graph(mixed $graph,string $url):array
    {
        self::check(is_array($graph)&&!array_diff(array_keys($graph),['complete','pages']));
        $pages=$graph['pages']??null;
        $complete=$graph['complete']??false;
        self::check(is_bool($complete)&&is_array($pages)&&array_is_list($pages)&&count($pages)<=200);
        $seen=$targets=$incoming=$topics=$hubs=[];
        $mapped=true;
        foreach($pages as $row){
            self::check(is_array($row)&&!array_diff(array_keys($row),['url','links','topic','hub']));
            $page=Input::url($row['url']??null);
            self::check(UrlReference::origin($page)===UrlReference::origin($url)&&!isset($seen[$page]));
            $seen[$page]=true;
            $links=$row['links']??null;
            if($links===null)$complete=false;
            else{
                self::check(is_array($links)&&array_is_list($links)&&count($links)<=100);
                foreach($links as $link){
                    $target=Input::url($link);
                    if(UrlReference::origin($target)!==UrlReference::origin($url))continue;
                    $targets[$target]=true;
                    if($page!==$url&&$target===$url)$incoming[$page]=true;
                }
            }
            if(!isset($row['topic'])&&!isset($row['hub'])){$mapped=false;continue;}
            $topic=Input::key(Input::text($row['topic']??null,80));
            self::check(is_bool($row['hub']??null));
            $topics[$topic]=($topics[$topic]??0)+1;
            if($row['hub'])$hubs[$topic]=($hubs[$topic]??0)+1;
        }
        $complete=$complete&&isset($seen[$url])&&!array_diff_key($targets,$seen);
        $missing=$multiple=[];
        ksort($topics,SORT_STRING);
        foreach($topics as $topic=>$count){
            if($count<3)continue;
            if(!isset($hubs[$topic]))$missing[]=(string)$topic;
            elseif($hubs[$topic]>1)$multiple[]=(string)$topic;
        }
        return [$complete?!$incoming:null,['complete'=>$complete,'incoming_pages'=>count($incoming)],
            $mapped&&$seen?$missing:null,['multiple_hubs'=>$multiple,'pages'=>count($seen)]];
    }

    public static function analyze(mixed $input,array $text,string $url,?int $status,bool $meta,bool $header,array $basis,string $lang,bool $botNoindex):array
    {
        self::check(is_array($input)&&!array_diff(array_keys($input),['keywords','attributes','comparison','graph','entities','topic_map','answer','intent','structure','market_review','editorial','observed']));
        $i=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
        $basis=['measurement_version'=>PageCapture::VERSION,'html_sha256'=>$basis['html_sha256'],
            'input_sha256'=>$basis['capture_sha256']];
        $out=[];
        $add=static function(string $id,mixed $value,array $proof,bool $issue)use(&$out,$basis,$url,$i){
            $label=match(true){
                $value===null=>['No estimate','Нет оценки','Немає оцінки'][$i],
                is_bool($value)=>($value?['Yes','Да','Так']:['No','Нет','Ні'])[$i],
                is_array($value)=>count($value).($value?' · '.implode(', ',array_slice($value,0,3)):''),
                default=>$value.(in_array($id,['P04','G22','G23','G28'],true)?' %':'')
            };
            $tip=self::TIPS[$id][$i];
            if(($proof['scope']??null)==='SUPPLIED_ANSWER_SAMPLE'){
                $count=match($id){
                    'G22'=>$proof['tested'].' / '.$proof['planned'],
                    'G23'=>$proof['mentions'].' / '.$proof['substantive'],
                    'G24'=>$proof['matching_replies'].' / '.$proof['replies'],
                    'G28'=>$proof['substantive'].' / '.$proof['completed'],
                };
                if($value!==null)$tip.=' '.['In this sample','В этой выборке','У цій вибірці'][$i].' · '.$count.'.';
            }
            $out[]=['code'=>$id,'status'=>$value===null?'NOT_MEASURED':($issue?'NEEDS_REVIEW':'OBSERVED'),
                'source'=>'USER_IMPORTED_DATA','severity'=>'low','evidence'=>['value'=>$value,'page'=>$url,'independently_verified'=>false]+$proof+$basis,
                'recommendation'=>"$id · $label. $tip",'verification_method'=>$tip,
                'limitation'=>['Supplied data only.','Только переданные данные.','Лише надані дані.'][$i]];
        };
        $block=$status===200?($meta||$header):null;
        $add('P11',$block,['http_status'=>$status,'meta_noindex'=>$meta,'header_noindex'=>$status===200?$header:null],$block===true);
        if(!$input)return $out;
        if(array_key_exists('observed',$input))PageObservations::analyze($input['observed'],$url,$text,$add,$status,$botNoindex);
        if(array_key_exists('market_review',$input))MarketReview::analyze($input['market_review'],$url,$text,$add);
        if(array_key_exists('editorial',$input))EditorialReview::analyze($input['editorial'],$text,$add);
        $body=Input::key($text['text']);
        if(array_key_exists('intent',$input))QueryReview::classify($input['intent'],$add);
        if(array_key_exists('structure',$input)){
            self::check($input['structure']===true);
            $add('J12',$text['headings'],['levels'=>['H1','H2']],$text['headings'][0]!==1);
        }
        if(array_key_exists('topic_map',$input)){
            [$missing,$source]=self::gaps($input['topic_map'],$url);
            $add('J09',$missing,$source,(bool)$missing);
        }
        if(array_key_exists('answer',$input)){
            $answer=$input['answer'];
            self::check(is_array($answer)&&count($answer)===3);
            foreach(['model','subject','unit'] as $key){
                $term=Input::key(Input::text($answer[$key]??null,80));
                self::check(preg_match('/\p{L}/u',$term)===1);
                $answer[$key]=$term;
            }
            $relevant=$quantity=false;
            foreach(preg_split('/[!?\r\n]+|\.(?!\d)/u',$text['sentence_text']) as $sentence){
                $line=Input::key($sentence);
                if(!QueryReview::contains($line,$answer['model'])||!QueryReview::contains($line,$answer['subject']))continue;
                $relevant=true;
                if(preg_match('~(?<![\p{L}\p{M}\p{N}_.,])\d+(?:[.,]\d+)?\s*'.preg_quote($answer['unit'],'~').'(?![\p{L}\p{M}\p{N}_])~u',$line))$quantity=true;
            }
            $add('B21',$text['ambiguous_main']?null:$relevant,$answer,!$relevant);
            $add('B32',$text['ambiguous_main']?null:$quantity,$answer,!$quantity);
        }
        foreach(['keywords'=>'P04','attributes'=>'B08','entities'=>'B29'] as $field=>$id){
            if(!array_key_exists($field,$input))continue;
            $words=self::terms($input[$field]);
            $missing=[];
            foreach($words as $word){
                $found=preg_match('~(?<![\p{L}\p{M}\p{N}_])'.preg_quote($word,'~').'(?![\p{L}\p{M}\p{N}_])~u',$body);
                self::check($found!==false);
                if(!$found)$missing[]=$word;
            }
            $n=count($words);
            $value=$id==='P04'?round(100*($n-count($missing))/$n,8):!$missing;
            if($id==='B29')$value=$n-count($missing);
            if($text['ambiguous_main'])$value=null;
            $add($id,$value,['scope'=>$text['scope'],'required'=>$n,'missing_terms'=>$value===null?null:$missing],(bool)$missing);
        }
        if(array_key_exists('comparison',$input)){
            [$gaps,$proof]=self::gaps($input['comparison'],$url);
            $add('P06',$gaps,$proof,(bool)$gaps);
        }
        if(array_key_exists('graph',$input)){
            [$weak,$links,$topics,$map]=self::graph($input['graph'],$url);
            $group=$hubs=$edges=[];
            foreach($input['graph']['pages'] as $row){
                if(!isset($row['topic']))continue;
                $page=Input::url($row['url']);
                $group[$page]=Input::key($row['topic']);
                if($row['hub'])$hubs[$page]=$group[$page];
                foreach($row['links']??[] as $link)$edges[$page][Input::url($link)]=true;
            }
            $topic=$group[$url]??null;
            $members=array_keys($group,$topic,true);
            $centres=array_keys($hubs,$topic,true);
            $valid=$links['complete']&&$topics!==null&&count($members)>=3&&count($centres)===1;
            $broken=[];
            if($valid){
                $hub=$centres[0];
                foreach($members as $member){
                    if($member!==$hub&&!isset($edges[$member][$hub],$edges[$hub][$member]))$broken[]=$member;
                }
            }
            $add('B28',$valid?!$broken:null,['topic'=>$topic,'centres'=>count($centres),'missing_pairs'=>$valid?$broken:null],(bool)$broken);
            $add('P08',$weak,$links,$weak===true);
            $add('P13',$topics,$map,(bool)($topics||$map['multiple_hubs']));
        }
        return $out;
    }
}
