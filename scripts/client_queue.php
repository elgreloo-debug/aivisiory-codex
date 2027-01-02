<?php
declare(strict_types=1);
// Input is the validated CSV produced by scripts/open_criteria.php --csv.
if(PHP_SAPI!=='cli')exit(77);
chdir(dirname(__DIR__));
$packages=[
 '01'=>['Безопасность, аккаунты и восстановление','production:local data:account data:cleanup backup:recovery'],
 '02'=>['Форматы данных и большие импорты','imports:schemas imports:factor-chain'],
 '03'=>['Клиентские экраны, состояния, доступность и история','ui:pages ui:states ui:accessibility history:presentation'],
 '04'=>['Темы, сущности и структура страниц','B21 B28 B29 B32 J09 J12'],
 '05'=>['Намерение запроса и конкуренты','B07 J01 J02 J03 J04 J05 B24 J06 J10 J14 J16 J17 J11'],
 '06'=>['Качество, авторство и доверие','B09 B23 B30 B31 D01 D02 D03 D04 D10 D11 D13 D14 D15 D16 D17 D19 D20 D21 P16'],
 '07'=>['Скорость и загрузка страниц','O03 C10 C14 C17 C18 C21'],
 '08'=>['Поисковая выдача, спрос и возможности роста','A33 O04 K10 K11 K12 K13 K17 P09 P15 P17 P20'],
 '09'=>['Локальный поиск и языковые версии','N01 N02 N03 N07 N08 N09 N13 N14'],
 '10'=>['Поведение, формы и мобильный интерфейс','H01 H03 H04 H06 H07 H09 H12 H14 H15 I08 I09 I10 I11 I12 I13 I14 I15 I16 I17 I18 P18'],
 '11'=>['События, источники и конверсии','O12 O09 O10 H24 H19 H21 H22 H23 H29 H08 H17 H30'],
 '12'=>['Доход, атрибуция и прибыль','O07 O08 H28 H32 P12 P19'],
 '13'=>['Оценка качества ответов ИИ','G02 G08 G10 G11 G12 G13 G17 G29'],
 '14'=>['Видимость в ИИ, цитирование и мониторинг','O06 G22 G03 G04 G05 G06 G07 K14 G19 G23 G24 G25 G26 G28 P10'],
 '15'=>['Технический аудит страниц','page_seo technical_seo metadata content images internal_links broken_links robots_sitemap indexability schema mobile pagespeed'],
 '16'=>['Исследование и аналитика','keyword_recommendations search_intent competitor_analysis content_gaps backlinks gsc gsc_queries ga4 rank_tracking'],
 '17'=>['Рекомендации и ИИ','growth_opportunities ranking_opportunities ctr_opportunities conversion_opportunities geo_readiness ai_page_analysis ai_mentions'],
 '18'=>['Контроль изменений и отчёты','decline_detection monitoring action_plan fix_verification post_fix_impact history reports'],
 '19'=>['Ручная проверка интерфейса и экспорта','ui:manual pdf:visual pdf:ua'],
 '20'=>['Решение о сроках хранения','data:retention-approval'],
 '21'=>['Реальные выгрузки и интеграции','imports:real-examples M11 M18 M22 integration:google'],
 '22'=>['Целевая инфраструктура и внешнее восстановление','production:infrastructure backup:offsite'],
 '23'=>['После допуска в пилот','pilot:real'],
 '24'=>['Отдельный этап операторов и оплаты','operators:archives operators:finance operators:refund-policy payments:commercial payments:sandbox'],
];
$cases=[
    'production:local'=>'Проверить разграничение прав, утечки в журналах, восстановление доступа, остановку очереди и откат версии. Сохранить протокол отказов.',
    'data:account'=>'Создать двух клиентов и два проекта. Проверить просмотр, выгрузку, архив, восстановление и удаление. Попытка получить чужой отчёт по ID отклоняется.',
    'data:cleanup'=>'Сначала показать перечень удаления без записи. Проверить сроки, исключения, журнал, повтор и восстановление из копии на временной базе.',
    'backup:recovery'=>'Восстановить отдельную БД на контрольный момент. Сверить записи, права, вложения, время восстановления и допустимую потерю данных. Проверить переключение.',
    'imports:schemas'=>'Сверить схему, версию, валюту, часовой пояс и дату. Отдельно проверить дубли, пропуски и частичную выгрузку.',
    'imports:factor-chain'=>'Сравнить итог малого и разбитого на части большого импорта. Повтор после сбоя не удваивает строки, рекомендации и списания.',
    'ui:pages'=>'Проверить все клиентские маршруты из плана выпуска, в том числе старые ссылки и переходы после смены проекта. Сайт и админку учитывать отдельно.',
    'ui:states'=>'Пройти загрузку, пустую выдачу, ошибку, отсутствие сети, повтор и истечение сессии на трёх языках. Проверить сохранность черновика.',
    'ui:accessibility'=>'Пройти формы, таблицы и графики клавиатурой. Проверить подписи, контраст, порядок фокуса, сообщения об ошибке и масштабирование.',
    'history:presentation'=>'Сопоставить две версии одной страницы и открыть старую ссылку. Значения, единицы, причины и язык должны совпадать в интерфейсе и PDF.',
    'page_seo'=>'Выбрать URL, проверить снимок до и после правки. Старая ссылка сохраняет исходные значения.',
    'technical_seo'=>'Сравнить полный и частичный обход. Неполный граф не подтверждает отсутствие ссылок.',
    'metadata'=>'Изменить title, description и canonical. Отличить дубли от отсутствующих значений.',
    'content'=>'Проверить основной текст, скрытые элементы и заголовки. Повтор навигации не считается содержанием.',
    'images'=>'Различить декоративное изображение, отсутствующий alt и медленную загрузку.',
    'internal_links'=>'Проверить дубли, ссылки на себя, внешние хосты и входящие связи.',
    'broken_links'=>'Разделить перенаправление, 404, временный сбой и отсутствие замера.',
    'robots_sitemap'=>'Проверить правила для агента и URL из карты. Отличить блокировку обхода от запрета индексации.',
    'indexability'=>'Сопоставить статус ответа, meta robots, заголовок и canonical. Не обещать попадания в индекс.',
    'schema'=>'Сравнить валидную разметку с ошибочным JSON и отсутствующими полями.',
    'mobile'=>'Проверить портретный и альбомный режимы, масштаб, переполнение и доступность действий.',
    'pagespeed'=>'Разделить мобильные и настольные замеры, лабораторные и полевые данные. Пропуск не равен нулю.',
    'keyword_recommendations'=>'Проверить повтор термина, язык, нерелевантные подсказки и связь рекомендации с URL.',
    'search_intent'=>'Проверить информационный, коммерческий и неоднозначный запросы. Показать основание классификации.',
    'competitor_analysis'=>'Выбрать разные сайты одного рынка. При несовместимом срезе исключить сравнение.',
    'content_gaps'=>'Сопоставить фразы своей страницы и двух конкурентов. Проверить исчезновение пробела после изменения.',
    'backlinks'=>'Проверить цель ссылки, домены-дубли, дату и неполную выборку.',
    'gsc'=>'Разрешить чтение, выбрать сайт, период и URL. Сверить клики, показы, CTR, позицию и отзыв доступа.',
    'gsc_queries'=>'Выбрать запрос, страну и устройство. Сверить детализацию, скрытые строки и итоги.',
    'ga4'=>'Выбрать ресурс и веб-поток своего домена. Сверить сеансы, цели, валюту, часовой пояс и пустой ответ.',
    'rank_tracking'=>'Сравнить одинаковый запрос, рынок и устройство. Выпадение из выборки не приравнивать к нулю.',
    'growth_opportunities'=>'Сверить порядок возможностей с исходными метриками. Исключить двойной учёт одного URL.',
    'ranking_opportunities'=>'Проверить порог показов и пограничные позиции. Объяснить выбор страницы.',
    'ctr_opportunities'=>'Сравнить CTR при стабильной и изменившейся позиции. Отделить отсутствие показов.',
    'conversion_opportunities'=>'Сравнить конверсию одной цели и кампании. Обработать нулевой знаменатель.',
    'geo_readiness'=>'Проверить, какие элементы страницы подтверждают вывод. Отделить готовность от фактической видимости.',
    'ai_page_analysis'=>'Сверить вывод с фактами страницы. Отклонить выдуманный источник и ответ неверного формата.',
    'ai_mentions'=>'Проверить упоминание бренда, ссылку, дату и источник. Отсутствие ответа отделить от отсутствия упоминания.',
    'decline_detection'=>'Сравнить соседние периоды. Отличить спад от пропуска дат. Повторить после исправления.',
    'monitoring'=>'Проверить расписание, паузу, возобновление и отсутствие повторного уведомления об одном событии.',
    'action_plan'=>'Создать задачу из рекомендации. Сохранить приоритет и состояние после повторного открытия.',
    'fix_verification'=>'Привязать новый снимок к правильному исходному отчёту. Показать исправленные и оставшиеся проблемы.',
    'post_fix_impact'=>'Сравнить периоды после правки, исключить несопоставимые срезы и неподтверждённую причинность.',
    'history'=>'Сменить проект, фильтр, страницу и язык. Повторно открыть исходную версию без подмены данных.',
    'reports'=>'Сверить карточки и файлы отчёта, длинные строки, знаки, пагинацию и отказ в доступе другому клиенту.',
    'ui:manual'=>'На реальном iPhone проверить Safari и VoiceOver. В Firefox проверить клавиатуру и экранный диктор. Зафиксировать версии и найденные проблемы.',
    'pdf:visual'=>'Проверить таблицы, переносы, длинные URL, шрифты и страницы на трёх языках. Использовать общие образцы для неизменённых шаблонов.',
    'pdf:ua'=>'Проверить теги, заголовки, язык, альтернативный текст и порядок чтения. Сохранить машинный протокол и результат ручной проверки.',
    'data:retention-approval'=>'До автоматического удаления утвердить сроки, исключения, удержание финансовых записей и правила журнала.',
    'imports:real-examples'=>'Проверить согласованные обезличенные выгрузки и независимо сверить числа, пропущенные поля и единицы.',
    'integration:google'=>'На HTTPS раздельно проверить вход, согласие GSC и GA4, явный выбор ресурса, чтение, отзыв и повторное подключение.',
    'production:infrastructure'=>'Проверить домен, сертификат, секреты, почту, расписание, лимиты, журналирование и доставку тестового оповещения.',
    'backup:offsite'=>'Восстановить копию из отдельного хранилища с доступными ключами в чистую среду. Сверить данные и время.',
    'pilot:real'=>'После отдельного допуска собрать обращения, отказы, затраты и обратную связь. Решить, расширять ли доступ.',
    'operators:archives'=>'Проверить поиск, права, индексы и пагинацию архивов под нагрузкой.',
    'operators:finance'=>'Сверить финансовый отчёт, роли, журнал и корректировки на тестовых данных.',
    'operators:refund-policy'=>'Утвердить основания возврата, разрешённые роли и порядок сверки.',
    'payments:commercial'=>'Согласовать себестоимость, тарифы, лимиты и условия до начала продаж.',
    'payments:sandbox'=>'Проверить успешный и отменённый платёж, повтор webhook, возврат и сверку в песочнице.',
];
$specs=[];
foreach([...glob('docs/factor-specs/*.md'),'docs/review/FACTOR_DEFINITIONS_RU.md'] as $file){
    foreach(file($file) as $line){
        $c=array_map('trim',explode('|',$line));
        if(count($c)===7&&preg_match('/^[A-P]\d\d$/D',$c[1]))$specs[$c[1]]??=[$c[4],$c[5]];
    }
}
$codes=[];
foreach($packages as $p=>[$title,$ids]){
    foreach(explode(' ',$ids) as $i=>$code){
        if(isset($codes[$code]))throw new RuntimeException("Repeated code $code");
        $codes[$code]=[$p,$i];
    }
}
$gateOrder=['source_contract','algorithm_and_counterexamples','recommendation_ui_pdf_reanalysis','browser_all_locales','accessibility_and_pdfua'];
$header=fgetcsv(STDIN,0,';','"','');
if(($header[4]??null)!=='ID критерия')throw new RuntimeException('Expected open criteria CSV');
$groups=$seen=$shared=[];
while(($row=fgetcsv(STDIN,0,';','"',''))!==false){
    if(count($row)!==8)throw new RuntimeException('Invalid criterion');
    [$priority,,$type,,$id,$label,$task,$done]=$row;
    $parts=explode(':',$id);
    $code=count($parts)===3?$parts[1]:$id;
    $gate=isset($parts[2])?array_search($parts[2],$gateOrder,true):0;
    if($gate===false||isset($seen[$id])||!isset($codes[$code]))throw new RuntimeException("Review mapping $id");
    $seen[$id]=true;
    [$p,$i]=$codes[$code];
    $track=match(true){
        $p==24=>'Позже', $p==23=>'Пилот', $p==20=>'Решение', $p>=21=>'Внешняя проверка',
        $p>=15=>'Ручная приёмка', default=>'Локально'
    };
    [$rule,$limit]=$specs[$code]??[$cases[$code]??$task,''];
    if($parts[0]==='factor'&&!isset($specs[$code])&&$p!=21)throw new RuntimeException("Missing definition $code");
    $groups[$p][$i][$gate]=[$p,$track,$priority,$type,$id,$label,$task,$done,$rule,$limit];
    if ($parts[0]==='service' && in_array($parts[2]??'', ['browser_all_locales','accessibility_and_pdfua'],true)) {
        // Share the procedure only. Each service keeps its own test case and verdict.
        $key=$parts[2];
        $procedure=[$track,$priority,$type,$task,$done];
        if (isset($shared[$key]) && $shared[$key]['procedure']!==$procedure)
            throw new RuntimeException("Different acceptance requirements for $id");
        $shared[$key]['procedure']=$procedure;
        $shared[$key]['services'][$code]=true;
    }
}
if(!$groups)throw new RuntimeException('Empty input');
ksort($groups,SORT_NUMERIC);
$csv=($argv[1]??'')==='--csv';
if($csv){
    echo "\xEF\xBB\xBF";
    fputcsv(STDOUT,['Пакет','Этап','Приоритет общего реестра','Тип','ID критерия','Объект','Проверка','Критерий приёмки','Правило','Ограничение'],';','"','');
}else{
    echo "# Очередь клиентского кабинета\n\n[Как работать с очередью](CLIENT_RELEASE_RU.md) · [Скачать таблицу](CLIENT_QUEUE_RU.csv) · [Общий реестр](OPEN_CRITERIA_RU.md)\n\n";
    $other=count($seen)-array_sum(array_map(static fn($g)=>count($g['services']),$shared));
    echo 'Открытых критериев во всех этапах — '.count($seen).'. Групп работы — '.($other+count($shared)).". В CSV сохранён каждый критерий.\n";
    if ($shared) {
        echo "\n## Общие проверки сервисов\n\n";
        echo "Подготовьте стенд и данные один раз. Объедините ручные проходы в одну матрицу по сервисам и языкам, но сохраните отдельный результат по каждому сервису и условию. Число сервисов меняется по мере приёмки.\n\n";
        echo "| Проверка | Осталось сервисов | Что подтвердить |\n|---|---:|---|\n";
        foreach (['browser_all_locales'=>'Браузеры и языки','accessibility_and_pdfua'=>'Доступность и PDF/UA'] as $key=>$name) {
            if (!isset($shared[$key])) continue;
            $g=$shared[$key];
            $expected=str_replace(["\n","\r","|"],[' ',' ','\\|'],$g['procedure'][3]);
            echo '| '.$name.' | '.count($g['services']).' | '.$expected." |\n";
        }
        echo "\nОстальные критерии рассматриваются отдельно. Их количество — ".$other.".\n";
    }
}
foreach($groups as $p=>$items){
    ksort($items);
    if(!$csv){
        $n=array_sum(array_map('count',$items));
        echo "\n## $p · ".$packages[$p][0]." · $n\n\n| Код | Объект | Открыто | Что проверить |\n|---|---|---:|---|\n";
    }
    foreach($items as $i=>$rows){
        ksort($rows);
        if($csv){
            foreach($rows as $r)fputcsv(STDOUT,$r,';','"','');
            continue;
        }
        $r=reset($rows);
        $code=explode(' ',$packages[$p][1])[$i];
        $detail=isset($specs[$code])?implode(' ',$specs[$code]):$r[8];
        $format=static fn($s)=>str_replace(["\n","\r","|"],[' ',' ','\\|'],$s);
        echo '| `'.$code.'` | '.$format($r[5]).' | '.count($rows).' | '.$format($detail)." |\n";
    }
}
