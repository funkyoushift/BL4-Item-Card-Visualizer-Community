<?php
declare(strict_types=1);
require_once __DIR__.'/decoder/Base85.php';
require_once __DIR__.'/decoder/Serial.php';
function f32(float $v):float{return unpack('g',pack('g',$v))[1];}
function stack(float $base,array $ops,bool $single):?float{
 $r=$single?f32($base):$base;$positive=$negative=0.0;
 foreach($ops as [$op,$v]){
  if(!is_float($v)&&!is_int($v))return null;
  if($op==='ScaleMultiply')$r=$single?f32($r*f32($v)):$r*$v;
  elseif($op===null||$op==='ScaleAdd'){if($v<0)$negative-=$v;else $positive+=$v;}
  else return null;
 }
 $v=$r*(1+$positive)/(1+$negative);
 return $single?f32($v):$v;
}
function capacity(array $input):float{
 $b=$input['base'];
 return stack($b['multiplier']*f32($b['level'])**$b['power']*$b['scalar'],$input['effects'],false);
}
function unpackItem(string $s):string{
 if(str_starts_with($s,'@U')){
  [$item,,$error]=Serial::deserialize(Base85::decode($s));if($error)throw $error;
 }else{$item=new Serial();$item->fromString($s);}
 return trim($item->toString());
}
