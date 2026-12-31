<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

final class Today
{
    public static function render(string $lang,int $id,array $scope,int $urls,bool $create):string
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $base='/aivisiory/analysis-workspace?lang='.$lang.'&project_id='.$id;
        $google=$base.'&google=1';
        $plan='/aivisiory/seo-action-workspace?lang='.$lang.'&project_id='.$id.'&plan=1&filter=';
        $c=$scope['latest']??[];
        $url=$c['url']??'';
        $due=$scope['due_task']??null;
        $sources=isset($scope['sources']);
        $chosen=array_intersect(['ga4','gsc'],$scope['sources']??[]);
        $audit=$base.($urls?'#check-page':'#page-intake');
        $steps=[
          [$t('Добавить сайт','Додати сайт','Add site'),$create?'#create-site':'#projects'],
          [$t('Источники','Джерела','Data sources'),$sources?$google:$base.'#google-sources'],
          [$t('Аудит','Аудит','Audit'),$audit],
          [$t('Проблемы','Проблеми','Issues'),$plan.'open'],
          [$t('Исправления','Виправлення','Fixes'),$plan.'IN_PROGRESS'],
          [$t('Проверка','Перевірка','Recheck'),$plan.'pending'],
          [$t('Результат','Результат','Results'),$plan.'fixed']
        ];
        $step=2;
        $action=$urls?$t('Проверить страницу','Перевірити сторінку','Check a page'):$t('Добавить страницу','Додати сторінку','Add a page');
        $hint=$urls?$t('Выберите страницу и нажмите «Проверить на сайте».','Виберіть сторінку й натисніть «Перевірити на сайті».','Choose a page and run a live check.'):$t('Начните с главной страницы или страницы, на которой клиенты делают заказ.','Почніть із головної сторінки або сторінки замовлення.','Start with your homepage or a page where customers order.');
        if (!$id) {
            $step=0;
        } elseif ($due) {
            $step=4;
            $url=$due['url'];
            $late=$due['due']<gmdate('Y-m-d');
            $hint=($late?$t('Срок прошёл','Термін минув','Past due'):$t('Срок сегодня','Термін сьогодні','Due today')).' · '.$due['due'].' UTC. '.
                $t('Внесите правку на сайте и отметьте задачу выполненной.','Внесіть зміни на сайті й позначте завдання виконаним.','Apply the fix to your site and mark the task done.');
            $action=$t('Открыть задачу','Відкрити завдання','View task');
            $steps[4][1]=$plan.($late?'late':'open').'&sort=date';
            if (strlen($url)<=512) $steps[4][1].='&'.http_build_query(['search'=>$url]);
            $steps[4][1].='#task-'.$due['uid'].'-'.rawurlencode($due['id']);
        } elseif (!empty($c['invalid'])) {
            $hint=$t('Последний отчёт нельзя проверить. Повторите аудит опубликованной страницы.','Останній звіт не вдалося перевірити. Повторіть аудит сторінки.','The latest report could not be validated. Run a fresh live check.');
        } elseif ($url!=='') {
            if (empty($c['live'])) {
                $hint=$t('Копия страницы не подтверждает изменения на сайте. Проверьте опубликованную версию.','Копія не підтверджує зміни на сайті. Перевірте опубліковану версію.','A copy cannot verify a change. Check the published page.');
            } elseif ($c['retry']||$c['late']||$c['open']) {
                $step=$c['IN_PROGRESS']&&!$c['retry']&&!$c['late']?4:3;
                $steps[$step][1]=$plan.($c['retry']?'retry':($c['late']?'late':($step===4?'IN_PROGRESS':'open')));
                $hint=$c['retry']?$t('После проверки проблема осталась. Сверьте изменения с рекомендацией.','Проблема залишилась. Звірте зміни з порадою.','The issue remains. Compare your change with the recommendation.'):
                    ($c['late']?$t('Срок задачи прошёл. Проверьте её в плане.','Термін минув. Перевірте завдання у плані.','A task is overdue. Review it in the plan.'):$t('Исправьте первую задачу в плане на своём сайте. Затем отметьте её выполненной.','Виправте перше завдання на сайті й позначте виконаним.','Apply the first fix on your site, then mark the task done.'));
                $action=$t('Открыть задачи','Відкрити завдання','View tasks');
            } elseif ($c['pending']) {
                $step=5;
                $hint=$t('Вы отметили задачу выполненной. Повторно проверьте страницу, чтобы подтвердить исправление.','Повторно перевірте сторінку, щоб підтвердити виправлення.','Recheck the page to verify the work marked done.');
                $action=$t('К проверке','До перевірки','Review pending fixes');
            } elseif ($c['fixed']) {
                $step=6;
                $hint=$t('Исправление подтверждено. Сравните переходы и заказы до и после изменения.','Виправлення підтверджено. Порівняйте переходи й замовлення до та після зміни.','Fix verified. Compare clicks and orders before and after the change.');
                $action=$t('Сравнить результаты','Порівняти результати','Compare results');
            } else {
                $audit=$base.'#project-pages';
                $steps[2][1]=$audit;
                $hint=$t('Проверьте следующую важную страницу. Все задачи сайта доступны в плане.','Перевірте наступну важливу сторінку. Усі завдання є у плані.','Check another important page. The plan lists tasks across the site.');
                $action=$t('Выбрать страницу','Вибрати сторінку','Choose a page');
            }
            if ($step>=3 && strlen($url)<=512 && !preg_match('/[\x00-\x1f]/',$url)) $steps[$step][1].='&'.http_build_query(['search'=>$url]);
        } elseif ($sources&&!$chosen) {
            $step=1;
            $hint=$t('Выберите сайт в Google, чтобы видеть переходы из поиска и действия посетителей. Аудит доступен и без подключения.','Виберіть сайт у Google для даних про пошук і дії відвідувачів. Аудит доступний без підключення.','Choose your site in Google to see search clicks and visitor activity. You can audit without connecting.');
            $action=$t('Подключить Google','Підключити Google','Connect Google');
        }
        $out='<section class="v-today" data-step="'.($step+1).'">';
        if ($id) {
            $out.='<div class="v-today-row"><div><h2>'.$t('Что делать сегодня?','Що робити сьогодні?','What should I do today?').'</h2>';
            if($url!=='')$out.='<small>'.($due?$t('Задача для страницы','Завдання для сторінки','Task for page'):$t('Последняя проверка','Остання перевірка','Last check')).' · '.$e($url).'</small>';
            $out.='<p>'.$hint.'</p></div><a class="button v-primary" href="'.$e($steps[$step][1]).'">'.$action.' →</a></div>';
        }
        $out.='<ol>';
        foreach($steps as $n=>[$label,$href]){
            $click=$id&&$href&&$step!==$n&&($n<3||$url!=='');
            $out.='<li'.($step===$n?' aria-current="step"':'').'>'.($click?'<a href="'.$e($href).'">':'<span>').'<b>'.($n+1).'</b>'.$label.($click?'</a>':'</span>').'</li>';
        }
        $out.='</ol><details><summary>'.$t('Как пройти от аудита до результата','Як пройти від аудиту до результату','From audit to results').'</summary><p>';
        $out.=$t('Добавьте домен. По желанию выберите источники Google. Добавьте адрес страницы и проверьте её на сайте. В плане откройте проблему, внесите правку на сайте и повторите проверку. В разделе «Подтверждено» сравните показатели за две недели. Изменение трафика само по себе не доказывает эффект правки.',
        'Додайте домен. За бажанням виберіть джерела Google. Додайте адресу сторінки й перевірте її на сайті. Відкрийте проблему в плані, виправте її на сайті та повторіть перевірку. У розділі «Підтверджено» порівняйте показники за два тижні. Зміна трафіку не доводить причинного зв’язку.',
        'Add your domain and optionally select Google sources. Add a page address and check the published page. Open an issue in the plan, edit your site and recheck. Compare two weeks under Verified fixes. Traffic changes alone do not prove causation.');
        if($id&&!$sources)$out.=' '.$t('Подключение Google пока недоступно.','Підключення Google поки недоступне.','Google connection is currently unavailable.');
        return $out.'</p></details></section>';
    }
}
