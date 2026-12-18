<?php
declare(strict_types=1);
function seven33():array {
 $title=[['url'=>'https://example.org/shop','title'=>'Купить кофе']];
 $wrap=fn($body)=>'<html><head><title>Example</title></head><body>'.$body.'</body></html>';
 return [
  'images_problem'=>['html'=>$wrap('<img src="IMG_123.JPG?v=1"><img src="coffee.jpg" alt=""><img src="data:,abc" alt="Test">')],
  'images_fixed'=>['html'=>$wrap('<img src="coffee.jpg" alt="Кофе"><img src="line.svg" alt="">')],
  'images_absent'=>['html'=>$wrap('<p>Text</p>')],
  'images_inline'=>['html'=>$wrap('<img src="data:,abc" alt="X">')],
  'links_problem'=>['html'=>$wrap('<main><p><a href="/shop">Подробнее</a><a href="/shop#cart"></a></p><nav><p><a href="/help">Help</a></p></nav></main><a href="https://other.example/">Ref</a>'),'target_titles'=>$title,'internal_link_limit'=>2],
  'links_fixed'=>['html'=>$wrap('<article><p><a href="/shop"><img alt="КОФЕ" src="coffee.jpg"></a></p></article><a href="#menu">Menu</a><a href="mailto:a@example.org">Mail</a>'),'target_titles'=>$title,'internal_link_limit'=>1],
  'links_absent'=>['html'=>$wrap('<p>Text</p>')],
  'links_base'=>['html'=>'<html><head><base href="https://other.example/"></head><body><a href="x">X</a><a href="https://example.org:443/shop">Shop</a><a href="http://example.org/shop">Other</a></body></html>']
 ];
}
