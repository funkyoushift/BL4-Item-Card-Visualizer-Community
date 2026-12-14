<?php
declare(strict_types=1);
final class AlternateMode {
 static function trace(array $r,Evaluator $engine,StatPoints $points):array{
  $options=[];$groups=[[],[]];
  foreach($r['aspects'] as $a){
   $v=$a['value'];
   if(!((int)($v->usemodebitmask??3)&2))continue;
   foreach($v->statmodifiers??[] as $m){
    if(strtolower($m->stattagname??'')!=='damage')continue;
    $groups[(int)isset($v->usemodebitmask)][]=$m;
   }
   if(!$a['unresolved']&&isset($v->usemodebitmask)&&preg_match('/^underbarrel/i',$v->usemodetag??'')&&isset($v->behavior->damage))
    $options[json_encode([$a['part'],$v->usemodetag,$v->behavior],JSON_THROW_ON_ERROR)]=$v;
  }
  if(count($options)!==1)return [];
  $v=reset($options);$b=$v->behavior;$tag=$v->usemodetag;
  $table=fn($addr)=>$addr?StatPoints::number($r['formula']->lookup($addr)->value??null):null;
  $source=$b->damage->attribute??null;
  $base=$source?$engine->evaluate($source):$table($b->damage->datatablevalue??null);
  $p=$b->projectilespershot??null;
  $projectileBase=isset($p->datatablevalue)?$table($p->datatablevalue):StatPoints::number($p->constant??null);
  $count=$projectileBase>0&&floor($projectileBase)===$projectileBase?$projectileBase:null;
  $damage=$base;
  foreach($r['inputs'] as $e){
   if(!(($e['useModeMask']??3)&2))continue;
   $key=strtolower($e['attribute']??'');
   if($key==="attribute'weapon_projectile_per_shot'"&&$count!==null){
    $x=$e['cookedValue'];
    $count=$e['operation']==='PreAdd'&&$x!==null&&floor($x)==$x?$count+$x:null;
   }
   if($key==="attribute'weapon_damage'"&&$damage!==null){
    $x=PrimaryMode::operand($e,1);
    $damage=$e['operation']==='ScaleMultiply'&&$x!==null?$damage*$x:null;
   }
  }
  // The alternate path multiplies two independently accumulated groups in double precision.
  foreach($groups as $mods){
   foreach($mods as $m){
    $raw=$m->modifiervalue??null;
    if(!empty($raw->attribute)||(!empty($raw->datatablevalue->datatable)&&strtolower($raw->datatablevalue->datatable)!=="gbx_ue_data_table'none'")){
     $damage=null;break 2;
    }
   }
   $damage=$points->apply($damage,$r,$mods,'damage','Damage');
  }
  $projectileCount=$count>0?$count:null;
  return compact('tag','source','base','damage','projectileBase','projectileCount');
 }
 static function value(array $t,string $key,?object $resolver,array $modified):?float{
  if(!$t)return null;
  if($key==="attribute'weapon_projectile_per_shot'")return $t['projectileCount'];
  if(strtolower($t['source']??'')===$key&&!isset($modified[$key]))return $t['base'];
  $tag=$t['tag'];$damage=$t['damage'];
  if($damage===null||!is_finite($damage))return null;
  if($tag==='Underbarrel_KillDrone'&&str_ends_with($resolver->structtype??'',".BalanceFormulaValueResolver'")&&
    strtolower($resolver->multiplier->attribute??'')==="attribute'weapon_damage'"&&($resolver->level->constant??null)==1&&
    ($resolver->power->constant??null)==1&&!isset($resolver->scalar)&&!isset($resolver->offset)&&is_numeric($resolver->multiplier->postscale??null))
   return f32($damage*(float)$resolver->multiplier->postscale);
  if($key!=="attribute'weapon_damage'")return null;
  if(preg_match('/^Underbarrel_(Rcokets|Rockets?|EnergyBurst|Airstrike|Seeker|BuffDrone|Mine|Beam_Tosser|Taser|SwarmGrenade|Knife|Blowback|SpaceLaser|KillDrone)$/i',$tag)||
   (preg_match('/^Underbarrel_(Shotgun|Shrapnel)$/i',$tag)&&$t['projectileCount']>1)||
   ($tag==='Underbarrel_Grenade'&&($t['projectileBase']===null||$t['projectileCount']>1)))return $damage;
  return null;
 }
}
