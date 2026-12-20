# Проверка меню и отчётов клиентского кабинета

Сравнение c8affd43 → d015e84b. Проверяется изменение общих шаблонов. Число подтверждённых критериев от добавления демоверсий не увеличивается.

1. На d015e84b выполнить `php tests/client_research.php` для проверки состава групп, идентификаторов, выбора проекта и локальных расчётов.
2. Для сравнения PHP-шаблонов взять из c8affd43 файл `src/ServiceWorkbench/View.php` во временный каталог, переименовать класс View в LegacyView, разрешить пути зависимостей относительно исходной директории View. В одной CLI-сессии подключить Executor.php, View.php и временный legacy.php. Запустить следующий фрагмент из корня репозитория.

```php
use AIVisiory\ServiceWorkbench\{Catalog,Executor,View,LegacyView};
use AIVisiory\Research\Help;
$f=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true);
$i=$f['inputs'];$n=0;$fixes=0;
foreach(['en','ru','uk'] as $lang){
    $context=['url'=>$f['url']];
    $base=Executor::run('page_seo',$i['page_seo'],7,$lang,$context);
    $context['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>$base];
    $context['records']=[['id'=>1,'service_id'=>'page_seo']];
    foreach(Catalog::all() as $id=>$definition){
        $result=Executor::run($id,$i[$id],7,$lang,$context);
        $saved=['id'=>516,'project_id'=>7,'created_at'=>'2026-10-29 00:00:00','result'=>$result];
        $old=LegacyView::render($saved,$lang);
        $new=View::render($saved,$lang);
        [$about,$fix]=Help::labels($lang);
        if(!str_contains($new,$about)||str_contains($new,$fix)!==!empty($result['recommendations']))throw new Exception($id);
        $clean=preg_replace('~<details class="service-about">.*?</details>~s','',$new);
        if(str_replace(' · '.$fix,'',$clean)!==$old)throw new Exception("Lost data $id");
        $n++;$fixes+=str_contains($new,$fix);
    }
}
echo "PASS $n HTML comparisons to c8affd43, $fixes with actions; no report text lost\n";
```

Совпали все 117 представлений. В 57 случаях добавлена подпись к рекомендациям. В остальных 60 она не показана. Проверка ограничена тестовыми входами. Она не измеряет качество советов и не подтверждает новые интеграции.

[Реестр повторных проверок с ID запусков GitHub Actions](../rechecks/d015e84b0410f29465f29f8cffb359c65be27149.json) · [Сценарий проверки на устройстве](../../docs/CLIENT_RESEARCH_RU.md).
