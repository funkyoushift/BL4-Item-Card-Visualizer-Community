<?php
declare(strict_types=1);
require_once __DIR__."/StatPoints.php";
final class Cadence {
 private StatPoints $points;
 function __construct(PDO $db){$this->points=new StatPoints($db);}
 private static function inputs(object $b,Formula $f):array{
  $op=$b->firerate;$a=$op->datatablevalue??null;
  $base=null;
  if(empty($op->attribute)||strtolower($op->attribute)==="attribute'none'"){
   $base=!empty($a->datatable)&&strtolower($a->datatable)!=="gbx_ue_data_table'none'"&&!empty($a->rowname)?
    StatPoints::number($f->lookup($a)->value??null):StatPoints::number($op->constant??null);
  }
  $n=$b->automaticburstcount??1;$delay=$b->burstfiredelay??0;
  return [$base,is_numeric($n)?(float)$n:NAN,is_numeric($delay)?(float)$delay:NAN];
 }
 private static function display(float $x):string{
  // toFixed uses the binary number and rounds exact ties away from zero.
  if(fmod(abs($x)*4,2.0)===1.0)return number_format($x,1,'.','').'/s';
  return sprintf('%.1F/s',$x);
 }
 function values(array $r,array $effects,array $modes,?array $ordered):array{
  $inputs=null;$mods=[];$charge=$hasPoints=false;
  foreach($modes as $b){
   $current=self::inputs($b,$r['formula']);
   if($inputs!==null&&$current!==$inputs){$inputs=null;break;}
   $inputs=$current;
  }
  foreach($r['aspects'] as $a){
   $v=$a['value'];if(!((int)($v->usemodebitmask??1)&1))continue;
   if(!$a['unresolved']&&$a['part']==='part_mag_05_borg'&&str_ends_with($v->behavior->structtype??'',".WeaponBehaviorDef_Charge'"))$charge=true;
   foreach($v->statmodifiers??[] as $mod){
    $mods[]=$mod;
    if(strtolower($mod->stattagname??'')==='fire_rate')$hasPoints=true;
   }
  }
  $neutral=true;$ops=[];
  foreach($effects["attribute'weapon_fire_rate'"]??[] as $e){
   $op=$e['operation'];$ops[]=[$op,PrimaryMode::operand($e,$op==='ScaleMultiply'?1:null)];
   if($op!=='ScaleMultiply'||($e['tableCell']!=='absent'&&$e['cookedValue']!=1))$neutral=false;
  }
  $overrides=$effects["attribute'weapon_auto_burst_count'"]??[];
  $cyclic=$charge&&count($overrides)>0;
  foreach($overrides as $e)if($e['part']!=='part_mag_05_borg'||$e['operation']!=='OverrideBaseValue'||
   $e['cookedValue']!==null||$e['explicit']||$e['sourceAttribute']||$e['unresolvedParents']||$e['tableCell'])$cyclic=false;
  $compute=function($tuple,$orderedProjection=false)use($ops,$mods,$r,$cyclic,$neutral,$hasPoints){
   [$baseRate,$burstCount,$burstDelay]=$tuple??[null,1,0];
   $directRate=$baseRate===null?null:stack($baseRate,$ops,true);
   $cyclicRate=$this->points->apply($directRate,$r,$mods,'fire_rate','Fire_Rate');
   $effectiveBurstDelay=$burstDelay==0?0.0:$this->points->apply($burstDelay,$r,$mods,'fire_rate','Burst_Fire_Delay',-1);
   $showsCyclicRate=$burstCount>1&&$cyclic;
   $rate=null;
   if($showsCyclicRate)$rate=$cyclicRate;
   elseif($cyclicRate>0&&$burstCount>=1&&floor($burstCount)==$burstCount&&$effectiveBurstDelay!==null&&$effectiveBurstDelay>=0)
    $rate=$burstCount/($burstCount/$cyclicRate+($burstCount>1?$effectiveBurstDelay:0));
   $displayBaseRate=($burstCount==1||$effectiveBurstDelay===0.0)&&$baseRate!==null&&$rate===f32($baseRate)&&!$hasPoints&&$neutral?$baseRate:null;
   // Match JS display projection without changing cycle timing.
   if($orderedProjection&&$rate>0&&$directRate>0&&$rate===$cyclicRate&&fmod($rate*10,1.0)===0.5){
    $units=array_filter($mods,fn($m)=>strtolower($m->stattagname??'')==='fire_rate');
    if(count($units)>1&&!array_filter($units,fn($m)=>($m->modifiervalue->constant??null)!=1))
     $displayBaseRate=$directRate*(1+f32($rate/$directRate-1));
   }
   return compact('baseRate','directRate','cyclicRate','effectiveBurstDelay','displayBaseRate','showsCyclicRate','burstCount','burstDelay','rate');
  };
  $result=$compute($inputs);$result['cadenceSource']=null;
  if($result['rate']===null&&$ordered){
   $alt=$compute(self::inputs($ordered['value']->behavior,$r['formula']),true);
   if($alt['rate']!==null){$result['rate']=$alt['rate'];if(fmod($alt['rate']*10,1.0)===0.5)$result['displayBaseRate']=$alt['displayBaseRate'];$result['cadenceSource']=$ordered['part'];}
  }
  if($result['rate']===null&&count($modes)===1&&$inputs[1]==1&&$inputs[2]==0){
   $op=$modes[0]->firerate;
   $addr=$op->datatablevalue??null;
   if(($addr->datatable??'')==="gbx_ue_data_table'Table_TedioreArmy_Weapon_Balance'" &&
      ($addr->rowname??'')==='Shotgun'&&str_starts_with($addr->columnname??'','FireRate_Value_')&&
      !isset($op->postscale)&&empty($op->attribute)&&($r['formula']->lookup($addr)->value??null)===null)
    $result['armyRate']=$this->points->apply(stack(2.0,$ops,true),$r,$mods,'fire_rate','Fire_Rate');
   $pts=[];
   foreach($mods as $m)if(strtolower($m->stattagname??'')==='fire_rate')$pts[]=StatPoints::number($m->modifiervalue->constant??null);
   if(!in_array(null,$pts,true)){
    if($ops&&($op->attribute??'')==="attribute'turret_gadget_fire_rate'"&&
       ($op->datatablevalue->datatable??'')==="gbx_ue_data_table'Gadget_AT_Weapon'"&&
       ($op->datatablevalue->rowname??'')==='RocketLauncher'&&!isset($op->postscale)){
     $base=StatPoints::number($r['formula']->lookup($op->datatablevalue)->value??null);
     if($base>0)$result['rocketRate']=$result['turretRate']=$this->points->apply(stack($base,$ops,true),$r,$mods,'fire_rate','Fire_Rate');
    }
    if($neutral&&$pts&&!empty($modes[0]->lightbeam)&&empty($effects["attribute'weapon_projectile_per_shot'"])&&
       ($op->attribute??'')==="attribute'turret_gadget_fire_rate'"&&($op->datatablevalue->datatable??'')==="gbx_ue_data_table'Gadget_AT_Weapon'"&&
       ($op->datatablevalue->rowname??'')==='Beam'&&!isset($op->postscale)){
     $base=StatPoints::number($r['formula']->lookup($op->datatablevalue)->value??null);
     if($base>0)$result['beamRate']=$result['turretRate']=$this->points->apply($base,$r,$mods,'fire_rate','Fire_Rate');
    }
    if(!$ops&&$inputs[0]>0&&$pts&&!array_filter($pts,fn($n)=>$n!=1)&&
       in_array('Weapon_AI_CustomBase',array_column($r['model']['inventory']['chain'],'key'),true)&&!array_filter(array_column($r['roots'],'manufacturer'))){
     $result['aiRate']=$this->points->apply($inputs[0],$r,$mods,'fire_rate','Fire_Rate',aiRatePreview:true);
    }
    if(($op->attribute??'')==="attribute'turret_gadget_fire_rate'"&&($op->datatablevalue->datatable??'')==="gbx_ue_data_table'Gadget_AT_Weapon'"&&
       $neutral&&array_sum($pts)==0&&is_numeric($op->postscale??null)&&$op->postscale>0){
     $base=StatPoints::number($r['formula']->lookup($op->datatablevalue)->value??null);
     if($base>0)$result['turretRate']=$base*$op->postscale;
    }
   }
  }
  $result['zeroRate']=$result['directRate']>0&&$result['cyclicRate']!==null&&$result['cyclicRate']==0&&
    $result['burstCount']==1&&!$result['effectiveBurstDelay']&&!$result['showsCyclicRate']&&
    array_filter($mods,fn($m)=>strtolower($m->stattagname??'')==='fire_rate'&&($m->modifiervalue->constant??0)<0);
  $src=$result['displayBaseRate'];
  $result['text']=$result['rate']===null?'Unresolved':self::display($src===null?$result['rate']:floor($src*10+0.5)/10);
  $roots=array_values(array_filter($r['aspects'],fn($a)=>((int)($a['value']->usemodebitmask??1)&1)&&
   ($a['value']->selectionpriority??'')==='High'&&($a['value']->usemodetag??'')==='barrel'));
  $beam=count($roots)===1?($roots[0]['value']->behavior??null):null;
  if(($beam->damage->attribute??'')==="attribute'meathead_flamethrower_damage_formula'" &&
     !isset($beam->firerate)&&str_ends_with($beam->structtype??'',"WeaponBehaviorDef_FireBeam'"))
   $result['flameRate']=$this->points->apply(stack(2.5,$ops,true),$r,$mods,'fire_rate','Fire_Rate');
  return $result;
 }
}
