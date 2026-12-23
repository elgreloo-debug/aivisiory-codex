<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** One net total per URL/date/currency. Never sum alternate attribution models. */
final class PageProfit
{
    public static function render(array $rows,callable $tr,bool $demo):string
    {
        $options='';
        foreach(array_reverse($rows) as $row){
            if($row['model']!=='net')continue;
            $digits=Study::precision($row['currency']);
            $amount=number_format($row['amount'],$digits,'.','');
            $label=implode(' · ',[$row['date'],$row['url'],$amount.' '.$row['currency']]);
            $options.='<option data-digits="'.$digits.'" data-amount="'.$amount.'" data-unit="'
                .htmlspecialchars($row['currency'],ENT_QUOTES,'UTF-8').'">'.htmlspecialchars($label,ENT_QUOTES,'UTF-8').'</option>';
        }
        if(!$options)return '';
        return '<details class="panel" id="page-profit" hidden><summary>'.($demo?'DEMO · ':'')
            .$tr('Прибыль страницы после затрат|Прибуток сторінки після витрат|Page profit after costs').'</summary>'
            .'<p>'.$tr('Выберите выручку после возвратов. Укажите расходы за тот же день в той же валюте. Значения остаются в этой вкладке.|Виберіть виторг після повернень. Вкажіть витрати за той самий день у тій самій валюті. Дані залишаються в цій вкладці.|Select revenue net of refunds. Enter same-day costs in the same currency. Entries stay in this tab.').'</p>'
            .'<label>'.$tr('Дата, страница и выручка|Дата, сторінка та виторг|Date, page and revenue').'<select>'.$options.'</select></label>'
            .'<label>'.$tr('Себестоимость товаров или услуг|Собівартість товарів або послуг|Cost of goods or services')
            .'<input type="text" inputmode="decimal" maxlength="18" autocomplete="off"></label>'
            .'<label>'.$tr('Реклама, доставка и комиссии|Реклама, доставка й комісії|Ads, shipping and fees')
            .'<input type="text" inputmode="decimal" maxlength="18" autocomplete="off"></label>'
            .'<p>'.$tr('Результат до налогов|Результат до податків|Pre-tax result').' · <output data-empty="'
            .$tr('Заполните оба поля. Если затрат нет, укажите 0.|Заповніть обидва поля. За відсутності витрат вкажіть 0.|Fill both fields. Enter 0 for no costs.')
            .'" data-error="'.$tr('Проверьте расходы. Допустимо знаков после запятой|Перевірте витрати. Допустимо знаків після коми|Check costs. Allowed decimal places')
            .'"></output></p></details>';
    }
}
