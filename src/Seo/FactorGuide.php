<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/../ServiceWorkbench/Catalog.php';
use AIVisiory\ServiceWorkbench\Catalog;

/** Input routes only. A separate analysis never changes the original page snapshot. */
final class FactorGuide
{
    private const GROUPS=[
        'http'=>'A01 A04 A08 A09 A26 C04',
        'capture'=>'A02 A15 A16 A17 A20 A25 A34 B05 B06 B11 B12 B13 B25 C13 C15 C22 D12 E02 E05 E09 E11 E13 E14 E15 E16 G01 H11 M08 M09 M12 M13 M14 M15 M17 P05',
        'page'=>'A03 A07 A10 A11 A12 A13 A22 A23 A24 A27 A28 A29 A31 A35 B01 B02 B03 B04 B10 B14 B15 B16 B17 B18 B19 B22 C07 C08 C09 C11 C12 C16 C19 C20 D05 D06 D07 D08 D09 D18 E01 E03 E04 E17 G09 G14 G15 G16 G18 G27 G30 H02 H05 H10 H16 H18 I01 I02 I03 I04 I05 I06 I07 L01 L02 L03 L04 L05 L06 L07 L08 L09 L10 L11 L12 L13 L14 L15 M01 M02 M03 M04 M05 M06 M07 M10 M16 M18 M19 M20 M21 N10 N11 N15',
        'crawl'=>'A05 A06 A32',
        'inventory'=>'A14',
        'graph'=>'A18 A19 A30 B20 E06 E07 E10',
        'links'=>'A21 E08',
        'searchbot'=>'G02',
        'indexrules'=>'P11',
        'observations'=>'A33 G03 G04 G05 G06 G07 G08 G10 G11 G12 G13 G17 G19 G22 G23 G24 G25 G26 G28 G29 H01 H03 H04 H06 H07 H08 H09 H12 H14 H15 H17 H19 H21 H22 H23 H24 H28 H29 H30 H32 I08 I09 I10 I11 I12 I13 I14 I15 I16 I17 I18 K10 K11 K12 K13 K14 K17 N01 N02 N03 N07 N08 N09 N13 N14 O04 O06 O07 O08 O09 O10 O12 P09 P10 P12 P15 P17 P18 P19 P20',
        'content'=>'B07 B08 B09 B21 B23 B24 B28 B29 B30 B31 B32 C10 C14 C17 C18 C21 D01 D02 D03 D04 D10 D11 D13 D14 D15 D16 D17 D19 D20 D21 J01 J02 J03 J04 J05 J06 J09 J10 J11 J12 J14 J16 J17 O03 P04 P06 P08 P13 P16',
        'data_cannibalization'=>'B26 E12 P07',
        'competitors'=>'B27 J07',
        'data_pagespeed'=>'C01 C02 C03 C05 C06',
        'data_backlinks'=>'F01 F02 F03 F04 F05 F06 F07 F08 F09 F10 F11 F12 F13 F14 F15',
        'data_ai_mentions'=>'G20 G21',
        'schema'=>'H13 N04 N05 N06 N12',
        'scope_ga4'=>'H20 H26 O02 O14 O15 O16 O17 O18 P03 P14',
        'data_ga4'=>'H25 H27 H31 O11 O13',
        'competition'=>'J08',
        'scope_backlinks'=>'J13 O05',
        'data_keyword_research'=>'J15 J18',
        'scope_gsc'=>'J19 K09 K15 K16 K18 O01',
        'data_gsc'=>'K01 K02 K03 K04 K05 K06 K07 K08',
        'store'=>'M11 M22',
        'data_ctr_opportunities'=>'P01',
        'data_ranking_opportunities'=>'P02',
    ];

    public static function routes(string $lang):array
    {
        $catalog=Catalog::all();
        $out=[];
        $index=match($lang){'ru'=>0,'uk','ua'=>1,default=>2};
        foreach(self::GROUPS as $group=>$ids){
            [$kind,$dataset]=array_pad(explode('_',$group,2),2,null);
            $service=$dataset??match($kind){
                'graph','inventory'=>'technical_seo','links'=>'broken_links',
                'schema','store'=>'schema','competitors'=>'content_gaps',
                'competition'=>'competitor_analysis',default=>'page_seo'
            };
            $hint=match($kind){
                'page'=>['HTML страницы','HTML сторінки','Page HTML'],
                'http'=>['Ответы HTTP и переходы','Відповіді HTTP та переходи','HTTP responses and redirects'],
                'indexrules'=>['HTML и HTTP 200 с заголовками ответа','HTML і HTTP 200 із заголовками відповіді','Page HTML and HTTP 200 with response headers'],
                'searchbot'=>['HTML страницы, HTTP-ответ и robots.txt для OAI-SearchBot','HTML сторінки, HTTP-відповідь і robots.txt для OAI-SearchBot','Page HTML, HTTP response and robots.txt for OAI-SearchBot'],
                'capture'=>['Снимки страницы','Знімки сторінки','Page captures'],
                'crawl'=>['robots.txt и карта сайта','robots.txt та мапа сайту','robots.txt and sitemap'],
                'inventory'=>['Полный список URL','Повний перелік URL','Complete URL inventory'],
                'graph'=>['Страницы сайта и ссылки между ними','Сторінки сайту й посилання між ними','Site pages and links between them'],
                'links'=>['HTML и ответы по ссылкам','HTML і відповіді за посиланнями','HTML and link responses'],
                'observations'=>['Наблюдения для выбранного URL','Спостереження для вибраного URL','Observations for this URL'],
                'content'=>['HTML и данные для оценки контента','HTML і дані для оцінки вмісту','HTML and content review data'],
                'store'=>['Разметка товара и выгрузка магазина','Розмітка товару й експорт магазину','Product markup and store export'],
                'schema'=>['HTML с разметкой JSON-LD','HTML з розміткою JSON-LD','HTML with JSON-LD markup'],
                'competitors','competition'=>['Запросы страницы и конкурентов','Запити сторінки та конкурентів','Queries for this page and its competitors'],
                'scope'=>['Выгрузка с периодом и привязкой к URL','Експорт за період для вибраного URL','Export scoped to the URL and date range'],
                'data'=>['Данные проекта за выбранный период','Дані проєкту за вибраний період','Project data for the selected period']
            };
            $field=match($kind){
                'http'=>'http_evidence','capture','searchbot','indexrules'=>'page_capture','crawl'=>'crawl_evidence',
                'inventory'=>'url_inventory','graph'=>'site_graph','links'=>'link_responses',
                'content'=>'page_capture.content_review','observations'=>'page_capture.content_review.observed',
                'store'=>'schema_review.exports','scope'=>'factor_context',default=>''
            };
            foreach(explode(' ',$ids) as $id){
                if(isset($out[$id])||!isset($catalog[$service]))throw new \LogicException('Invalid route '.$id);
                $out[$id]=['service'=>$service,'title'=>Catalog::title($service,$lang,$catalog),
                    'input'=>$hint[$index],'field'=>$field,'page'=>!in_array($kind,['data','inventory','graph'],true)];
            }
        }
        return $out;
    }
}
