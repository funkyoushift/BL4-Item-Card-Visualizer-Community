<?php
final class Base85 {
 const CHARSET='0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz!#$%&()*+-;<=>?@^_`{/}~';
 private static function flip(int $x):int{return bindec(strrev(sprintf('%08b',$x)));}
 static function encode(string $bytes):string{
  $out='@U';
  foreach(str_split($bytes,4) as $chunk){
   $n=0;$digits='';
   foreach(str_split(str_pad($chunk,4,"\0")) as $b)$n=$n*256+self::flip(ord($b));
   for($i=0;$i<5;$i++){$digits=self::CHARSET[$n%85].$digits;$n=intdiv($n,85);}
   $out.=substr($digits,0,strlen($chunk)+1);
  }
  return $out;
 }
 static function decode(string $code):string{
  if(!str_starts_with($code,'@U'))throw new InvalidArgumentException('prefix');
  $out='';
  foreach(str_split(substr($code,2),5) as $chunk){
   $n=0;
   foreach(str_split(str_pad($chunk,5,'~')) as $c){
    $k=strpos(self::CHARSET,$c);
    if($k===false)throw new InvalidArgumentException('alphabet');
    $n=85*$n+$k;
   }
   for($i=0;$i<strlen($chunk)-1;$i++)$out.=chr(self::flip(($n>>(24-8*$i))&255));
  }
  return $out;
 }
}
