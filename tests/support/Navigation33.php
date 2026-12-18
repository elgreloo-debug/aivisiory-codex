<?php
declare(strict_types=1);
function navigation33():array {
 $wrap=static fn($head,$body)=>['html'=>"<html><head><title>Каталог</title>$head</head><body>$body</body></html>"];
 $next='<link rel="NEXT alternate" href="/p2">';
 $trail='<nav><ol><li><a href="/">Дом</a></li><li aria-current="page">Чай</li></ol></nav>';
 $menu='<nav><ul><li><a href="/shop">Shop</a><ul><li><a href="/tea">Tea</a></li></ul></li></ul></nav>';
 $pager='<a rel="next" href="/p2#list">Далее</a>';
 return [
  'nav_before'=>$wrap($next,str_replace('href="/"','href="/page"',$trail).str_replace('/tea','/shop',$menu).str_replace('/p2','/p3',$pager)),
  'nav_after'=>$wrap($next,$trail.$menu.$pager),
  'nav_unknown'=>$wrap('','<template>'.$trail.$menu.$pager.'</template><nav><ol><li aria-current="page">A</li></ol><ol><li aria-current="page">B</li></ol></nav>'),
  'nav_boundary'=>$wrap('<base href="/catalog/">',$trail.str_replace('/tea','tea',$menu).'<a rel="prev" href="?p=1">Prev</a>')
 ];
}
