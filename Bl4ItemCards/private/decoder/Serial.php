<?php
final class Serial {
 private array $words=[];
 private string $stream='';
 private int $pos=0;
 private static function bits(int $n,int $width):string{return strrev(str_pad(decbin($n),$width,'0',STR_PAD_LEFT));}
 private static function small(int $v):string{
  if($v<0||$v>65535)throw new RangeException('index');
  return self::bits($v%16,4).($v<16?'0':'1'.self::small($v>>4));
 }
 private static function number(int $v):string{
  if($v<0||$v>2147483647)throw new RangeException('number');
  $n=strlen(decbin($v));
  return $v<=65535&&ceil($n/4)*5<=5+$n?'100'.self::small($v):'110'.self::bits($n,5).self::bits($v,$n);
 }
 private static function encodeWord(string $t):string{
  if($t==='|')return '00';
  if($t===',')return '01';
  if($t[0]==='"'){
   $s=json_decode($t,true,4,JSON_THROW_ON_ERROR);
   if(preg_match('/[^\x20-\x7e]/',$s))throw new InvalidArgumentException('ASCII');
   $out='111'.self::small(strlen($s));
   foreach(str_split($s) as $c)$out.=self::bits(ord($c),7);
   return $out;
  }
  if($t[0]!=='{')return self::number((int)$t);
  $parts=explode(':',substr($t,1,-1));$out='101'.self::small((int)$parts[0]);
  if(count($parts)===1)return $out.'010';
  if($parts[1][0]!=='[')return $out.'1'.self::small((int)$parts[1]).'000';
  preg_match_all('/\d+/',$parts[1],$m);
  foreach($m[0] as $i=>$v)$m[0][$i]=self::number((int)$v);
  return $out.'00101'.implode('',$m[0]).'00';
 }
 function fromString(string $text):void{
  if(strlen($text)>16384)throw new RangeException('size');
  preg_match_all('/[|,]|\d+|"(?:\\\\.|[^"\\\\])*"|\{\d+(?::(?:\d+|\[[\d ]*\]))?\}|\S/',$text,$m);
  foreach($m[0] as $t)if(!preg_match('/^[|,0-9"{]/',$t)||$t==='{'||$t==='"')throw new InvalidArgumentException('syntax');
  $this->words=$m[0];
 }
 function getBlocks():array{return $this->words;}
 function toString():string{
  $s='';foreach($this->words as $i=>$w)$s.=($i&&$w!==','&&$w!=='|'?' ':'').$w;
  return $s;
 }
 static function serialize(self $obj):string{
  $s='0010000';foreach($obj->words as $t)$s.=self::encodeWord($t);
  $bytes='';foreach(str_split(str_pad($s,8*(int)ceil(strlen($s)/8),'0'),8) as $b)$bytes.=chr(bindec($b));
  return $bytes;
 }
 private function take(int $n):string{
  $b=substr($this->stream,$this->pos,$n);$this->pos+=$n;
  if(strlen($b)!==$n)throw new InvalidArgumentException('truncated');
  return $b;
 }
 private function low(int $n):int{return bindec(strrev($this->take($n)));}
 private function integer():int{
  $v=0;for($i=0;$i<4;$i++){
   $v+=$this->low(4)<<(4*$i);
   if($this->take(1)==='0')return $v;
  }
  throw new RangeException('integer');
 }
 private function part():string{
  $n=$this->integer();
  if($this->take(1)==='1'){
   $n.=':'.$this->integer();
   if($this->take(3)!=='000')throw new InvalidArgumentException('terminator');
  }else{
   $k=$this->take(2);
   if($k==='01'){
    if($this->take(2)!=='01')throw new InvalidArgumentException('list');
    $vs=[];
    while(($tag=$this->take(2))!=='00'){
     if($tag==='01'||$this->take(1)!=='0')throw new InvalidArgumentException('list value');
     $vs[]=$tag==='10'?$this->integer():$this->low($this->low(5));
    }
    $n.=':['.implode(' ',$vs).']';
   }elseif($k!=='10')throw new InvalidArgumentException('suffix');
  }
  return '{'.$n.'}';
 }
 static function deserialize(string $bytes):array{
  try{
   if(strlen($bytes)>65536)throw new RangeException('size');
   $r=new self;
   foreach(str_split($bytes) as $b)$r->stream.=sprintf('%08b',ord($b));
   if($r->take(7)!=='0010000')throw new InvalidArgumentException('magic');
   while(strlen($r->stream)-$r->pos>=2){
    $tag=$r->take(2);
    if($tag==='00'||$tag==='01')$t=$tag==='00'?'|':',';
    elseif($r->take(1)==='0')$t=(string)($tag==='10'?$r->integer():$r->low($r->low(5)));
    elseif($tag==='10')$t=$r->part();
    else{
     $str='';$n=$r->integer();
     while($n-->0)$str.=chr($r->low(7));
     $t=json_encode($str,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }
    $r->words[]=$t;
   }
   $j=count($r->words);
   while($j>1&&$r->words[$j-1]==='|'&&$r->words[$j-2]==='|'){array_pop($r->words);$j--;}
   return [$r,null,null];
  }catch(Throwable $e){return [null,null,$e];}
 }
}
