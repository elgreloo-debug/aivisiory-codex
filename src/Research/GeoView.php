<?php
declare(strict_types=1);
namespace AIVisiory\Research;
$tones=[$t('Позитивная|Позитивна|Positive'),$t('Нейтральная|Нейтральна|Neutral'),$t('Негативная|Негативна|Negative'),$t('Не определена|Не визначена|Unknown')];
$prompts=['Where should I buy a city bike?','Which shop sells helmets?','How long is the warranty?','Who repairs bicycles?'];
$format=static fn($pair)=>$pair[1]?$pair[0].' / '.$pair[1].' ('.round(100*$pair[0]/$pair[1],1).'%)':'—';
$brand=$s->host;
$other=$s->competitor;
$aliases=[$brand=>['City Gear','CityGear'],$other=>['City Gear','Bikes']];

?>
<section class="discovery" id="geo">
<h2><?=$t('Видимость бренда в ИИ|Видимість бренду в ШІ|AI brand visibility')?> · DEMO</h2>
<p><?=$e(Sample::MARKETS[$s->market])?> · en-US · <?=Sample::DEVICES[$s->device]?> · 2026-11-21 → 2026-11-28 · v1</p>
<p><?=$t('Синтетические ответы и ручная разметка. Упоминания считаются один раз на бренд в ответе. Доля голоса учитывает все упоминания в группе. Цитаты считаются по известным спискам ссылок, рекомендации по коммерческим вопросам. Контрольная группа|Синтетичні відповіді та ручна розмітка. Одна згадка бренду на відповідь. Частка голосу серед згадок групи. Цитати лише за відомими посиланнями, рекомендації за комерційними питаннями. Група|Synthetic answers and manual annotations. One mention per brand per answer. Voice share uses group mentions. Citations require known sources. Recommendations use commercial questions. Group')?> · <?=$e(implode(', ',$s->sites))?></p>
<p>City Gear / CityGear → <?=$e($brand)?> · City Gear / Bikes → <?=$e($other)?> · <?=$t('Без домена совпадение названий исключено|Без домену збіг назв виключено|Ambiguous aliases excluded without a domain')?></p>
<?php foreach(['ChatGPT','Gemini','Perplexity','Copilot','Claude','Google AI Mode'] as $idx=>$system):
    $runs=[];
    foreach(['2026-11-21','2026-11-28'] as $week=>$date){
        $answers=[];
        $model='demo-'.($idx===4&&$week?2:1);
        foreach($prompts as $j=>$question){
            $own=($idx+$week+$j+$s->market+$s->device)%3!==0;
            $entity=Discovery::entity('City Gear',$own?$brand:$other,$aliases);
            $recommended=$j===0;
            $text=match($j){
                0=>"I recommend $entity for city bikes.",
                1=>$own?"$entity and $other list helmets.":"$entity lists helmets.",
                2=>"$entity offers only 12 months of cover.",
                3=>"Repair services at $entity are unconfirmed."
            };
            $links=$j===3?null:($j===2?[]:['https://'.$entity.Sample::PATHS[$j===0?0:3]]);
            $answers[]=['system'=>$system,'model'=>$model,'market'=>Sample::MARKETS[$s->market],
                'language'=>'en-US','mode'=>'demo-search','date'=>$date,'prompt'=>$question,'version'=>1,
                'text'=>$text,'entities'=>$j===1?[$entity,$other]:[$entity],'commercial'=>$j<2,
                'recommended'=>$recommended,'links'=>$links,'tone'=>$tones[$j],'warranty'=>$j===2?12:null];
        }
        $runs[]=Discovery::radar($answers,$s->sites);
        $samples[$week]=$answers;
    }
    [$prior,$now]=$runs;
    $delta=Discovery::delta($prior,$now);
