<?php
declare(strict_types=1);
function brief33():array {
 $options=['landings'=>[['url'=>'https://example.org/tea','phrase'=>'Tea'],['url'=>'https://example.org/shop','phrase'=>'Coffee']],
   'category_path'=>['Home','Shop'],'sections'=>['Delivery','Price'],'sentence_limit'=>3];
 $before='<nav><ol><li>Shop</li><li>Home</li></ol></nav><main><h2>Delivery</h2><p>Tea for every day.</p><details><summary>Price?</summary></details></main>';
 $after='<nav><ol><li>Home</li><li>Shop</li></ol></nav><main><h2>Delivery</h2><h3>Price</h3><p><a href="/tea">Tea</a> for everyone.</p><details><summary>Price?</summary>5 EUR</details></main>';
 $bad=['url'=>'https://example.org/shop','title'=>'Скидки на кофе'];
 $good=['url'=>$bad['url'],'title'=>'Машина','approved_labels'=>['Автомобиль']];
 return [
  'brief_before'=>['html'=>$before.'<a href="/shop">Дом на море</a>','page_review'=>$options,'target_titles'=>[$bad]],
  'brief_after'=>['html'=>$after.'<a href="/shop">Автомобиль</a>','page_review'=>$options,'target_titles'=>[$good]],
  'brief_unknown'=>['html'=>'<nav><ol></ol><ol></ol></nav><main hidden><p>Tea</p><h2>Delivery</h2></main>','page_review'=>['sentence_limit'=>10]],
  'brief_boundary'=>['html'=>'<main><h2>Price</h2><p>Teapot and coffee.</p><details><summary>Price?</summary><span hidden>20</span></details></main><a href="/shop">Машина</a>','page_review'=>$options,'target_titles'=>[$good]]
 ];
}
