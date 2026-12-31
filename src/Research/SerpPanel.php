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

    // Rows are ordered newest first. Never jump over an unconfirmed result.
    private static function previous(array $rows,int $index):?array
    {
        $current=$rows[$index];
        if(!isset($current['position'])||$current['suggestion']!=='')return null;
        foreach(array_slice($rows,$index+1) as $prior){
            if(($prior['market']??'US/en')!==($current['market']??'US/en')||$prior['keyword']!==$current['keyword'])continue;
            if($prior['at']>=$current['at']||$prior['suggestion']!==''||!isset($prior['position']))return null;
            return $prior;
        }
        return null;
    }

    public static function panel(array $rows,string $host,string $lang):void
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        ?>
<section class="panel" id="serp-snapshots">
<h2>Google · <?=$e($host)?> · DataForSEO</h2>
<p><?=$t('Сохранённая выдача','Збережена видача','Saved results')?> · Desktop · TOP 10</p>
<?php foreach ($rows as $index=>$r): ?>
<details data-serp-market="<?=$e($r['market']??'US/en')?>" data-serp-query="<?=$e($r['keyword'])?>" data-serp-time="<?=$e($r['at'])?>" data-serp-corrected="<?=$r['suggestion']!==''?1:0?>" <?=$index===0?'open':''?>>
<summary><?=$e($r['keyword'])?> · <?=$e($r['market']??'US/en')?> · <?=$e($r['at'])?> UTC</summary>
<?php if ($r['suggestion']!==''): ?>
<p><?=$t('Google предложил вариант','Google запропонував варіант','Google suggested')?> «<?=$e($r['suggestion'])?>».</p>
<?php endif; ?>
<p><?=$t('Позиция домена','Позиція домену','Domain rank')?> · <strong><?=isset($r["position"])?(int)$r["position"]:$t('не подтверждена','не підтверджено','unconfirmed')?></strong></p>
<?php if($prior=self::previous($rows,$index)):
$gain=$prior['position']-$r['position']; ?>
<p class="rank-change"><?=$e($prior['at'])?> UTC · #<?=(int)$prior['position']?> → #<?=(int)$r['position']?> ·
<?=$gain>0?$t('Рост','Зростання','Improved'):($gain<0?$t('Падение','Падіння','Dropped'):$t('Без изменений','Без змін','Unchanged'))?> <?=abs($gain)?></p>
<?php if($gain<0):?><p><?=$t('Сверьте клики и показы по этому запросу в GSC. Проверьте, какая страница отвечает на запрос у лидера.',
'Звірте кліки й покази за цим запитом у GSC. Перевірте сторінку лідера.',
'Compare query clicks and impressions in GSC and inspect the leading result.')?></p><?php endif;endif?>
<?php if(in_array('ai_overview',$r['features']??[],true)):?>
<p>AI Overview · <?=($r['domain_cited']??false)===true
?$t('Есть ссылка на домен проекта','Є посилання на домен проєкту','Project domain cited')
:$t('Ссылка на домен не подтверждена','Посилання на домен не підтверджено','Domain citation unconfirmed')?></p>
<?php endif?>
<h3><?=$t('Органические результаты','Органічні результати','Organic results')?> · <?=count($r['organic'])?></h3>
<ol>
<?php foreach ($r['organic'] as [$rank,$domain,$title,$indirect]): ?>
<li value="<?=(int)$rank?>" data-competitor="<?=$e(preg_replace('~^www\.~i','',$domain)!==preg_replace('~^www\.~i','',$host)?$domain:'')?>"><b><?=$e($domain?:'—')?><?=$indirect?' *':''?></b> · <span><?=$e($title)?></span></li>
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
