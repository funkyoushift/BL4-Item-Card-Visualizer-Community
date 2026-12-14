<?php
declare(strict_types=1);
require_once __DIR__.'/Preview.php';

final class Investigations {
 private PDO $db;
 static function version():string{
  static $id=null;
  if($id!==null)return $id;
  $h=hash_init('sha256');
  $files=[...glob(__DIR__.'/*.php'),...glob(__DIR__.'/decoder/*.php'),__DIR__.'/font-advances.json',__DIR__.'/card-maps.json',__DIR__.'/art-version.txt'];
  sort($files,SORT_STRING);
  foreach($files as $file){
   hash_update($h,basename($file)."\0");
   if(!hash_update_file($h,$file))throw new RuntimeException('Version unavailable');
  }
  return $id=hash_final($h);
 }
 static function issues(array $item):array{
  $out=[];
  $add=static function(string $label,string $reason,array $extra=[])use(&$out){
   $out[$label.'|'.$reason]=compact('label','reason')+$extra;
  };
  if($item['level']===null)$add('Level','unsupported-header');
  if(!$item['name'])$add('Name','unresolved');
  foreach(['type','rarity'] as $k)if(empty($item['identity'][$k]))$add($k,'unresolved');
  foreach($item['parts'] as $part)if(count($part['candidates'])!==1)
   $add($part['scope'].' / '.$part['block'],$part['candidates']?'ambiguous-part':'unknown-part');
  if($item['level']!==null)foreach($item['tiles'] as $t)if(!$t['resolved'])$add($t['label'],'unresolved');
  foreach($item['properties'] as $field)if(($field['status']??null)==='unresolved'||$field['display']==='Unresolved')$add($field['label'],'unresolved');
  foreach($item['presentation']['firmware']??[] as $fw)if(empty($fw['name']))$add($fw['ref'],'missing-name');
  foreach($item['stats'] as $s){
   if($s['visibility']==='hidden'||$s['rule']==='explicit-exclusion')continue;
   $group=strtolower($s['group']??'');
   $relevant=in_array($group,["ui_stat_group'secondary'","ui_stat_group'redtext'"],true)||
    ($item['identity']['type']==='classmod'&&$group==="ui_stat_group'text'")||
    ($item['identity']['type']==='enhancement'&&$group==="ui_stat_group'primary'");
   if($s['textState']==='missing-reference'){$add($s['ref'],'missing-reference');continue;}
   $kitTile=$item['identity']['type']==='repair_kit'&&preg_match("/^ui_stat'uistat_repkit_(?:cooldown|total_heal|initial_heal|heal_over_time(?:_zero)?)'$/i",$s['ref']);
   if(!$relevant&&!$kitTile)continue;
   if($s['visibility']==='unresolved')$add($s['ref'],'visibility-unresolved');
   if(in_array($s['textState'],['unresolved-arguments','unsupported-display-value'],true))
    $add($s['ref'],$s['textState'],['missing'=>$s['missing']??[],'sources'=>$s['sourceParts']]);
  }
  return array_values($out);
 }
 function __construct(?string $path=null){
  $path??=__DIR__.'/investigations.sqlite';
  $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $this->db->exec('PRAGMA busy_timeout=3000');
  $this->db->exec("CREATE TABLE IF NOT EXISTS submissions(
   id TEXT PRIMARY KEY, fingerprint TEXT NOT NULL, serial TEXT NOT NULL, decoded TEXT NOT NULL,
   evaluator TEXT NOT NULL, game_data TEXT NOT NULL, issues TEXT NOT NULL, evidence TEXT NOT NULL,
   first_seen TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,last_seen TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
   hits INTEGER NOT NULL DEFAULT 1,status TEXT NOT NULL DEFAULT 'open')");
  $this->db->exec('CREATE INDEX IF NOT EXISTS submissions_status ON submissions(status,last_seen)');
 }
 function record(string $serial,array $item,array $diagnostic):void{
  $issues=self::issues($item);
  if(!$issues)return;
  $decoded=$item['decoded'];$version=self::version();$game=$item['version'];
  // Decoder supplies canonical formatting. Preserve list boundaries, scope, order and quoted strings.
  $fingerprint=hash('sha256',$decoded);
  $id=hash('sha256',$version."\0".$game."\0".$fingerprint);
  $refs=array_column($issues,'label');
  $stats=[];
  foreach($item['stats'] as $s)if(in_array($s['ref'],$refs,true))$stats[]=array_intersect_key($s,array_flip(['ref','group','visibility','rule','textState','missing','sourceParts','decision']));
  $evidence=['stats'=>$stats,'identity'=>$item['identity'],'definitions'=>array_column([...$item['parts'],...$item['inherited']],'candidates'),
    'inputs'=>array_slice($item['modifierInputs'],0,96),'inputCount'=>count($item['modifierInputs'])]+$diagnostic;
  $sql='INSERT INTO submissions(id,fingerprint,serial,decoded,evaluator,game_data,issues,evidence) VALUES(?,?,?,?,?,?,?,?)
    ON CONFLICT(id) DO UPDATE SET hits=hits+1,last_seen=CURRENT_TIMESTAMP';
  $this->db->prepare($sql)->execute([$id,$fingerprint,$serial,$decoded,$version,$game,json_encode($issues,JSON_THROW_ON_ERROR),json_encode($evidence,JSON_THROW_ON_ERROR)]);
 }
 function export():Generator{
  foreach($this->db->query('SELECT * FROM submissions ORDER BY first_seen,id',PDO::FETCH_ASSOC) as $row){
   foreach(['issues','evidence'] as $k)$row[$k]=json_decode($row[$k],true,512,JSON_THROW_ON_ERROR);
   yield $row;
  }
 }
 static function evaluate(string $serial,?self $queue=null):array{
  $decoded=Preview::decode($serial);
  $diagnostic=[];
  $item=Preview::inspect(new Inventory(),$decoded,$diagnostic);
  if(getenv('CARD_RECORD_UNRESOLVED')==='1'&&self::issues($item)){
   try{($queue??new self())->record($serial,$item,$diagnostic);}
   catch(Throwable $e){error_log('Item card investigation write failed · '.get_class($e));}
  }
  return $item;
 }
}
