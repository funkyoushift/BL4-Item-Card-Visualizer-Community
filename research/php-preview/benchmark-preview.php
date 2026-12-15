<?php
declare(strict_types=1);
// Offline CLI benchmark for a trusted local checkout, never a public endpoint.
// Usage: php benchmark-preview.php /path/to/Bl4ItemCards /path/to/serials.json
if (PHP_SAPI !== 'cli' || $argc !== 3) exit(2);
putenv('CARD_RECORD_UNRESOLVED=0');
$path = realpath($argv[1].'/private');
if (!$path || !is_file($path.'/Investigations.php')) throw new RuntimeException('Missing evaluator');
require $path.'/Investigations.php';
$inputs = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($inputs) || !array_is_list($inputs) || !$inputs) throw new RuntimeException('Expected a nonempty JSON array');
foreach ($inputs as $s) if (!is_string($s)) throw new RuntimeException('Expected serial strings');
foreach (['Inventory','Preview','Investigations'] as $name) echo $name.' '.hash_file('sha256',$path.'/'.$name.'.php').PHP_EOL;
// This reflection is for the standalone experiment only. Prefer a public
// read-transaction method owned by Inventory for any actual implementation.
$prop = new ReflectionProperty(Inventory::class,'db');
function timed(array $inputs, string $mode, ReflectionProperty $prop): array {
    $out = [];
    $t = hrtime(true);
    $size = $mode === 'tx8' ? 8 : 1;
    foreach (array_chunk($inputs, $size) as $batch) {
        $db = null;
        if ($mode === 'tx1' || $mode === 'tx8') {
            $inventory = new Inventory();
            $db = $prop->getValue($inventory);
            $db->beginTransaction();
        }
        try {
            foreach ($batch as $s) {
                if ($db) {
                    $diagnostic = [];
                    $item = Preview::inspect($inventory, Preview::decode($s), $diagnostic);
                } else {
                    $item = Investigations::evaluate($s);
                }
                $out[] = $item;
                $out[] = $mode === 'twice' ? Investigations::evaluate($s) : $item;
            }
        } finally {
            if ($db && $db->inTransaction()) $db->rollBack();
            unset($db, $inventory, $diagnostic);
        }
    }
    $ms = (hrtime(true)-$t)/1e6;
    return [$ms, hash('sha256', json_encode($out, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))];
}
echo 'inputs '.count($inputs).' PHP '.PHP_VERSION.PHP_EOL;
$orders = [['twice','once','tx1','tx8'],['tx8','tx1','once','twice'],['once','tx8','twice','tx1']];
foreach ($orders as $order) {
    foreach ($order as $mode) {
        gc_collect_cycles();
        [$ms,$hash] = timed($inputs,$mode,$prop);
        $ref ??= $hash;
        if (!hash_equals($ref,$hash)) throw new RuntimeException('Output changed in '.$mode);
        $samples[$mode][] = $ms;
        printf("%s %.1f ms OK\n",$mode,$ms);
    }
}
foreach ($samples as $mode=>$times) {
    sort($times);
    printf("%s median %.1f ms\n",$mode,$times[1]);
}
