<?php
declare(strict_types=1);
namespace AIVisiory\Research;
$intents=[$t('Покупка|Купівля|Purchase'),$t('Сравнение|Порівняння|Comparison'),$t('Информация|Інформація|Information')];
?>
<section class="discovery" id="keywords">
<h2><?=$t('Карта спроса|Карта попиту|Demand map')?> · DEMO</h2>
<p><?= $e(Sample::MARKETS[$s->market]) ?> · en-US · <?=Sample::DEVICES[$s->device]?> · 2026-11-28 · v1</p>
<p><?=$t('Главная тема выбирается по сумме общих URL в ТОП-10, при равенстве по спросу. Проверьте, совпадает ли намерение перед объединением страниц.|Головна тема за сумою спільних URL у ТОП-10, далі за попитом. Перевірте намір перед об’єднанням сторінок.|Parent by total shared top-ten URLs, then demand. Check intent before merging pages.')?></p>
<ul><?php foreach(Discovery::topics($s) as [$members,$overlap,$demand]): ?>
<li><strong><?=$e($members[0])?></strong> · Σ URL <?=$overlap?> · <?=$demand??'—'?> / <?=$t('мес.|міс.|mo')?> · <?=$e(implode(', ',$members))?></li>
<?php endforeach?></ul>
<p><?=$t('Спрос по городу за ноябрь. Тренд за сентябрь–ноябрь к июню–августу при базе от 100. Потенциал переходов ≈ спрос × 0,3 / позицию. KGR — эвристика allintitle / спрос. Без клика — отдельная выборка поведения. Все измерения синтетические.|Попит міста за листопад. Тренд вересень–листопад до червня–серпня від 100. Переходи ≈ попит × 0,3 / позицію. KGR — евристика allintitle / попит. Без кліку — окрема вибірка поведінки. Дані синтетичні.|November city volume. Sep–Nov vs Jun–Aug, baseline ≥100. Estimated clicks ≈ volume × 0.3 / rank. KGR is an allintitle / volume heuristic. Zero clicks use a separate behavior sample. Synthetic observations only.')?></p>
<label><?=$t('Слов от|Слів від|Minimum words')?><input id="min-words" type="number" min="1" value="1"></label>
<label><?=$t('Спрос от|Попит від|Minimum volume')?><input id="min-demand" type="number" min="0" value="0"></label>
<label><?=$t('Намерение|Намір|Intent')?><select id="intent"><option value="">—</option><?php foreach($intents as $j=>$name):?><option value="<?=$j?>"><?=$name?></option><?php endforeach?></select></label>
<label><?=$t('Пакет фраз из каталога, по одной в строке, до 100|Фрази з каталогу, по одній у рядку, до 100|Catalog phrases, one per line, up to 100')?><textarea maxlength="8000" id="batch"></textarea></label>
<label><?=$t('Тег списка|Тег списку|List tag')?><input id="list-tag" maxlength="26"></label>
<?php if($history!==null):?>
<form id="save-keywords" method="post" action="<?=$e($historyUrl)?>#private-history">
<input type="hidden" name="csrf" value="<?=$csrf?>">
<input type="hidden" name="nonce" value="<?=bin2hex(random_bytes(16))?>">
<input type="hidden" name="selection"><input type="hidden" name="label">
<button type="submit" id="keep-list" disabled><?=$t('Сохранить список в проекте|Зберегти список у проєкті|Save list to project')?></button>
</form>
<?php else:?>
<button type="button" id="keep-list"><?=$t('Сохранить версию до перезагрузки|Зберегти версію до перезавантаження|Snapshot until reload')?></button>
<?php endif?>
<button type="button" id="export-list">CSV · DEMO</button>
<p role="status" id="demand-status"></p>
<ol id="versions"></ol>
<?php foreach($s->ideas as $i=>$idea):
    $v=$idea['search_volume'];
    $rank=$s->ranks[$s->host][$i]??null;
    $potential=$rank&&$v!==null?(int)round($v*.3/$rank):null;
    $intent=[0,1,2,0,2,1,0,2,2][$i];
    $titles=[320,980,82,460,160,null,1800,230,560][$i];
    if($s->market&&$titles!==null)$titles=(int)round($titles*.75);
    $trend=Discovery::trend($idea['trend']);
    $behavior=[17,21,32,12,29,null,40,24,16][$i];
?>
<details data-key="<?=$e($idea['keyword'])?>" data-intent="<?=$intent?>" data-volume="<?=$v?>" data-clicks="<?=$potential?>">
<summary><?=$e($idea['keyword'])?> · <?=$v??'—'?> · <?=$intents[$intent]?></summary>
<p><?=$e($idea['volume_source'])?> · Δ <?=$trend===null?'—':$trend.'%'?> · KGR <?=Discovery::ratio($titles,$v)??'—'?> (<?=$titles??'—'?> / <?=$v??'—'?>) · <?=$t('Без клика|Без кліку|Zero clicks')?> <?=$behavior===null?'—':$behavior.' / 100'?> · <?=$t('Переходы|Переходи|Clicks')?> ≈ <?=$potential??'—'?></p>
<label><?=$t('Цель|Ціль|Target')?> <select class="target"><?php foreach(Sample::PATHS as $k=>$path):?><option <?=$k===$i?'selected':''?>><?=$e('https://'.$s->host.$path)?></option><?php endforeach?></select></label>
</details>
<?php endforeach?>
<details><summary><?=$t('Вопросы, языки и сезонность|Питання, мови та сезонність|Questions, languages and seasonality')?></summary>
<p>Google Ads · en-US · how to fit a helmet → bike helmet vs skate helmet · <?=$s->ideas[4]['search_volume']??'—'?> → <?=$s->ideas[5]['search_volume']??'—'?></p>
<p>Google Ads · es-US · cómo ajustar un casco · <?=$s->market?80:120?> · 2026-11</p>
<p>buy city bike · en-US · 2024 → 2025 · DEMO</p>
<?php
$history=[];
foreach([2024,2025] as $year)foreach([900,960,1080,1340,1600,1810,1920,1820,1710,1430,1060,980] as $m=>$baseVolume)
    $history[]=['year'=>$year,'month'=>$m+1,'search_volume'=>(int)round(($baseVolume+($year-2024)*100)*($s->market?.8:1))];
$pairs=Discovery::seasons($history,2025);
?>
<p><?=$pairs?implode(' · ',array_map(static fn($m,$p)=>sprintf('%02d: %d → %d',$m,...$p),array_keys($pairs),$pairs)):'—'?></p>
</details>
</section>
<section class="discovery">
<h2><?=$t('Смена лидера по кликам|Зміна лідера за кліками|Click leader changes')?> · GSC DEMO</h2>
<p>buy city bike · US · <?=Sample::DEVICES[$s->device]?> · 2026-11-15–21 → 2026-11-22–28</p>
<?php
$windows=[['/city'=>41,'/guide/commute'=>12],['/city'=>23,'/guide/commute'=>37]];
$leaders=[];
foreach($windows as $scores){
    arsort($scores);
    $leaders[]='https://'.$s->host.array_key_first($scores);
}
?>
<p><?=$e(implode(' → ',$leaders))?></p>
<ul><?php foreach(array_intersect_key(...$windows) as $path=>$first):?>
<li><?=$e('https://'.$s->host.$path)?> · <?=$first?> → <?=$windows[1][$path]?></li>
<?php endforeach?></ul>
<p><?=$t('Сравните намерение обеих страниц и проверьте лидера через неделю.|Зіставте наміри обох сторінок і перевірте лідера за тиждень.|Compare both pages’ intent and check the leader next week.')?></p>
</section>
