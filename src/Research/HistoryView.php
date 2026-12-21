<?php
declare(strict_types=1);
namespace AIVisiory\Research;
$historyUrl=html_entity_decode($url($id),ENT_QUOTES,'UTF-8');
$csrf=$e($history['csrf']);
?>
<section class="discovery" id="private-history">
<h2><?=$id===50?$t('Мои списки запросов|Мої списки запитів|My keyword lists'):$t('Мои проверки GEO|Мої перевірки GEO|My GEO checks')?></h2>
<?php if($history['invalid']):?><p role="alert"><?=$t('Неверный формат, домен, размер или конфликт строк. Ничего не сохранено.|Неправильний формат, домен, розмір або конфлікт рядків. Нічого не збережено.|Invalid format, domain, size or conflicting rows. Nothing saved.')?></p><?php endif?>
<details><summary><?=$t('Добавить версию|Додати версію|Add version')?> · 1 MiB</summary>
<p><?=$t('Личные версии. Загрузка без обращения к API. Загруженные данные не проверены поставщиком.|Приватні версії. Завантаження без запитів до API. Дані не перевірені постачальником.|Private versions. No API calls. Uploaded data is not verified by the provider.')?></p>
<?php if($id===50):?>
<p>CSV / TSV / JSON / NDJSON · ≤ 5000 · GSC keys = [query, page]</p>
<code>keyword,target,volume<br>bike,https://<?=$e($host)?>/bike,100</code>
<?php else:?>
<p>JSON / NDJSON · ≤ 500 · <?=$t('Один источник, дата, модель и рынок|Одне джерело, дата, модель і ринок|One source, date, model and market')?></p>
<code>[{"system":"manual","model":"v1","market":"US","language":"en","mode":"search","date":"2026-01-01","prompt":"Where?","version":1,"text":"Example","commercial":true,"recommended":false,"entities":["<?=$e($host)?>"],"links":null}]</code>
<?php endif?>
<form method="post" enctype="multipart/form-data" action="<?=$e($historyUrl)?>#private-history">
<input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="nonce" value="<?=bin2hex(random_bytes(16))?>">
<label><?=$t('Название|Назва|Name')?><input name="label" required maxlength="80"></label>
<label><?=$t('Файл|Файл|File')?><input type="file" name="snapshot" required></label>
<button><?=$t('Импортировать|Імпортувати|Import')?></button>
</form></details>
<?php if($history['items']):?>
<details><summary><?=$t('История версий|Історія версій|Version history')?> · <?=$e($history['items'][0]['label'])?></summary>
<?php foreach(array_slice($history['items'],0,20) as $entry):?>
<p><a href="<?=$e($historyUrl.'&version='.$entry['id'])?>#private-history">#<?=$entry['id']?> · <?=$e($entry['label'])?></a> · <?=$entry['created_at']?> UTC · × <?=$entry['size']?></p>
<?php endforeach?>
<?php if(count($history['items'])>20):?><a href="<?=$e($historyUrl.'&before='.$history['items'][19]['id'])?>#private-history"><?=$t('Ранее|Раніше|Older')?></a><?php endif?>
</details><?php endif?>
<?php if($snapshot=$history['selected']):?>
<h3><?=$e($snapshot['label'])?></h3>
<details open><summary><?=$t('Сохранённые строки|Збережені рядки|Saved rows')?></summary>
<ol class="history-lines" tabindex="0"><?php foreach($snapshot['rows'] as $item):?><li>
<?php if($id===50):?><strong><?=$e($item['keyword'])?></strong> → <?=$e($item['target'])?>
<?php foreach(['volume'=>'Спрос|Попит|Volume','clicks'=>'Клики|Кліки|Clicks','impressions'=>'Показы|Покази|Impressions'] as $key=>$titleMetric)if(isset($item[$key])):?>
 · <?=$t($titleMetric)?> <?=$item[$key]?>
<?php endif?>
<?php else:?><strong><?=$e($item['prompt'])?></strong> · <?=$e($item['system'].' · '.$item['model'].' · '.$item['date'])?>
<p><?=$e($item['text'])?></p><?=$e($item['links']===null?'?':implode(', ',$item['links']))?>
<?php endif?></li><?php endforeach?></ol>
</details>
<?php endif?>
<?php if($id===73):?>
<details><summary><?=$t('Расписание и результаты|Розклад і результати|Schedule and results')?></summary>
<p><?=$t('Проверяются новые загрузки и сохранённые AI Overviews. Запросы к платным API не выполняются.|Перевіряються нові завантаження та збережені AI Overviews без платних API.|Checks new uploads and saved AI Overviews without paid requests.')?></p>
<p><?=$t('Следующая проверка|Наступна перевірка|Next due')?> · <?=$history['next']?$e($history['next']).' UTC':'—'?></p>
<form method="post" action="<?=$e($historyUrl)?>">
<input type="hidden" name="csrf" value="<?=$csrf?>">
<label><?=$t('Интервал в днях|Інтервал у днях|Days between checks')?><select name="interval"><option value="0"><?=$t('Отключить|Вимкнути|Disable')?></option><option>7</option><option>14</option><option>28</option></select></label>
<button><?=$t('Применить|Застосувати|Apply')?></button></form>
<?php foreach($history['checks'] as $check):$run=json_decode($check['payload'],true,16,JSON_THROW_ON_ERROR);?>
<details><summary><?=$check['created_at']?> UTC · GEO × <?=count($run['metrics'])?> · AI Overviews × <?=count($run['overviews'])?></summary>
<?php foreach($run['metrics'] as $m):?><p>#<?=$m['version']?> · <?=$e(implode(' · ',$m['slice']))?></p>
<p><?=$t('Упоминания / цитаты / рекомендации / доля голоса|Згадки / цитати / рекомендації / частка голосу|Mentions / citations / recommendations / voice share')?></p>
<p><?php foreach(['mentions','citations','recommendations','voice'] as $metric):?> <?=$m[$metric][1]?implode(' / ',$m[$metric]):'—'?> · <?php endforeach?></p>
<?php endforeach?>
<?php foreach($run['overviews'] as $o):?><p><?=$e($o['keyword'].' · '.$o['at'].' · '.implode(', ',$o['sources']))?></p><?php endforeach?>
</details>
<?php endforeach?>
</details><?php endif?>
</section>
