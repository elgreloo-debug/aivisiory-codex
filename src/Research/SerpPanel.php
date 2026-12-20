<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/GoogleSerp.php';
final class SerpPanel
{
    public static function show(int $project,string $host,string $lang):void
    {
        if (getenv('AIVISIORY_SERP_REPORTS')!=='1') return;
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        try {
            $identity=\AIVisiory\Security\Security::requireIdentity($_SESSION);
            $rows=GoogleSerp::history(\AIVisiory\Infrastructure\Db::connect(),$identity['tenant_id'],$identity['user_id'],$project,$host);
        } catch (\Throwable) {
            echo '<p role="alert">DataForSEO · ',$t('История недоступна','Історія недоступна','History unavailable'),'</p>';
            return;
        }
        if (!$rows) return;
        self::panel($rows,$host,$lang);
    }

    public static function panel(array $rows,string $host,string $lang):void
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        ?>
<section class="panel" id="serp-snapshots">
<h2>Google · <?=$e($host)?> · DataForSEO</h2>
<p><?=$t('Сохранённая выдача','Збережена видача','Saved results')?> · US / English / Desktop · TOP 10</p>
<?php foreach ($rows as $index=>$r): ?>
<details <?=$index===0?'open':''?>>
<summary><?=$e($r['keyword'])?> · <?=$e($r['at'])?> UTC</summary>
<?php if ($r['suggestion']!==''): ?>
<p><?=$t('Google предложил вариант','Google запропонував варіант','Google suggested')?> «<?=$e($r['suggestion'])?>».</p>
<?php endif; ?>
<p><?=$t('Позиция домена','Позиція домену','Domain rank')?> · <strong><?=isset($r["position"])?(int)$r["position"]:$t('не подтверждена','не підтверджено','unconfirmed')?></strong></p>
<h3><?=$t('Органические результаты','Органічні результати','Organic results')?> · <?=count($r['organic'])?></h3>
<ol>
<?php foreach ($r['organic'] as [$rank,$domain,$title,$indirect]): ?>
<li value="<?=(int)$rank?>"><b><?=$e($domain?:'—')?><?=$indirect?' *':''?></b> · <?=$e($title)?></li>
<?php endforeach; ?>
</ol>
<?php if (in_array(true,array_column($r['organic'],3),true)): ?>
<p>* <?=$t('Домен взят из видимого адреса. Ссылка ведёт через Google и не подтверждает позицию сайта.',
'Домен узято з видимої адреси. Посилання через Google не підтверджує позицію сайту.',
'Displayed domain only. Google redirects do not confirm site rank.')?></p>
<?php endif; ?>
<?php foreach (['sources'=>'AI Overview · '.$t('источники','джерела','sources'),
'questions'=>$t('Другие вопросы','Інші запитання','People also ask'),
'related'=>$t('Похожие запросы','Схожі запити','Related searches')] as $k=>$title):
if (!$r[$k]) continue; ?>
<details><summary><?=$title?> · <?=count($r[$k])?></summary><ul>
<?php foreach ($r[$k] as $v): ?><li><?=$e($v?:'—')?></li><?php endforeach; ?>
</ul></details>
<?php endforeach; ?>
<?php if ($r['suggestion']!==''): ?>
<p><strong><?=$t('Как проверить','Як перевірити','How to verify')?></strong> · <?=$t(
'Сравните написание бренда с запросами GSC. Проверьте заголовок главной страницы. Подсказка Google сама по себе не доказывает проблему индексации.',
'Звірте назву бренду із запитами GSC та заголовком головної сторінки. Підказка Google не доводить проблеми індексації.',
'Compare the brand spelling with GSC queries and the homepage title. A suggestion alone does not establish an indexing issue.')?></p>
<?php endif; ?>
</details>
<?php endforeach; ?>
</section>
<?php
    }
}
