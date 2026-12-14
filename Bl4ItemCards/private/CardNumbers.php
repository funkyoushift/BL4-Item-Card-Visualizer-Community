<?php
declare(strict_types=1);
final class CardNumbers {
 private static function single(float $v):float{return unpack('f',pack('f',$v))[1];}
 public static function large(array &$f,?float $total=null,?string $type=null):void{
  $key=isset($f['value'])?'value':'estimate';
  $raw=$f[$key]??null;
  if(!is_float($raw)&&!is_int($raw))return;
  if(!is_finite($raw)){
   $f[$key]=null;
   $f['nonFinite']=is_nan($raw)?'NaN':($raw>0?'Infinity':'-Infinity');
   if($raw!==INF){$f['display']='Unresolved';return;}
  }
  $heavyStatusEstimate=$type==='heavy_weapon_gadget'&&($f['resolution']??'')==='estimated'&&
    preg_match('/^(Fire|Shock|Corrosive|Radiation) damage$/D',$f['label']);
  if($heavyStatusEstimate&&$raw>=1e5&&$raw<1e7){
   $f['full']??=$f['display'];
   $f['display']='≈'.number_format(floor(self::single(self::single($raw)/1000))).'k DMG/s';
   return;
  }
  if($f['label']==='Capacity' && $raw>=1e5 && $raw<1e7){
   $f['full']??=$f['display'];
   $f['display']=(($f['resolution']??'')==='estimated'?'≈':'').number_format(floor($raw/1000+0.5)).'k';
   return;
  }
  if($raw<1e7||!preg_match('/^(Capacity|Recharge rate|DPS|Damage|Grenade damage|Magazine|Healing|Instant Heal|(?:Secondary elemental|Fire|Shock|Corrosive|Radiation) damage)$/D',$f['label']))return;
  $m=self::single(self::single($raw)/1e6);
  $damage=$f['label']==='Damage';
  $cycle=$f['label']==='DPS'&&$total>0&&!is_finite(self::single($total));
  $overflow=$damage&&$m>=2147483648;
  $truncate=$damage||($type==='heavy_weapon_gadget'&&($f['label']==='DPS'||$heavyStatusEstimate));
  $n=$overflow?-2147483648:($truncate?floor($m):floor($m+0.5));
  $text=$cycle||!is_finite($n)?'Inf':number_format($n);
  if($overflow||$text==='Inf')$f['displayOverflow']=$overflow?'int32':($cycle?'cycle-float32':'float32');
  preg_match('~( [×x] [0-9,]+| DMG/s|/s)$~u',$f['display']??'',$suffix);
  $f['display']=(($f['resolution']??'')==='estimated'?'≈':'').$text.'M'.($suffix[0]??'');
 }

 // Display only. Unit transitions follow the provisional magazine bands.
 public static function compact(string $text):string{
  if(str_starts_with($text,'≈'))return '≈'.self::compact(substr($text,strlen('≈')));
  if(!preg_match('/^([0-9,]+)( [×x] [0-9,]+)?$/Du',$text,$m))return $text;
  $n=(float)str_replace(',','',$m[1]);
  if($n<100000||!is_finite($n))return $text;
  $million=$n>=10000000;
  return number_format(floor($n/($million?1000000:1000))).($million?'M':'k').($m[2]??'');
 }
}