?>
<details class="geo-system"><summary><?=$system?> · <?=$t('Упоминания|Згадки|Mentions')?> <?=$format($now['mentions'])?></summary>
<p><?=$t('Доля голоса|Частка голосу|Share of voice')?> <?=$format($now['voice'])?> · <?=$t('Цитаты|Цитати|Citations')?> <?=$format($now['citations'])?> · <?=$t('Рекомендации|Рекомендації|Recommendations')?> <?=$format($now['recommendations'])?></p>
<p><?=$prior['slice'][1]?> → <?=$model?> · <?=$format($prior['mentions'])?> → <?=$format($now['mentions'])?> · Δ <?=$delta??$t('Смена модели, сравнение отключено|Зміна моделі, порівняння вимкнено|Model changed, comparison disabled')?></p>
<?php foreach($samples as $set): ?>
<details><summary><?=$set[0]['date']?> · <?=$set[0]['mode']?> · <?=$set[0]['model']?></summary>
<ol lang="en"><?php foreach($set as $a):?>
<li><strong><?=$e($a['prompt'])?> v1</strong><br><?=$e($a['text'])?> · <?=$a['tone']?> · URL <?=$e($a['links']===null?'?':(implode(', ',$a['links'])?:'∅'))?>
<?php if($a['warranty']!==null&&in_array($brand,$a['entities'],true)&&$a['warranty']!==24):?>
<p><?=$t('Проверить гарантию по карточке компании|Перевірити гарантію за карткою компанії|Verify against company warranty')?> · <?=$a['warranty']?> ≠ 24 mo.</p>
<?php if($history===null):?><label><input type="checkbox" class="review-claim"> <?=$t('В очередь проверки до перезагрузки|У чергу перевірки до перезавантаження|Queue for review until reload')?></label><?php endif?>
<?php endif?></li>
<?php endforeach?></ol></details>
<?php endforeach?>
<?php if($now['gaps']):?><p><?=$t('Цитируют конкурента. Добавьте подтверждённый срок гарантии (24 месяца по демо-карточке) и повторите вопрос в тех же условиях.|Цитують конкурента. Додайте підтверджений строк гарантії (24 місяці за демо-карткою) та повторіть питання в тих самих умовах.|Competitor cited. Add the verified warranty (24 months in the demo record) and repeat under identical conditions.')?> <?=$e(implode(', ',$now['gaps']))?></p><?php endif?>
</details>
<?php endforeach?>
<?php if($history===null):?><details><summary><?=$t('План повторной проверки|План повторної перевірки|Recheck plan')?> · DEMO</summary>
<p><?=$t('Только расчёт расписания, без фоновых запусков. Один повтор при временном сбое. Бюджет|Лише розрахунок розкладу, без фонових запусків. Один повтор за тимчасового збою. Бюджет|Schedule preview only, no background jobs. One retry on transient failure. Budget')?> $0</p>
<label><?=$t('Интервал в днях|Інтервал у днях|Interval in days')?><select id="geo-days"><option>7</option><option>14</option><option>28</option></select></label>
<p id="geo-plan" role="status"></p>
</details><?php endif?>
</section>
<section class="discovery">
<h2><?=$t('Переходы и роботы|Переходи та роботи|Referrals and bots')?> · DEMO</h2>
<p>2026-11-28 · <?=$t('Все рынки и устройства|Усі ринки й пристрої|All markets and devices')?></p>
<p>GA4 · <?=$t('Источник / страница / сеансы / целевые события / доход|Джерело / сторінка / сеанси / ключові події / дохід|Referrer / landing / sessions / key events / revenue')?></p>
<ul><?php foreach([['chatgpt.com','/city',32,4,14200],['perplexity.ai','/repair',12,1,4200]] as [$ref,$landing,$sessions,$events,$cents]): ?>
<li><?=$e($ref.' · https://'.$s->host.$landing)?> · <?=$sessions?> · <?=$events?> · USD <?=number_format($cents/100,2)?></li>
<?php endforeach?></ul>
<p><?=$t('Фрагмент журнала. Имя робота само по себе не подтверждает источник.|Фрагмент журналу. Назва робота сама не підтверджує джерело.|Log sample. Agent names alone do not verify identity.')?></p>
<ul><?php foreach([['GPTBot','/city',200,14380,true],['GPTBot','/repair',403,230,false]] as [$agent,$path,$status,$bytes,$verified]):?>
<li><?=$verified?$t('Подтверждён|Підтверджено|Verified'):$t('Не подтверждён|Не підтверджено|Unverified')?> · <?=$e($agent.' · https://'.$s->host.$path)?> · HTTP <?=$status?> · <?=$bytes?> B</li>
<?php endforeach?></ul>
</section>
