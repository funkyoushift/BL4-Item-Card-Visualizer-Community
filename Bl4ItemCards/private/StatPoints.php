<?php
declare(strict_types=1);
final class StatPoints {
 private array $schemas=[];
 function __construct(PDO $db){
  foreach($db->query("SELECT name,payload FROM struct_defaults WHERE name IN ('Struct_BaseWeaponInitialization','Struct_Weapon_Magazine_Init','Struct_WeaponStats','Struct_HeavyWeaponStats','Struct_Gadget_HW_Barrel_Init')") as $row)
   $this->schemas[$row['name']]=json_decode($row['payload']);
 }
 function alternateDefault(object $addr,Formula $f):?float{
  $cell=$f->lookup($addr);$matches=[];
  if($cell->status!=='absent')return null;
  foreach($this->schemas as $s)if(!strcasecmp($cell->rowStruct??'',"Asset'".$s->package.'.'.$s->struct."'"))
   foreach($s->fields as $field)if(!strcasecmp(preg_replace('/_\d+_[a-f0-9]{32}$/i','',$field->name),$addr->columnname))$matches[]=self::numericDefault($field);
  return count($matches)===1?$matches[0]:null;
 }
 static function number(mixed $x):?float{return is_string($x)&&is_numeric($x)&&is_finite((float)$x)?(float)$x:null;}
 static function sniperFactor(array $r,object $mode):float{
  $numbered=preg_match('/^barrel_[0-9]+$/i',$mode->usemodetag)&&str_ends_with($mode->behavior->structtype??'',".WeaponBehaviorDef_FireProjectile'");
  $manu=null;$sniper=false;
  foreach($r['roots'] as $d){
   if(!empty($d->manufacturer))$manu=strtolower($d->manufacturer);
   if(strtolower($d->inv??'')==='weapon_sr')$sniper=true;
  }
  return $numbered&&$sniper&&$manu==="manufacturer'maliwan'"?1.2:1;
 }
 function heavyDefault(object $addr,Formula $f):?float{
  $s=$this->schemas['Struct_Gadget_HW_Barrel_Init']??null;
  if(!$s||strcasecmp($f->lookup($addr)->rowStruct??'',"Asset'".$s->package.'.'.$s->struct."'"))return null;
  foreach($s->fields as $field)if(!strcasecmp($field->name,$addr->columnname))return self::numericDefault($field);
  return null;
 }
 private static function numericDefault(object $field):?float{
  $v=$field->default??null;return is_float($v)||is_int($v)?$v:null;
 }
 function reloadFactors(array $r,array $mods,float $scoped):?array{
  if(!$mods)return [1.0,1.0];
  if(!is_finite($scoped))return null;
  $parts=null;
  $this->apply(1,$r,$mods,'reload_speed','Reload_Time',-1,1,$scoped,$parts);
  return $parts;
 }
 function apply(?float $base,array $r,array $mods,string $tag,string $row,int $direction=1,float $factor=1,float $scoped=0,?array &$parts=null,bool $defaultStepOnly=false,bool $aiRatePreview=false,?float &$pointTotal=null,?string $heavyAccuracyColumn=null):?float{
  if($base===null)return null;
  $f=$r['formula'];$sum=0.0;$has=false;
  foreach($mods as $mod){
   if(strtolower($mod->stattagname??'')!==$tag)continue;
   $has=true;$v=$mod->modifiervalue??null;$a=$v->datatablevalue??null;
   if(!empty($v->attribute))return null;
   if(!empty($a->datatable)&&strtolower($a->datatable)!=="gbx_ue_data_table'none'"){
    if(property_exists($v,'constant')||empty($a->rowname)||empty($a->columnname))return null;
    $n=self::number($f->lookup($a)->value??null);
   }else $n=self::number($v->constant??null);
   if($n===null)return null;$sum+=$n;
  }
  $pointTotal=$sum;if(!$has)return $base;
  $heavy=false;$manufacturer=$rarity=null;
  foreach($r['roots'] as $d){
   if(strtolower($d->inv??'')==='heavy_weapon_gadget')$heavy=true;
   if(!empty($d->manufacturer))$manufacturer=$d->manufacturer;
  }
  $noBrandCrit=$manufacturer===null&&$tag==='critical_damage'&&
   in_array('Weapon_AI_CustomBase',array_column($r['model']['inventory']['chain'],'key'),true);
  $aiRate=$aiRatePreview&&$manufacturer===null&&$tag==="fire_rate"&&in_array("Weapon_AI_CustomBase",array_column($r["model"]["inventory"]["chain"],"key"),true);
  if(!$aiRate&&!$noBrandCrit&&!preg_match("/^manufacturer'([^']+)'$/i",$manufacturer??'',$match))return null;
  $manu=$heavyAccuracyColumn??($match[1]??null);$selected=array_values(array_filter($r['parts'],fn($p)=>isset($p->inv_comp)));
  foreach([count($selected)===1?$selected[0]:null,...$r['parents']] as $d)
   if(preg_match('/^(?:base_)?comp_\d+_(common|uncommon|rare|epic|legendary|pearlescent)$/i',$d->inv_comp??'',$m)){$rarity=strtolower($m[1]);break;}
  if(!$rarity&&$aiRate&&($r['model']['composition']['unresolved']??'')==='No encoded composition'){
   $default=self::number($f->lookup((object)['datatable'=>"gbx_ue_data_table'Weapon_Stats'",'rowname'=>$row,'columnname'=>'default'])->value??null);
   return $default>0?$base*(1+$sum*$default):null;
  }
  if(!$rarity&&!empty($r['neutralPreview']))$rarity='common';
  if(!$rarity)return null;
  if(count($selected)===1&&array_filter($r['roots'],fn($d)=>str_starts_with(strtolower($d->inv??''),'weapon_'))&&
     preg_match("/^rarity'\d+_(common|uncommon|rare|epic|legendary|pearlescent)'$/i",$selected[0]->rarity??'',$tier))$rarity=strtolower($tier[1]);
  $lookup=fn($t,$name,$column)=>$f->lookup((object)['datatable'=>"gbx_ue_data_table'".$t."'",'rowname'=>$name,'columnname'=>$column]);
  $scale=self::number($lookup('Rarity_Balance',$rarity==='pearlescent'?'Pearl':$rarity,'stat_scale')->value??null)??($rarity==='common'?1:null);
  // Leading attachments precede the composition that would supply rarity scaling.
  if(count($selected)===1&&((!empty($r['positionPreview'])&&!isset($r['parts'][0]->inv_comp))||isset($r['parts'][0]->foregrip)||isset($r['parts'][0]->barrel)))$scale=1;
  $heavy=$heavy&&($heavyAccuracyColumn!==null||in_array($row,['Damage','Damage_Radius','Fire_Rate','Max_Loaded_Ammo','Cooldown_Reduction','Critical_Damage'],true));
  $table=$heavy?'Heavy_Weapon_Stats':'Weapon_Stats';
  $step=self::number($lookup($table,$row,'default')->value??null);
  // Manufacturerless AI inventory uses only the default critical point step.
  if($aiRate)return $step>0&&$scale>0?$base*(1+$sum*$step*$scale):null;
  if($noBrandCrit)return $step===null||$scale===null?null:$base+$sum*$step*$scale;
  $cell=$lookup($table,$row,$manu);$mult=self::number($cell->value??null);
  if(in_array($row,['Status_Damage','Status_Chance'],true)){
   $types=array_map('strtolower',array_column($r['model']['inventory']['chain'],'key'));
   if(!(strtolower($manu)==='maliwan' && array_intersect($types,['weapon_sg','weapon_sm'])) &&
      !($row==='Status_Chance' && strtolower($manu)==='borg' && in_array('weapon_sm',$types,true)))$mult=1;
   return $step===null||$mult===null||$scale===null?null:1+$sum*$step*$mult*$scale;
  }
  if($cell->status==='absent'){
   $schema=$this->schemas[$heavy?'Struct_HeavyWeaponStats':'Struct_WeaponStats']??null;
   foreach($schema->fields??[] as $field)if(!strcasecmp(preg_replace('/_\d+_[a-f0-9]{32}$/i','',$field->name),$manu)){
    $mult=self::numericDefault($field);if($heavy)break;
   }
  }
  if($defaultStepOnly||($row==='Damage_Radius'&&strtolower($manu)==='maliwan'&&
     in_array('weapon_sr',array_map('strtolower',array_column($r['model']['inventory']['chain'],'key')),true)))$mult=1.0;
  if($heavyAccuracyColumn!==null){
   if(!$heavy||$step===null||$mult===null||$scale===null)return null;
   $reduction=f32(f32(f32(f32($mult)*f32($scale))*f32($step))*f32($sum));
   return f32(f32($base)*f32(1+max(-1,-$reduction)));
  }
  if($tag==='reload_speed'&&$step!==null&&$mult!==null&&$scale!==null){
   $point=$step*$mult*$scale;
   $parts=[1-($sum-$scoped)*$point,1-$scoped*$point];
  }
  if($tag==='critical_damage')return $step===null||$mult===null||$scale===null?null:$base+$sum*$step*$mult*$scale;
  if($tag==="damage"){
   if($step===null||$mult===null||$scale===null)return null;
   if(!empty($r['trialAlt']))return f32(1+max(-1,f32(f32(f32(f32($step)*f32($scale))*f32($mult))*f32($sum))));
   $point=$step*($mult*$factor)*$scale;
   $shared=1+($sum-$scoped)*$point;$local=1+$scoped*$point;
   return $scoped==0?$base*$shared*$local:f32(f32(f32($base)*f32($shared))*f32($local));
  }
  return $step===null||$mult===null||$scale===null?null:$base*max(0,1+$direction*$sum*$step*$mult*$scale*$factor);
 }
}
