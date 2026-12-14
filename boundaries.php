<?php
require __DIR__.'/wire.php';
foreach(json_decode(stream_get_contents(STDIN),true) as $hex){
 [$s]=Serial::deserialize(hex2bin($hex));
 echo json_encode($s?->getBlocks())."\n";
}
