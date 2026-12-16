<?php
declare(strict_types=1);
final class Inventory {
 private PDO $db;
 // Only the outermost inspection owns the read-only snapshot.
 public function readSnapshot(callable $read):mixed{
  if($this->db->inTransaction())return $read();
  $this->db->beginTransaction();
  try{return $read();}
  finally{if($this->db->inTransaction())$this->db->rollBack();}
 }
 private PDOStatement $query;
 public function naming():Naming{require_once __DIR__."/Naming.php";return new Naming($this->db,$this);}
 public function __construct(){
  $this->db=new PDO('sqlite:'.__DIR__.'/v5/game-data.sqlite',null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
  $this->db->exec('PRAGMA query_only=ON; PRAGMA cache_size=-2048');
  $this->query=$this->db->prepare('SELECT id,name,layer,parent,comp,rank FROM lookup WHERE kind=? AND term=? ORDER BY rank,id');
 }
 public function primaryMode():PrimaryMode {require_once __DIR__."/PrimaryMode.php";return new PrimaryMode($this->db);}
 public function presentation():Presentation {require_once __DIR__."/Presentation.php";return new Presentation($this,$this->db);}
 public function modifiers():Modifiers {require_once __DIR__."/Modifiers.php";return new Modifiers($this,$this->db);}
 public function formulas():Formula {require_once __DIR__."/Formula.php";return new Formula($this->db);}
 public function version():string{return $this->db->query('SELECT version FROM metadata')->fetchColumn();}
 private function find(string $kind,string $term):array{
  $this->query->execute([$kind,$term]);$rows=[];$rank=null;
  while($r=$this->query->fetch(PDO::FETCH_ASSOC)){
   $rank??=$r['rank'];if($r['rank']===$rank)$rows[$r['name']]=$r;
  }
  return array_values($rows);
 }
 private function keys(array $rows):array{
  return array_map(fn($r)=>['key'=>$r['name'],'layer'=>$r['layer']],$rows);
 }
 private function walk(string $kind,?string $key,array &$ids):array{
  $seen=$chain=[];$error=null;
  while($key!==null&&$key!==''){
   $key=strtolower($key);if($key==="inv'none'")break;
   if(isset($seen[$key])){$error='Cycle: '.$key;break;}
   $seen[$key]=true;$rows=$this->find($kind,$key);
   if(count($rows)!==1){$error=$key;break;}
   $ids[]=$rows[0]['id'];$chain[]=['key'=>$rows[0]['comp'],'layer'=>$rows[0]['layer']];$key=$rows[0]['parent'];
  }
  return [array_reverse($chain),$error];
 }
 public function resolve(string $decoded,?array &$ids=null,?array &$idsForIdentity=null):array{
  if(!preg_match('/^\s*(?:"([^"]+)"|(\d+))\s*,/',$decoded,$h))throw new InvalidArgumentException();
  $type=$h[1]!==''?$h[1]:$h[2];$roots=$this->keys($this->find('root',$type));
  $rootIds=$parentIds=$selected=[];[$chain,$unresolved]=count($roots)===1?$this->walk('inventory',"inv'".$roots[0]['key']."'",$rootIds):[[],$type];
  $inventory=compact('chain','unresolved');$parts=$candidates=$memo=$bases=[];
  // Exclude cosmetic record contents only from evaluation, never from raw decoding.
  $partRecords=preg_replace('/\|\s*"c"\s*,\s*"[^"|]*"[^|]*/','|',$decoded);
  preg_match_all('/\{([^{}]*)\}/',$partRecords,$blocks);
  foreach($blocks[1] as $raw){
   $raw=trim($raw);
   $expanded=preg_match('/^(\d+):\[([\d\s]+)\]$/',$raw,$g)?array_map(fn($id)=>$g[1].':'.$id,preg_split('/\s+/',trim($g[2]))):[$raw];
   foreach($expanded as $block){
    $matched=preg_match('/^(?:(\d+):)?(\d+)$/',$block,$m);
    $scope=($m[1]??'')!==''?$m[1]:$type;
    $rows=$matched?($memo[$scope.':'.$m[2]]??=$this->find('part',$scope.':'.$m[2])):[];
    $parts[]=['block'=>$block,'scope'=>$scope,'candidates'=>$this->keys($rows)];
    if(count($rows)===1)$selected[]=$rows[0]["id"];
    if(count($rows)===1&&$rows[0]['comp']){
     $candidates[]=['scope'=>$scope,'key'=>$rows[0]['comp'],'local'=>$scope===$type];$base=$rows[0]['parent'];$bases[]=$base;
    }
   }
  }
  [$parents,$unresolved]=count($candidates)===1?$this->walk('composition',$base,$parentIds):[[],$candidates?'Multiple encoded compositions':'No encoded composition'];
  // Preserve independent chains for display identity only. Never merge their modifiers.
  $idsForIdentity=[];
  if(count($bases)>1){
   $paths=[];
   foreach($bases as $base){
    if(!isset($paths[$base])){
     $pathIds=[];[, $err]=$this->walk('composition',$base,$pathIds);
     $paths[$base]=$err?null:array_reverse($pathIds);
    }
    $idsForIdentity[]=$paths[$base];
   }
  }
  $ids=[array_reverse($rootIds),array_reverse($parentIds),$selected];$composition=compact('parents','candidates','unresolved');
  return compact('roots','parts','inventory','composition');
 }
}



