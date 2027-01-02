<?php
declare(strict_types=1);
namespace AIVisiory\Ui;

/** One server-rendered result for normal navigation and progressive enhancement. */
final class GridTable
{
    private static function e(string $text):string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function render(Grid $grid,string $p,array $base,int $total,string $caption,array $headings,
                                  string $rows,string $empty,string $hint,string $notice,array $columnKeys):string
    {
        [$find,$noResults,$more,$prev,$failed,$busy,$asc,$desc]=match($grid->language()){
            'ru'=>['Поиск','Ничего не найдено. Измените запрос.','Показать ещё','Назад',
                'Не удалось обновить список. Повторите поиск.','Загрузка…','По возрастанию','По убыванию'],
            'uk','ua'=>['Пошук','Нічого не знайдено. Змініть запит.','Показати ще','Назад',
                'Не вдалося оновити список. Повторіть пошук.','Завантаження…','За зростанням','За спаданням'],
            default=>['Search','No matches. Try another search.','Show more','Previous',
                'Unable to refresh the list. Try searching again.','Loading…','Ascending','Descending']
        };
        foreach (['fragment','sort','dir','q','page','blocks'] as $key) unset($base[$p.$key]);
        $base=[$p.'sort'=>$grid->sort,$p.'dir'=>strtolower($grid->direction)]+$base;
        $params=($grid->search===''?[]:[$p.'q'=>$grid->search])+$base;
        $url=static fn(array $changes)=>'?'.self::e(http_build_query($changes+$params,'','&')).'#'.$p.'rows';
        $title=self::e($caption);
        $result='<div data-grid-result="'.$p.'" data-offset="'.$grid->offset.'" data-total="'.$total.'" data-sort="'
            .self::e($grid->sort).'" data-dir="'.strtolower($grid->direction).'" data-grid-limit="'.$grid->limit.'">'.$notice;
        if ($rows==='') {
            $result.='<p class="aiv-grid-empty">'.self::e($grid->search!==''?$noResults:$empty).'</p>';
            if ($grid->search!=='') {
                $clear=match ($grid->language()) {
                    'ru'=>'Сбросить поиск','uk','ua'=>'Скинути пошук',default=>'Clear search'
                };
                $result.='<a data-grid-clear href="'.$url([$p.'q'=>null]).'">'.$clear.'</a>';
            }
        } else {
            $result.='<div class="table-scroll" tabindex="0" role="region" aria-label="'.$title.'"><table><caption>'
                .$title.'</caption><thead><tr>';
            foreach ($headings as $key=>$label) {
                $label=self::e($label);
                if (!array_key_exists($key,$grid->labels())) {
                    $result.='<th scope="col">'.$label.'</th>';
                    continue;
                }
                $active=$grid->sort===$key;
                $ascending=$active&&$grid->direction==='ASC';
                $sort=$active?' aria-sort="'.($ascending?'ascending':'descending').'"':'';
                if (isset($columnKeys[$key])) {
                    $sort.=' data-key="'.self::e($columnKeys[$key]).'" data-label="'.$label.'"';
                }
                $href=$url([$p.'sort'=>$key,$p.'dir'=>$ascending?'desc':'asc']);
                $result.='<th scope="col"'.$sort.'><a data-grid-sort="'.self::e((string)$key).'" href="'.$href
                    .'" title="'.($ascending?$desc:$asc).'">'.$label.' <span aria-hidden="true">'
                    .($active?($ascending?'↑':'↓'):'↕').'</span></a></th>';
            }
            $result.='</tr></thead><tbody>'.$rows.'</tbody></table></div>';
        }
        $result.='<div class="aiv-grid-pager"><span role="status" aria-atomic="true" data-grid-count><span data-grid-start>'
            .($total?min($total,$grid->offset+1):0).'</span>–'.min($total,$grid->offset+$grid->limit).' / '.$total.'</span>';
        if (isset($grid->labels()['original'])&&!isset($headings['original'])&&$grid->sort!=='original') {
            $result.='<a data-grid-sort="original" href="'.$url([$p.'sort'=>'original',$p.'dir'=>'asc']).'">'
                .self::e($grid->labels()['original']).'</a>';
        }
        if ($grid->page>1) {
            $result.='<a data-grid-prev rel="prev" href="'.$url([$p.'page'=>$grid->page-1]).'">'.$prev.'</a>';
        }
        $next=$grid->page+$grid->blocks;
        if ($grid->offset+$grid->limit<$total&&$next<=100000) {
            $result.='<a data-grid-more class="grid-more" rel="next" href="'.$url([$p.'page'=>$next]).'">'
                .'<span aria-hidden="true">↓</span>'.$more.'</a>';
        }
        $result.='</div></div>';
        if ($grid->fragment) return $result;
        // Include only the route's explicit scope; never copy unrelated query tokens into the form.
        $hidden='';
        foreach (explode('&',http_build_query($base,'','&')) as $field) {
            [$name,$value]=explode('=',$field,2);
            $hidden.='<input type="hidden" name="'.self::e(urldecode($name)).'" value="'.self::e(urldecode($value)).'">';
        }
        return '<link rel="stylesheet" href="/aivisiory/assets/css/live-grid.css">'
            .'<script defer src="/aivisiory/assets/js/live-grid.js"></script>'
            .'<div class="aiv-live-grid" id="'.$p.'rows" data-grid="'.$p.'" data-failed="'.$failed.'" data-busy="'.$busy.'">'
            .'<form role="search" aria-label="'.$title.'" class="aiv-grid-search" method="get" action="#'.$p.'rows">'
            .$hidden.'<input type="search" autocomplete="off" maxlength="'.$grid->searchLimit.'" name="'.$p.'q" aria-label="'.$find.' · '.$title
            .'" placeholder="'.self::e($hint!==''?$hint:$find).'" value="'.self::e($grid->search).'">'
            .'<button type="submit">'.$find.'</button></form>'
            .'<div class="aiv-grid-feedback" role="status" aria-live="polite" aria-atomic="true"></div>'
            .$result.'</div>';
    }
}
