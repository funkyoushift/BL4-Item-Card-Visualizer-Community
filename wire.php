<?php
require_once __DIR__.'/Bl4ItemCards/private/decoder/Base85.php';
require_once __DIR__.'/Bl4ItemCards/private/decoder/Serial.php';
function readWire(string $serial):array{
 if(strlen($serial)>16384 || strlen($serial)<4 || strlen($serial)%5===3)throw new InvalidArgumentException('length');
 $bytes=Base85::decode($serial);
 if(Base85::encode($bytes)!==$serial)throw new InvalidArgumentException('base85');
 [$s]=Serial::deserialize($bytes);
 if(!$s)throw new InvalidArgumentException('binary');
 return ['serial'=>$serial,'hex'=>bin2hex($bytes),'text'=>$s->toString(),'tokens'=>$s->getBlocks()];
}
