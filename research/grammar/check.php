<?php
// CLI-only comparison against the distributed public codec and offline projector.
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../../wire.php';
require $argv[1].'/project.php';
foreach(json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR) as $text){
    $code=$decoded=$projection=null;
    try {
        $item=new Serial;
        $item->fromString($text);
        $code=Base85::encode(Serial::serialize($item));
        [$after]=Serial::deserialize(Base85::decode($code));
        $decoded=$after->getBlocks();
    } catch(Throwable $e) {
        if ($code!==null) throw $e;
    }
    try { $projection=projectSerial($text); } catch(InvalidArgumentException $e) {}
    echo json_encode([$code,$decoded,$projection],JSON_THROW_ON_ERROR),"\n";
}
