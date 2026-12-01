<?php
declare(strict_types=1);
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{
 require dirname(__DIR__).'/office.vkusnyi-sled.by/private/bootstrap.php';
 $m=manifest();$settings=[];foreach(['phone','email','address','hours'] as $k)$settings[$k]=setting($k);
 $images=overrides('images');$products=products();
 foreach($products as &$p){if(isset($images[$p['image']??'']))$p['image']=$images[$p['image']];}unset($p);
 $data=['texts'=>overrides('texts'),'ui'=>overrides('ui'),'images'=>$images,'products'=>$products,'originalProducts'=>$m['products'],'settings'=>$settings];
 echo 'window.PONE_CMS='.json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR).';window.PONE_PRODUCTS=window.PONE_CMS.products;';
}catch(Throwable $e){http_response_code(503);echo '/* CMS not configured */';}
