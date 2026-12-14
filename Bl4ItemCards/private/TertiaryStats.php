<?php
declare(strict_types=1);
require_once __DIR__.'/StatPoints.php';
final class TertiaryStats {
 private StatPoints $points;
 function __construct(PDO $db){$this->points=new StatPoints($db);}
 private static function radius(array $rows,?float &$preview):?float{
  $binding=false;$bindingConflict=false;$rank=-1;$preferred=null;$added=false;$tail=null;$explicit=true;$counts=[];
  $torgue=$bases=$scales=[];$sum=0.0;$previous=null;$bound=false;$terminal=null;$prefixValid=true;$ordered=true;
  foreach($rows as $e){
   switch($e['operation']){
    case 'OverrideBaseValue':
     if($e['tableCell']==='absent')continue 2;
     $x=PrimaryMode::operand($e);
     if($x===null)return null;
     if(!preg_match("/^attribute'weapon_mag_tor_radius_/i",$e['sourceAttribute']??'')&&(!preg_match('/^part_(unique_)?barrel_/i',$e['part']??'')||!isset($e['cookedValue'])))$explicit=false;
     $row=$e['proposed']->rowname??'';
     $priority=preg_match('/_hw_/i',$e['proposed']->datatable??'')?0:(preg_match('/^tor_/i',$row)?2:(preg_match('/^mal_/i',$row)?1:0));
     if(preg_match("/^attribute'weapon_mag_tor_radius_/i",$e['sourceAttribute']??'')){$binding=true;$priority=0.5;}
     if($priority>=$rank){$rank=$priority;$preferred=$x;}
     $tail=$x;$lastPart=$e['part']??'';$counts[$lastPart]=1+($counts[$lastPart]??0);
     if(preg_match("/^attribute'weapon_mag_tor_radius_/i",$e['sourceAttribute']??'')){
      if($terminal===null)$bound=preg_match('/^tor_/i',$previous['proposed']->rowname??'')&&in_array($previous['cookedValue']??null,$torgue,true);
      if($terminal===null)$ordered=$prefixValid&&count($bases)>0;
      elseif($terminal!==$x){$ordered=false;$bindingConflict=true;}
      $terminal=$x;
     }else{
      if($terminal!==null){
       $ordered=false;
       if(!preg_match('/weapon_.*barrel_init/i',$e['proposed']->datatable??'')||!isset($e['cookedValue']))$bound=false;
      }
      $previous=$e;
      if(!empty($e['sourceAttribute'])||$e['cookedValue']===null)$prefixValid=false;
     }
     if(preg_match('/(?:weapon|unique)_.*barrel_init/i',$e['proposed']->datatable??'')&&preg_match('/^tor_/i',$e['proposed']->rowname??'')&&preg_match('/^part_(unique_)?barrel_/i',$e['part']??'')&&isset($e['cookedValue'])&&!in_array($x,$torgue,true))$torgue[]=$x;
     if(!in_array($x,$bases,true))$bases[]=$x;
     break;
    case 'ScaleMultiply':
     $x=PrimaryMode::operand($e,1);if($x===null)return null;$scales[]=$x;break;
    case 'PreAdd':
     $x=PrimaryMode::operand($e);if($x===null)return null;$added=true;$sum+=$x;break;
    default:return null;
   }
  }
  $base=count($bases)===1?$bases[0]:($ordered?$terminal:null);
  if(($ordered||$bound)&&$terminal!==null&&count($torgue)===1)$base=$torgue[0];
  unset($counts[$lastPart??'']);
  if(!$bindingConflict&&$base===null&&$explicit&&count($bases)>1&&(!$added||$rank>0||($sum>0&&!array_filter($counts,fn($n)=>$n>1)))){
   $preview=($added&&!$binding&&!array_filter($counts,fn($n)=>$n>1)?$tail:$preferred)+$sum;foreach($scales as $scale)$preview*=$scale;
  }
  if($base===null)return null;
  $value=$base+$sum;foreach($scales as $scale)$value*=$scale;
  return is_finite($value)?$value:null;
 }
 function values(array $r,array $effects):array{
  $mods=[];$local=[];$shared=[];
  foreach($r['aspects'] as $a){
   $v=$a['value'];
   if(((int)($v->usemodebitmask??1)&1))foreach($v->statmodifiers??[] as $mod){
    $mods[]=$mod;
    if(isset($v->usemodebitmask))$local[]=$mod;else $shared[]=$mod;
   }
  }
  $crit=0.0;
  foreach($effects["attribute'weapon_damage_modifier_add_critical_hit'"]??[] as $row){
   $delta=match($row['operation']){
    'PreAdd'=>PrimaryMode::operand($row,0),'PostAdd'=>PrimaryMode::operand($row),default=>null};
   if($delta===null){$crit=null;break;}
   $crit+=$delta;
  }
  $preview=null;
  $base=self::radius($effects["attribute'weapon_damage_radius'"]??[],$preview);
  $rows=$effects["attribute'weapon_damage_radius'"]??[];
  $o=array_values(array_filter($rows,fn($e)=>$e['operation']==='OverrideBaseValue'));
  $reset=null;
  if($base>0&&count($o)>=3&&($o[0]['cookedValue']??0)>0&&preg_match('/^part_barrel_/i',$o[1]['part']??'')&&
     !array_filter(array_slice($o,1),fn($e)=>$e['tableCell']!=='absent'||$e['part']!==$o[1]['part'])){
   $adds=array_values(array_filter($rows,fn($e)=>$e['operation']==='PreAdd'));
   if(count($adds)===1&&($reset=PrimaryMode::operand($adds[0]))>0)
    foreach($rows as $e)if($e['operation']==='ScaleMultiply')$reset*=PrimaryMode::operand($e,1);
  }
  $radius=fn($n)=>$this->points->apply($this->points->apply($n,$r,$shared,'splash_radius','Damage_Radius'),$r,$local,'splash_radius','Damage_Radius');
  return [
   'radiusPreview'=>$radius($preview),'resetRadius'=>$radius($reset),
   'criticalDamage'=>$this->points->apply($crit,$r,$mods,'critical_damage','Critical_Damage'),
   'damageRadius'=>$radius($base)
  ];
 }
}
