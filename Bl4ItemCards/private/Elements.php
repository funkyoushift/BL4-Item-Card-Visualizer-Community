<?php
declare(strict_types=1);
final class Elements {
 public static function types(array $aspects):array{
  $primary=$high=$medium=$rail=$taser=[];$unknown=false;
  foreach($aspects as $a){
   $v=$a['value'];$mask=(int)($v->usemodebitmask??3);$priority=$v->selectionpriority??'Default';
   if(str_ends_with($v->structtype??'',".WeaponDamageTypeAspect'")&&!empty($v->damagetype)){
    $type=strtolower($v->damagetype);
    if($mask&1)$primary[$type]=true;
    if(($mask&2)&&!in_array($priority,['Default','Low','Medium','High'],true))$unknown=true;
    if($mask===2&&$priority==='High')$high[$type]=true;
    if($mask===2&&$priority==='Medium')$medium[]=[$a['part'],$type];
   }
   if($mask!==2||empty($v->behavior->damage))continue;
   if(strtolower($v->usemodetag??'')==='underbarrel_taser')$taser[]=$a['part'];
   if($priority==='High'&&str_ends_with($v->behavior->structtype??'',".WeaponBehaviorDef_FireProjectile'"))$rail[]=$v;
  }
  if(!$high&&count($medium)===1&&in_array($medium[0][0],$taser,true))$high[$medium[0][1]]=true;
  if(!$high&&count($rail)===1&&strtolower($rail[0]->usemodetag??'')==='underbarrel_railgun'&&
    preg_match("/^damagetype'(shock|fire|radiation|corrosive)'$/i",$rail[0]->behavior->damagetype??''))$high[strtolower($rail[0]->behavior->damagetype)]=true;
  return [count($primary)===1?array_key_first($primary):null,!$unknown&&count($high)===1?array_key_first($high):null];
 }
 public static function cryo(array $r,StatPoints $points):array{
  $out=[];
  foreach(self::types($r['aspects']) as $index=>$type){
   if($type!=="damagetype'cryo'")continue;
   $bit=1<<$index;$base=1.0;$tile=1.0;$mods=[];$trial=false;$shared=true;
   foreach($r['inputs'] as $e){
    if(!(($e['useModeMask']??3)&$bit)||strtolower($e['attribute']??'')!=="attribute'impact_contribution_scalar'")continue;
    $n=PrimaryMode::operand($e,1);
    if($e['operation']!=='ScaleMultiply'||$n===null)continue 2;
    if(($e['useModeMask']??3)!=3)$shared=false;
    if($index&&$e['templateChanged']&&$e['cookedValue']!==null&&$n!=1)$trial=true;
    $base*=$n;$tile=f32($tile*f32($n));
   }
   foreach($r['aspects'] as $a)if((int)($a['value']->usemodebitmask??3)&$bit)
    foreach($a['value']->statmodifiers??[] as $mod)$mods[]=$mod;
   if($trial&&!$shared)continue;
   $out[$trial?'trial':$index]=$points->apply($base,$r,$mods,'elemental_power','CryoImpact');
   if(!$index&&$out[$index]===$base&&$tile>0&&is_finite(f32($tile*100)))$out['percent']=f32($tile*100);
  }
  return $out;
 }
 public static function scalars(array $r):array{
  $types=self::types($r['aspects']);$out=[];$f=$r['formula'];
  foreach(["attribute'weapon_ui_calc_elemental_dps_scalar'","attribute'weapon_ui_calc_elemental_dps_scalar_mode02'"] as $key){
   $v=$f->resolver($key);
   if(($v->structtype??'')!=="Asset'/Script/OakGame.OakStatusEffectApplicationDefaultsValueResolver'"||
    !in_array($v->bresolveelementfromcontext??null,[true,'true'],true)||empty($v->property)||empty($v->datatable))continue;
   if(!preg_match("/^damagetype'(cryo|fire|shock|corrosive|radiation)'$/",$types[$v->index??0]??'',$m))continue;
   $cell=$f->lookup((object)['datatable'=>$v->datatable,'rowname'=>$m[1],'columnname'=>$v->property])->value??null;
   $raw=$cell->value??$cell;
   if(is_string($raw)&&is_numeric($raw)&&is_finite((float)$raw))$out[$key]=(float)$raw;
  }
  return $out;
 }
}
