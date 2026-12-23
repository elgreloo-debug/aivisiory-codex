<?php
declare(strict_types=1);
?>
<details id="traffic-check" class="panel" <?=$planId?'open':''?>>
<summary><?=$tr('Точность прогноза посещений|Точність прогнозу відвідувань|Traffic forecast accuracy')?></summary>
<p><?=$tr('Сохраните план с visits, пустым actual и complete=false. Затем загрузите завершённую версию с фактическими визитами в actual и complete=true. Откройте её и выберите более ранний прогноз в разделе «Мои версии».|Збережіть план із visits, порожнім actual і complete=false. Завантажте завершену версію з фактичними візитами в actual і complete=true. Відкрийте її та виберіть попередній прогноз у розділі «Мої версії».|Save a plan with visits, blank actual and complete=false. Upload a completed version with observed visits in actual and complete=true. Open it and select an earlier forecast in My versions.')?></p>
<?php if($planId):?>
<p><?=$tr('Прогноз|Прогноз|Forecast')?> #<?=$planId?> → <?=$tr('Факт|Факт|Actual')?> #<?=$version?> · <?=$tr('Сравнено|Зіставлено|Matched')?> <?=$accuracy['pairs']?> · <?=$tr('Исключено|Виключено|Excluded')?> <?=$accuracy['excluded']?></p>
<p><?=$tr('Учитывается одна строка на дату и валюту в каждой версии. Проверьте, что источник и охват совпадают.|Враховано один рядок на дату й валюту в кожній версії. Перевірте однакові джерело та охоплення.|Only one row per date and currency in each version qualifies. Check that the source and scope match.')?></p>
<?php if($accuracy['pairs']):?>
<dl class="metrics">
<div><dt><?=$tr('Средняя абсолютная ошибка, визиты|Середня абсолютна помилка, візити|Mean absolute error in visits')?></dt><dd><?=$accuracy['mae']?></dd></div>
<div><dt><?=$tr('Прогноз минус факт, в среднем|Прогноз мінус факт, у середньому|Mean forecast minus actual')?></dt><dd><?=$accuracy['bias']?></dd></div>
<div><dt><?=$tr('Сумма ошибок по модулю к числу визитов|Сума абсолютних помилок до кількості візитів|Total absolute error relative to visits')?></dt><dd><?=$accuracy['wape']===null?$tr('Нет визитов|Немає візитів|No visits'):$accuracy['wape'].'%'?></dd></div>
<div><dt><?=$tr('В диапазоне прогноза|У межах прогнозу|Within forecast range')?></dt><dd><?=$accuracy['inside']?> / <?=$accuracy['pairs']?></dd></div>
</dl>
<?php else:?><p role="status"><?=$tr('Нет сопоставимых дат. Проверьте повторы, валюту, целое число визитов и полноту сбора.|Немає зіставних дат. Перевірте дублікати, валюту, ціле число візитів і повноту збору.|No comparable dates. Check duplicates, currency, whole visits and collection status.')?></p><?php endif?>
<?php endif?>
</details>
