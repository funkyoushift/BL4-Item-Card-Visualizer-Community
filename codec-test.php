<?php
require __DIR__.'/wire.php';

if(isset($argv[1]))require $argv[1].'/grammar/project.php';
foreach(json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as $row){
 try{
 $s=new Serial;
 $s->fromString($row['t']);
 $code=Base85::encode(Serial::serialize($s));
 $wire=readWire($row['serial']??$code);
 [$d]=Serial::deserialize(hex2bin($wire['hex']));
 $projection=null;
 if(isset($argv[1]))try{$projection=projectSerial($d->toString())['projection'];}catch(Throwable $e){}
 echo json_encode([$code,$d->getBlocks(),$projection,$wire['hex']],JSON_THROW_ON_ERROR)."\n"; }catch(Throwable $e){echo "null\n";}
}
