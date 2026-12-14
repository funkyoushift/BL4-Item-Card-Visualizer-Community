<?php
declare(strict_types=1);
final class CodesImage {
 // Little CMS sRGB profile generated locally. Kept in the versioned encoder.
 private const SRGB='AAACTGxjbXMEQAAAbW50clJHQiBYWVogB+oADAANABIAEgAcYWNzcE1TRlQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAPbWAAEAAAAA0y1sY21zAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAALZGVzYwAAAQgAAAA2Y3BydAAAAUAAAABMd3RwdAAAAYwAAAAUY2hhZAAAAaAAAAAsclhZWgAAAcwAAAAUYlhZWgAAAeAAAAAUZ1hZWgAAAfQAAAAUclRSQwAAAggAAAAgZ1RSQwAAAggAAAAgYlRSQwAAAggAAAAgY2hybQAAAigAAAAkbWx1YwAAAAAAAAABAAAADGVuVVMAAAAaAAAAHABzAFIARwBCACAAYgB1AGkAbAB0AC0AaQBuAABtbHVjAAAAAAAAAAEAAAAMZW5VUwAAADAAAAAcAE4AbwAgAGMAbwBwAHkAcgBpAGcAaAB0ACwAIAB1AHMAZQAgAGYAcgBlAGUAbAB5WFlaIAAAAAAAAPbWAAEAAAAA0y1zZjMyAAAAAAABDEIAAAXe///zJQAAB5MAAP2Q///7of///aIAAAPcAADAblhZWiAAAAAAAABvoAAAOPUAAAOQWFlaIAAAAAAAACSfAAAPhAAAtsNYWVogAAAAAAAAYpcAALeHAAAY2XBhcmEAAAAAAAMAAAACZmYAAPKnAAANWQAAE9AAAApbY2hybQAAAAAAAwAAAACj1wAAVHsAAEzNAACZmgAAJmYAAA9c';
 static function supported():bool{
  return function_exists('imagewebp')&&defined('IMG_WEBP_LOSSLESS')&&(imagetypes()&IMG_WEBP)!==0;
 }
 private static function chunk(string $tag,string $bytes):string{
  return $tag.pack('V',strlen($bytes)).$bytes.(strlen($bytes)%2?"\0":'');
 }
 static function encode(GdImage $source,int $width):string{
  if(!in_array($width,[546,850],true)||imagesx($source)!==850)throw new InvalidArgumentException();
  $height=(int)round(imagesy($source)*$width/850);
  $image=$source;
  if($width!==850){
   $image=imagecreatetruecolor($width,$height);
   imagealphablending($image,false);imagesavealpha($image,true);
   if(!imagecopyresampled($image,$source,0,0,0,0,$width,$height,850,imagesy($source)))throw new RuntimeException();
  }
  ob_start();
  try{$ok=imagewebp($image,null,IMG_WEBP_LOSSLESS);$bytes=ob_get_contents();}
  finally{ob_end_clean();}
  if(!$ok||substr($bytes,8,8)!=='WEBPVP8L'||substr($bytes,20,1)!=="\x2f"||
     unpack('V',substr($bytes,4,4))[1]!==strlen($bytes)-8)throw new RuntimeException();
  // Wrap the unchanged VP8L stream with an extended WebP header and ICC chunk.
  $flags=0x20|((ord($bytes[24])&0x10)?0x10:0);
  $header=pack('V',$flags).substr(pack('V',$width-1),0,3).substr(pack('V',$height-1),0,3);
  $prefix='WEBP'.self::chunk('VP8X',$header).self::chunk('ICCP',base64_decode(self::SRGB,true));
  return 'RIFF'.pack('V',strlen($prefix)+strlen($bytes)-12).$prefix.substr($bytes,12);
 }
}
