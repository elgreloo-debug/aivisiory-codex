<?php
declare(strict_types=1);
namespace AIVisiory\Research;
$historyUrl=html_entity_decode($url($id),ENT_QUOTES,'UTF-8');
$csrf=$e($history['csrf']);
$retryUpload=$history['invalid']&&isset($_FILES['snapshot']);
$draft=$retryUpload&&is_string($_POST['label']??null)?$_POST['label']:'';
if(strlen($draft)>320||preg_match('/[\x00-\x1f]/u',$draft)!==0)$draft='';
?>
<script defer src="/aivisiory/assets/js/research-history.js"></script>
<section class="discovery" id="private-history"
 data-keywords="<?=$t('Ключевые слова|Ключові слова|Keywords')?>"
 data-geo="<?=$t('Мониторинг видимости в ИИ|Моніторинг видимості в ШІ|AI visibility monitoring')?>">
<h2><?=$id===50?$t('Мои списки запросов|Мої списки запитів|My keyword lists'):$t('Мои проверки GEO|Мої перевірки GEO|My GEO checks')?></h2>
<?php if($history['invalid']):?><p role="alert"><?=$t('Неверный формат, домен, размер или конфликт строк. Ничего не сохранено.|Неправильний формат, домен, розмір або конфлікт рядків. Нічого не збережено.|Invalid format, domain, size or conflicting rows. Nothing saved.')?></p><?php endif?>
<details<?=$retryUpload?' open':''?>><summary><?=$t('Добавить версию|Додати версію|Add version')?> · 1 MiB</summary>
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
<label><?=$t('Название|Назва|Name')?><input name="label" required maxlength="80" value="<?=$e($draft)?>"></label>
<label><?=$t('Файл|Файл|File')?><input type="file" name="snapshot" required></label>
<button data-loading="<?=$t('Сохраняем…|Зберігаємо…|Saving…')?>"><?=$t('Импортировать|Імпортувати|Import')?></button>
</form></details>
<details<?=isset($params['versions_sort'])||isset($params['before'])?' open':''?>>
<summary><?=$t('История версий|Історія версій|Version history')?></summary>
<?=$history['versions']?>
</details>
<?php if($snapshot=$history['selected']):?>
<h3><?=$e($snapshot['label'])?></h3>
<?php if(!empty($snapshot['previous_id'])):?>
<p class="history-match"><?=$t('Строки совпадают с предыдущей версией.|Рядки збігаються з попередньою версією.|Rows match the previous version.')?>
<a href="<?=$e($historyUrl.'&version='.(int)$snapshot['previous_id'])?>#private-history"><?=$t('Открыть предыдущую версию|Відкрити попередню версію|Open previous version')?> →</a></p>
<?php endif?>
<details open><summary><?=$t('Сохранённые строки|Збережені рядки|Saved rows')?></summary>
<div class="history-lines" tabindex="0"><?=$snapshot['table']?></div>
</details>
<?php endif?>
<?php if($id===73):?>
<details id="geo-history" <?=($private??false)||isset($params['geo_view'])||isset($params['geo_sort'])?'open':''?>><summary><?=$t('Расписание и результаты|Розклад і результати|Schedule and results')?></summary>
<p><?=$t('Проверяются новые загрузки и сохранённые AI Overviews. Запросы к платным API не выполняются.|Перевіряються нові завантаження та збережені AI Overviews без платних API.|Checks new uploads and saved AI Overviews without paid requests.')?></p>
<p><?=$t('Следующая проверка|Наступна перевірка|Next due')?> · <?=$history['next']?$e($history['next']).' UTC':'—'?></p>
<form method="post" action="<?=$e($historyUrl)?>">
<input type="hidden" name="csrf" value="<?=$csrf?>">
<label><?=$t('Интервал в днях|Інтервал у днях|Days between checks')?><select name="interval"><option value="0"><?=$t('Отключить|Вимкнути|Disable')?></option><?php foreach([7,14,28] as $days):?><option<?=$history['interval']===$days?' selected':''?>><?=$days?></option><?php endforeach?></select></label>
<button><?=$t('Применить|Застосувати|Apply')?></button></form>
<?php if($history['scheduled']!==''):?>
<p><?=$t('Выберите число в таблице, чтобы открыть проверку. Версия ведёт к исходным ответам. Знак «—» означает, что долю нельзя вычислить.|Виберіть число в таблиці, щоб відкрити перевірку. Версія веде до вихідних відповідей. Знак «—» означає, що частку обчислити неможливо.|Select a count to inspect a check. Version numbers open the original responses. A dash means the ratio is unavailable.')?></p>
<?=$history['scheduled']?>
<?php else:?><p><?=$t('Проверок по расписанию пока нет.|Перевірок за розкладом ще немає.|No scheduled checks yet.')?></p><?php endif?>
</details><?php endif?>
</section>
