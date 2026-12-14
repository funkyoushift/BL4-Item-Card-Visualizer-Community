<?php
declare(strict_types=1);
final class Grenade {
 private const STATS=[
  'grenade_damage_modifier_base_status_effect_charge'=>['elemental_power','CryoImpact',1],
  'gadget_cooldown'=>['cooldown','Cooldown',-1],
  'grenade_gadget_damage'=>['damage','Damage',1],
  'grenade_gadget_radius'=>['splash_radius','Radius',1],
  'grenade_gadget_force'=>['force','Force',1],
  'grenade_gadget_crit_chance'=>['critical_chance','CritChance',1],
  'grenade_gadget_transfusion_percent'=>['transfusion','Transfusion',1],
  'grenade_damage_modifier_base_status_effect_chance'=>['elemental_power','StatusChance',1],
  'grenade_damage_modifier_base_status_effect_damage'=>['elemental_power','StatusDamage',1]
 ];
 private ?object $schema=null;
 private array $defaults=[];
 function __construct(PDO $db){
  $this->schema=json_decode($db->query("SELECT payload FROM struct_defaults WHERE name='Struct_BaseGrenade_Init'")->fetchColumn()?:'null');
  foreach($this->schema->fields??[] as $field){
   $x=$field->default??null;
   if(is_int($x)||is_float($x))$this->defaults[self::column($field->name)]=$x;
  }
 }
 private static function column(string $s):string{return strtolower(preg_replace('/_\d+_[a-f0-9]{32}$/i','',$s));}
 private function field(array $r,string $ref,?float $delta,?float &$projection=null):?float{
  if($delta===null)return null;
  // Clamp the stat-point factor separately from direct attribute deltas.
  $cooldown=$ref==="attribute'gadget_cooldown'";
  $pointFactor=$cooldown?max(0.0,1+$delta):1.0;
  if($cooldown)$delta=0.0;
  $scale=1.0;$pre=$post=$radiusPenalty=0.0;$base=null;$hasPre=false;$repeat=false;$conflict=false;
  foreach($r['inputs'] as $e){
   if(strtolower($e['attribute']??'')!==$ref)continue;
   $a=$e['proposed'];$op=$e['operation'];$x=$e['cookedValue']??$e['baseCandidate'];
   if($e['tableCell']==='absent'){
    if($op==='ScaleMultiply')continue;
    if(strtolower($a->datatable??'')==="gbx_ue_data_table'grenademod_manufacturer_init'"){
     $col=self::column($a->columnname??'');
     if(($ref==="attribute'gadget_cooldown'"&&$col==='cooldown'&&$op==='OverrideBaseValue'&&$this->schema&&
       !strcasecmp($r['formula']->lookup($a)->rowStruct??'',"Asset'".$this->schema->package.'.'.$this->schema->struct."'"))||
       ($ref==="attribute'grenade_gadget_max_number_of_charges'"&&$col==='charges_value'&&$op==='OverrideBaseValue')||
       ($ref==="attribute'grenade_gadget_radius'"&&$col==='radius'&&$op==='PreAdd'))$x=$this->defaults[$col]??$x;
    }
   }
   // No multiplier can restore zero duration. Keep evaluating PostAdd.
   if($cooldown&&$pointFactor==0&&$op==='ScaleMultiply')continue;
   if($x===null)return null;
   if($op==='OverrideBaseValue'){
    // Equal charge overrides agree. Continue processing all bonuses.
    if($cooldown&&$base!==null){
     if($pointFactor>0&&$base!=$x){$conflict=true;$base=$x;}
     continue;
    }
    if($base!==null&&($ref!=="attribute'grenade_gadget_max_number_of_charges'"||$base!=$x))return null;
    $repeat=$repeat||$base!==null;
    $base=$x;
   }
   elseif($op==='ScaleMultiply')$scale*=$x;
   elseif($op==='PreAdd'){$pre+=$x;$hasPre=true;}
   elseif($op==='PostAdd')$post+=$x;
   elseif($op===null&&$ref==="attribute'grenade_gadget_radius'"&&$x<0)$radiusPenalty-=$x;
   elseif($op===null)$delta+=$x;
   else return null;
  }
  if($hasPre&&$ref==="attribute'grenade_gadget_radius'")$base??=0;
  if($base===null||($repeat&&($scale!=1||$delta!=0)))return null;
  $n=($base+$pre)*$scale*(1+$delta)/(1+$radiusPenalty)*$pointFactor+$post;
  // Keep the last typed base for display only, after validating every operand.
  if($conflict){$projection=is_finite($n)?$n:null;return null;}
  return is_finite($n)?$n:null;
 }
 // Reuse the typed defaults and original stack evaluator on an isolated projection.
 function projectedCharges(array $r):?float{
  $ref="attribute'grenade_gadget_max_number_of_charges'";
  $base=null;$kept=[];
  foreach($r['inputs'] as $e){
   if(strtolower($e['attribute']??'')!==$ref)continue;
   if($e['operation']==='OverrideBaseValue'){$base=$e;continue;}
   if($e['operation']==='PostAdd'&&$e['cookedValue']===null&&!$e['sourceAttribute']&&
      in_array($e['part'],['part_Ordinance','part_PredatorDrone'],true))continue;
   $kept[]=$e;
  }
  if(!$base||$base['part']==='part_payload_Axe')return null;
  $r['inputs']=[$base,...$kept];
  $n=$this->field($r,$ref,0);
  return $n>0?$n:null;
 }
 function resolve(array $r,Evaluator $engine):array{
  $f=$r['formula'];$rarity=null;$points=[];$values=$changes=[];$projection=null;
  $borg=in_array('borg_grenade_gadget',array_map('strtolower',array_column($r['model']['inventory']['chain'],'key')),true);
  $selected=array_values(array_filter($r['parts'],fn($p)=>isset($p->inv_comp)));
  foreach([count($selected)===1?$selected[0]:null,...$r['parents']] as $d)
   if(preg_match('/^(?:base_)?comp_\d+_(common|uncommon|rare|epic|legendary|pearlescent)$/i',$d->inv_comp??'',$m)){$rarity=strtolower($m[1]);break;}
  $lookup=fn($table,$row,$column)=>StatPoints::number($f->lookup((object)['datatable'=>"gbx_ue_data_table'".$table."'",'rowname'=>$row,'columnname'=>$column])->value??null);
  $scale=$rarity?$lookup('Rarity_Balance',$rarity==='pearlescent'?'Pearl':$rarity,'stat_scale'):null;
  foreach($r['aspects'] as $a){
   foreach($a['value']->statmodifiers??[] as $mod){
    $v=$mod->modifiervalue??null;
    $points[strtolower($mod->stattagname??'')][]=count((array)$v)===1?StatPoints::number($v->constant??null):null;
   }
   foreach($a['value']->attributeeffects??[] as $e){
    $key=strtolower($e->attributetomodify??'');
    if(!preg_match("/^attribute'grenade_(gadget_homing_turn|shooting_projectile)_speed_scale'$/",$key)||isset($e->modifiertype))continue;
    $raw=$e->modifiervalue??null;$addr=$raw->datatablevalue??null;
    $factor=StatPoints::number($raw->postscale??null);
    $step=strtolower($addr->datatable??'')==="gbx_ue_data_table'grenademod_stats'"?StatPoints::number($f->lookup($addr)->value??null):null;
    $changes[$key]=!array_key_exists($key,$changes)&&$factor<0&&$step!==null?$factor*$step:null;
   }
  }
  $elements=[];
  foreach($r['model']['parts'] as $p)if(preg_match('/^part_(corrosive|fire|radiation|shock|cryo)$/i',$p['candidates'][0]['key']??'',$m))$elements[]=strtolower($m[1]);
  $element=count($elements)===1?$elements[0]:null;$banner=[];
  foreach(self::STATS as $name=>[$tag,$row,$direction]){
   $ref="attribute'".$name."'";$list=$points[$tag]??[];$delta=0.0;
   if($list){
    $step=$borg&&$row==='StatusDamage'?1.0:$lookup('GrenadeMod_Stats',$row,'default');
    if($step===null||$scale===null||in_array(null,$list,true))$delta=null;
    else{
     // Field scaling accumulates products. UI deltas scale the sum once.
     foreach($list as $n)$delta+=$direction*$n*$step*$scale;
     $changes[$ref]=$direction*array_sum($list)*$step*(in_array($row,['Damage','Radius'],true)?f32($scale):$scale);
    }
   }
   if($row==='CryoImpact'&&$element==='cryo')$banner['cryoEfficiency']=$this->field($r,$ref,$delta);
   if(in_array($row,['Damage','Radius','Cooldown'],true))$values[$ref]=$this->field($r,$ref,$delta,$projection);
  }
  $ref="attribute'grenade_gadget_max_number_of_charges'";
  $values[$ref]=$this->field($r,$ref,0);
  if($elements&&$element!=='cryo'){
   $tags=preg_grep('/elemental|status/i',array_keys($points));
   $knownTags=!array_diff($tags,['elemental_power']);
   $interval=$engine->evaluate("attribute'Att_PlayerShared_DoTInterval'");
   $damage=$values["attribute'grenade_gadget_damage'"];
   foreach(['dps'=>'elementalDamagePerSecond','chance'=>'elementalChancePercent'] as $column=>$field){
    $banner[$field]=null;
    if(!$element||!$knownTags)continue;
    $ref="attribute'grenade_damage_modifier_base_status_effect_".($column==='dps'?'damage':'chance')."'";

    $delta=$tags?($changes[$ref]??null):0;
    // Match the shared additive factor used by direct modifiers and stat points.
    $factor=$this->field($r,$ref,$column==='chance'?$delta:0);
    $cell=$f->lookup((object)['datatable'=>"gbx_ue_data_table'Status_Application_Defaults'",'rowname'=>$element,'columnname'=>$column]);
    $scalar=StatPoints::number($cell->value->value??null);
    if($scalar===null||$delta===null||$factor===null)continue;
    if($column==='chance')$banner[$field]=100*$factor*$scalar;
    elseif($interval>0&&$damage!==null)$banner[$field]=$damage*$factor*$scalar*(1+$delta)/$interval;
   }
  }
  return [$values,$changes,$banner,$projection];
 }
}
