<?php
require_once __DIR__.'/project.php';
require_once __DIR__.'/../Bl4ItemCards/private/Investigations.php';
function inspectGrammar(Inventory $i,string $input):array{
 if(strlen($input)>16384)throw new InvalidArgumentException('size');
 $text=$input;
 if(str_starts_with($input,'@U')){
  if(strlen($input)>4096)throw new InvalidArgumentException('size');
  [$s]=Serial::deserialize(Base85::decode($input));
  if(!$s||Base85::encode(Serial::serialize($s))!==$input)throw new InvalidArgumentException('noncanonical');
  $text=$s->toString();
 }
 $record=projectSerial($text);
 $model=Preview::inspect($i,Preview::decode($record['projection']));
 $model['decoded']=$text;
 $model['grammar']=$record+['input'=>$input,'scope'=>'card only'];
 return $model;
}
