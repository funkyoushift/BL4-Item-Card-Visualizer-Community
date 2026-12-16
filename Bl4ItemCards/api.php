<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/private/Limit.php';
header('X-Content-Type-Options: nosniff');
$private=__DIR__.'/private/';
if(($_GET['format']??null)==='json'){require __DIR__.'/preview.php';return;}
function pngError(int $status,string $message):never{
 http_response_code($status);header('Content-Type: application/json');header('Cache-Control: no-store');
 exit(json_encode(['error'=>$message]));
}
if($_SERVER['REQUEST_METHOD']!=='POST')pngError(405,'Expected POST');
if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json')pngError(415,'Expected JSON');
require_once $private.'Investigations.php';
require_once $private.'GdCard.php';
try{
 $body=file_get_contents('php://input',false,null,0,32769);
 if(strlen($body)>32768)pngError(413,'Request too large');
 $in=json_decode($body,true,4,JSON_THROW_ON_ERROR);
 $serial=$in['serial']??null;$scale=$in['scale']??1;
 if(!is_string($serial)||!in_array($scale,[1,2],true))pngError(400,'Expected serial and scale 1 or 2');
 $wm=is_array($in)&&array_key_exists('watermark',$in)?$in['watermark']:'mattmab';
 if(!is_string($wm)||!isset(GdCard::WATERMARKS[strtolower($wm)]))
  pngError(400,'Expected watermark mattmab, amw, tacklebox, gzo or funk');
 $wm=strtolower($wm);
 $mode=array_key_exists('presentation',$in)?$in['presentation']:'extended';
 if(!is_string($mode)||!in_array(strtolower($mode),['native','extended'],true))
  pngError(400,'Expected presentation extended or native');
 $mode=strtolower($mode);
 $webp=($_GET['format']??'')==='webp';
 $width=null;
 if($webp){
  $width=array_key_exists('width',$in)?$in['width']:850;
  if(!in_array($width,[546,850],true)||$scale!==1)pngError(400,'Expected WebP width 546 or 850 and scale 1');
  require_once $private.'CodesImage.php';
  if(!CodesImage::supported())pngError(503,'Lossless WebP unavailable');
 }
 $item=Investigations::evaluate($serial);

}catch(Throwable $e){pngError(422,'Invalid or unsupported serial');}
try{
 $dir=$private.'png-cache/';
 if(!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir))throw new RuntimeException();
 $key=hash('sha256',Investigations::version().hash_file('sha256',$private.'layout.json').$item['version']."\0".$item['decoded']."\0".$scale."\0".$wm."\0".$mode);
 if($webp)$key=hash('sha256',$key.'|webp|'.$width);
 $path=$dir.$key.($webp?'.webp':'.png');
 $hit=is_file($path);
 if(!$hit){
  $png=(new GdCard())->render($item,$scale,$wm,$mode,$width);
  if(!$webp&&!str_starts_with($png,"\x89PNG\r\n\x1a\n"))throw new RuntimeException();
  $temp=tempnam($dir,'card');
  try{
   if(!$temp||file_put_contents($temp,$png)!==strlen($png))throw new RuntimeException();
   if(!@rename($temp,$path)&&!is_file($path))throw new RuntimeException();
  }finally{if($temp&&is_file($temp))unlink($temp);}
 }
 header('X-Card-Cache: '.($hit?'HIT':'MISS'));
 if(($_GET['format']??'png')==='base64'){
  header('Content-Type: application/json');header('Cache-Control: no-store');
  echo json_encode(['mime'=>'image/png','scale'=>$scale,'base64'=>base64_encode(file_get_contents($path))],JSON_UNESCAPED_SLASHES);exit;
 }
 header($webp?'Content-Type: image/webp':'Content-Type: image/png');
 header('Content-Length: '.filesize($path));readfile($path);
}catch(LengthException $e){pngError(413,'Card exceeds local render limit');}
catch(Throwable $e){error_log('Card image failed · '.get_class($e));pngError(500,'Unable to render card');}
