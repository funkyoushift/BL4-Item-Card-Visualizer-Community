<?php
declare(strict_types=1);
final class WeaponBanner {
 private static function status(array $effects,string $field):?float{
  $base=null;$scales=[];$default=1;
  foreach($effects["attribute'weapon_damage_modifier_base_status_effect_".$field."'"]??[] as $e){
   if($e['operation']==='OverrideBaseValue'){
    if($base!==null||$e['cookedValue']===null)return null;
    $base=$e['cookedValue'];
   }elseif($e['operation']==='ScaleMultiply'){
    $scales[]=$e;
    if($field==='chance'&&$e['tableCell']==='absent'&&empty($e['explicit']->columnname))$default=null;
   }else return null;
  }
  if($base===null)return null;
  foreach($scales as $e){
   $x=PrimaryMode::operand($e,$default);if($x===null)return null;
   $base*=$x;
  }
  return $base;
 }
 private static function field(string $label,?float $value,string $unit,?string $element=null):array{
  $status=$value===null?'unresolved':'calculated';
  $display=$value===null?'Unresolved':number_format(floor($value+0.5)).$unit;
  return compact('label','value','display','element','status');
 }
 static function levelIndependent(array $r,PrimaryMode $mode,StatPoints $points):array{
  if($r['level']!==null||!in_array('Weapon',array_column($r['model']['inventory']['chain'],'key'),true)||
     $r['model']['inventory']['unresolved']||$r['model']['composition']['unresolved']||
     array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)||
     array_filter($r['aspects'],fn($a)=>$a['unresolved']))return [];
  // Discard formula candidates evaluated with the encoded header operand.
  foreach($r['inputs'] as &$e)$e['baseCandidate']=null;
  unset($e);
  require_once __DIR__.'/Elements.php';
  return self::fields($r,[],Elements::cryo($r,$points),$mode,$points,null,[]);
 }
 static function fields(array $r,array $values,array $cryo,PrimaryMode $mode,StatPoints $points,?Evaluator $engine,array $alternateMode,bool $labelsOnly=false):array{
  require_once __DIR__."/Elements.php";
  [$primary,$secondary]=Elements::types($r['aspects']);
  [$selected,$part,$count]=$mode->elementContext($r);
  $behavior=$selected->behavior??null;
  $types=$mods=$damageModes=$out=[];$binding=null;
  $sharedDamagePoints=$sharedStatusPoints=true;$unknownStatus=$altPoints=false;
  foreach($r['model']['parts'] as $p)if(count($p['candidates'])===1&&preg_match('/^part_(corrosive|fire|radiation|shock|cryo)$/i',$p['candidates'][0]['key'],$m))$types[]=strtolower($m[1]);
  foreach($r['aspects'] as $a){
   $v=$a['value'];$mask=(int)($v->usemodebitmask??3)&3;
   if(($mask&1)&&str_ends_with($v->structtype??'',".WeaponDamageTypeAspect'"))$binding??=$a;
   if(isset($v->behavior->damage))$damageModes[]=[$a['part'],$v,$mask];
   foreach($v->statmodifiers??[] as $mod){
    if($mask&1)$mods[]=$mod;
    $tag=strtolower($mod->stattagname??'');
    if($tag==='damage'&&in_array($mask,[1,2],true))$sharedDamagePoints=false;
    if(!preg_match('/elemental|status/',$tag))continue;
    if($mask&2)$altPoints=true;
    if(($mask&1)&&$tag!=='elemental_power')$unknownStatus=true;
    if(in_array($mask,[1,2],true))$sharedStatusPoints=false;
   }
  }
  $pattern="/^damagetype'(fire|shock|corrosive|radiation)'$/i";
  if(!$types&&$selected&&$binding&&$binding['part']===$part&&preg_match($pattern,$primary??'',$m))$types[]=strtolower($m[1]);
  if(!$types&&!$binding&&$count===1&&str_ends_with($behavior->structtype??'',".WeaponBehaviorDef_FireBeam'")&&!empty($behavior->lightbeam)&&preg_match($pattern,$behavior->damagetype??'',$m))$types[]=strtolower($m[1]);
  $exclusive=false;$alternate=false;$same=!empty($behavior->damage->attribute)&&count($damageModes)===2;
  foreach($damageModes as [$source,$v,$mask]){
   if($mask===2)$alternate=true;
   if($mask===1||$mask===2)$exclusive=true;
   if(!$same||$part!==$source||empty($v->usemodetag)||$v->usemodetag!==$selected->usemodetag||
      $v->behavior->structtype!==$behavior->structtype||count((array)$v->behavior->damage)!==1||
      ($v->behavior->damage->attribute??null)!==$behavior->damage->attribute)$same=false;
  }
  $shared=isset($behavior->damage)&&(!$exclusive||($same&&$alternate));
  $sharedStatusModifiers=$sharedStatusPoints&&!$unknownStatus;
  $sharedStatusPoints=$shared&&$sharedStatusPoints&&!$unknownStatus;
  $inputs=[[],[]];$sameDamage=true;
  foreach($r['inputs'] as $e){
   $key=strtolower($e['attribute']??'');$mask=($e['useModeMask']??3)&3;
   if($key==="attribute'weapon_damage'"&&($mask===1||$mask===2))$sameDamage=false;
   if($mask&1)$inputs[0][$key][]=$e;
   if($mask&2)$inputs[1][$key][]=$e;
  }
  $first=$primary==="damagetype'cryo'"?'cryo':(count($types)===1&&$types[0]!=='cryo'?$types[0]:null);
  $second=$secondary==="damagetype'cryo'"?'cryo':(preg_match($pattern,$secondary??'',$m)?strtolower($m[1]):null);
  foreach([$first,$second] as $alt=>$element){
   if(!$element)continue;
   if($element==='cryo'){
    $x=$cryo[$alt]??null;
    $row=self::field($alt?'Secondary Cryo efficiency':'Cryo efficiency',$x===null?null:($alt?f32($x*100):($cryo['percent']??$x*100)),'% Cryo Efficiency');
    if($alt&&$x===null&&($cryo['trial']??0)>0&&is_finite($percent=f32($cryo['trial']*100))&&
       !$r['model']['composition']['unresolved']&&!$r['model']['inventory']['unresolved']&&
       !array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)&&!array_filter($r['aspects'],fn($a)=>$a['unresolved']))
     $row=array_replace($row,['estimate'=>$cryo['trial'],'resolution'=>'estimated','display'=>'≈'.number_format(floor($percent+0.5)).'% Cryo Efficiency',
       'assumption'=>'Uses shared Cryo modifiers and secondary points. Template precedence may differ.']);
    $row['value']=$x;$out[]=$row;continue;
   }
   // Primary status chance depends on scoped status modifiers, independently
   // of which composition supplies the unresolved shot damage.
   $independentChance=!$alt&&count($r['model']['composition']['candidates']??[])>1&&
      empty($r['model']['inventory']['unresolved'])&&!array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1);
   if($labelsOnly&&!$independentChance){
    $out[]=self::field($alt?'Secondary elemental damage':ucfirst($element).' damage',null,' DMG/s',$alt?$element:null);
    $out[]=self::field($alt?'Secondary elemental chance':'Elemental chance',null,'%',$alt?$element:null);
    continue;
   }
   $factor=static fn($name)=>$points->apply(1,$r,$mods,'elemental_power',$name);
   $chance=self::status($inputs[$alt],'chance');
   $damageScale=self::status($inputs[$alt],'damage');
   $supported=$alt?$sharedStatusPoints:!$unknownStatus;
   $cf=$alt&&!$altPoints?1:($supported?$factor('Status_Chance'):null);
   $df=$supported?$factor('Status_Damage'):null;
   $chancePercent=$alt&&$chance!==null&&$chance==0?0:($chance===null||$cf===null?null:$chance*$cf*100);
   $damage=$values["attribute'weapon_damage'"]??null;
   if($alt){
    if(!$shared||!$sharedDamagePoints)$damage=null;
    elseif(!$sameDamage&&$engine){
     $effects=$inputs[1]["attribute'weapon_damage'"]??[];
     $damage=array_filter($effects,fn($e)=>$e['operation']!=='ScaleMultiply')?null:$mode->alternateElementDamage($r,$selected,$inputs[1]);
    }
   }
   $cell=$r['formula']->lookup((object)['datatable'=>"gbx_ue_data_table'Status_Application_Defaults'",'rowname'=>$element,'columnname'=>'dps']);
   $scalar=StatPoints::number($cell->value->value??null);
   $interval=$engine?->evaluate("attribute'Att_PlayerShared_DoTInterval'");
   $dps=$damage!==null&&$damageScale!==null&&$scalar!==null&&(!$alt||$scalar>0)&&$interval>0&&$df!==null?$damage*$damageScale*$scalar/$interval*$df:null;
   if($alt&&$dps===null&&!$altPoints&&$scalar>0&&$interval>0&&$damageScale!==null&&
      isset($alternateMode['damage'])&&preg_match('/^Underbarrel_(Rcokets|Rockets|Grenade|Blowback|Multitaser|Taser|Railgun)$/i',$alternateMode['tag']??'')){
    $dps=$alternateMode['damage']*$damageScale*$scalar/$interval;
   }
   $out[]=self::field($alt?'Secondary elemental damage':ucfirst($element).' damage',$dps,' DMG/s',$alt?$element:null);
   if(!$alt&&!$labelsOnly&&$dps===null&&$damageScale>0&&$scalar>0&&$interval>0&&$df>0&&
      !$r['model']['composition']['unresolved']&&!$r['model']['inventory']['unresolved']&&
      !array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)&&
      !array_filter($r['aspects'],fn($a)=>$a['unresolved'])){
    $composition=$r['model']['composition']['candidates']??[];
    $firstKeys=array_map('strtolower',array_column($r['model']['parts'][0]['candidates']??[],'key'));
    $isLeading=count($composition)===1&&in_array(strtolower($composition[0]['key']),$firstKeys,true);
    $hit=$values['heavyPreview']["attribute'weapon_damage'"]??$values['heavyElementHit']??null;
    if($isLeading&&$hit>0&&is_finite($estimate=$hit*$damageScale*$scalar/$interval*$df))
     $out[array_key_last($out)]=array_replace(end($out),['estimate'=>$estimate,'resolution'=>'estimated',
      'display'=>'≈'.number_format(floor($estimate+0.5)).' DMG/s',
      'assumption'=>'Uses the leading tied heavy projectile and its status modifiers. Competing firing modes may change the hit.']);
   }
   $sharedProjection=$alt&&!$exclusive&&$sharedDamagePoints&&$sameDamage&&$sharedStatusModifiers;
   if($sharedProjection)$df=$factor('Status_Damage');
   if((!$alt||$sharedProjection)&&$dps===null&&(isset($values['orderedDisplay'])||isset($values['trialMode']))&&$damageScale>0&&$scalar>0&&$interval>0&&$df>0){
    $comps=$r['model']['composition']['candidates']??[];
    $firstKeys=array_map('strtolower',array_column($r['model']['parts'][0]['candidates']??[],'key'));
    $late=count($comps)===1&&!in_array(strtolower($comps[0]['key']),$firstKeys,true);
    $hit=($values['orderedDisplay']??$values['trialMode'])["attribute'weapon_damage'"]??null;
    if(!$late&&$hit>0&&!in_array('heavy_weapon_gadget',array_column($r['model']['inventory']['chain'],'key'),true)){
     $estimate=$hit*$damageScale*$scalar/$interval*$df;
     if(is_finite($estimate))$out[array_key_last($out)]=array_replace(end($out),['estimate'=>$estimate,'resolution'=>'estimated',
      'display'=>'≈'.number_format(floor($estimate+0.5)).' DMG/s','assumption'=>$alt?'Uses the preferred hit for both elements where shot modifiers and stat points are shared. Alternate firing behavior may differ.':'Uses the preferred primary hit with the installed elemental multiplier and tick interval. Mixed firing modes may change the hit.']);
    }
   }
   if($alt&&!$labelsOnly&&(!$altPoints||($sharedStatusModifiers&&
      !$r['model']['composition']['unresolved']&&!$r['model']['inventory']['unresolved']&&
      !array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)&&!array_filter($r['aspects'],fn($a)=>$a['unresolved'])))&&$dps===null&&!isset($out[array_key_last($out)]['estimate'])&&
      $interval>0&&$scalar>0&&$damageScale>0){
    $barrels=array_values(array_filter($damageModes,fn($m)=>$m[2]===2&&($m[1]->usemodetag??'')===($altPoints?'Underbarrel_MirvGrenade':'barrel')&&!in_array($m[1]->bremovefromusemodes??false,[true,'true'],true)));
    $firstAlternate=array_values(array_filter($damageModes,fn($m)=>$m[2]===2))[0]??null;
    if(($altPoints?count(array_unique(array_map(fn($m)=>$m[1]->behavior->damage->attribute??null,$barrels)))===1:count($barrels)===1)&&$firstAlternate===$barrels[0]){
     $trial=$r;$trial['aspects']=[];
     foreach($r['aspects'] as $a)if(((int)($a['value']->usemodebitmask??3))&2){
      $a['value']=clone $a['value'];$a['value']->usemodebitmask=3;$trial['aspects'][]=$a;
     }
     $hit=$mode->alternateElementDamage($trial,$barrels[0][1],$inputs[1]);
     if($altPoints)$hit*=$factor('Status_Damage');
     if($hit>0){
      $estimate=$hit*$damageScale*$scalar/$interval;
      if(is_finite($estimate))$out[array_key_last($out)]=array_replace(end($out),['estimate'=>$estimate,'resolution'=>'estimated',
       'display'=>'≈'.number_format(floor($estimate+0.5)).' DMG/s','assumption'=>$altPoints?'Uses the leading MIRV damage reference with alternate modifiers and shared elemental points. Competing modes may differ.':'Uses the dedicated alternate barrel with secondary modifiers and status scaling. Mixed firing modes may change the hit.']);
     }
    }
   }
   if($alt&&!$labelsOnly&&!$altPoints&&$dps===null&&!isset($out[array_key_last($out)]['estimate'])&&
      $interval>0&&$scalar>0&&$damageScale>0&&($alternateMode['damage']??0)>0&&
      !array_filter($damageModes,fn($m)=>$m[2]===2&&!preg_match('/^underbarrel/i',$m[1]->usemodetag??''))){
    $estimate=$alternateMode['damage']*$damageScale*$scalar/$interval;
    if(is_finite($estimate))$out[array_key_last($out)]=array_replace(end($out),['estimate'=>$estimate,'resolution'=>'estimated',
     'display'=>'≈'.number_format(floor($estimate+0.5)).' DMG/s','assumption'=>'Uses the sole alternate damage source and installed status scaling. Shared firing modes may change the hit.']);
   }
   if($alt&&!$labelsOnly&&$sharedStatusModifiers&&$altPoints&&$dps===null&&!isset($out[array_key_last($out)]['estimate'])&&
      $interval>0&&$scalar>0&&$damageScale>0&&($alternateMode['damage']??0)>0&&
      !$r['model']['composition']['unresolved']&&!$r['model']['inventory']['unresolved']&&
      !array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)&&!array_filter($r['aspects'],fn($a)=>$a['unresolved'])){
    $lead=array_values(array_filter($damageModes,fn($m)=>$m[2]===2))[0][1]->usemodetag??'';
    $estimate=$alternateMode['damage']*$damageScale*$scalar/$interval*$factor('Status_Damage');
    if($estimate>0&&is_finite($estimate)&&preg_match('/^Underbarrel_/i',$lead)&&$lead===($alternateMode['tag']??null))
     $out[array_key_last($out)]=array_replace(end($out),['estimate'=>$estimate,'resolution'=>'estimated',
      'display'=>'≈'.number_format(floor($estimate+0.5)).' DMG/s','assumption'=>'Uses the leading alternate mode with shared elemental points. Mixed firing modes may change the hit.']);
   }
   if($alt&&!$labelsOnly&&!$altPoints&&$dps===null&&!isset($out[array_key_last($out)]['estimate'])&&
      $interval>0&&$scalar>0&&$damageScale>0&&
      !$r['model']['composition']['unresolved']&&!$r['model']['inventory']['unresolved']&&
      !array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)&&!array_filter($r['aspects'],fn($a)=>$a['unresolved'])){
    $exclusive=array_filter($damageModes,fn($m)=>$m[2]===2&&!in_array($m[1]->bremovefromusemodes??false,[true,'true'],true));
    $leader=array_values(array_filter($exclusive,fn($m)=>($m[1]->selectionpriority??null)==='High'))[0]??null;
    if(count($exclusive)>=2&&$leader&&preg_match('/^(?:barrel|Underbarrel_(?:Rockets|Rcokets|Taser|MirvGrenade))$/i',$leader[1]->usemodetag??'')&&
       !array_filter($exclusive,fn($m)=>!in_array($m[1]->selectionpriority??'Default',['Default','Low','Medium','High'],true))){
     $trial=$r;$trial['aspects']=[];
     foreach($r['aspects'] as $a)if(((int)($a['value']->usemodebitmask??3))&2){
      $a['value']=clone $a['value'];$a['value']->usemodebitmask=3;$trial['aspects'][]=$a;
     }
     $hit=$mode->alternateElementDamage($trial,$leader[1],$inputs[1]);
     $estimate=$hit*$damageScale*$scalar/$interval;
     if($estimate>0&&is_finite($estimate))$out[array_key_last($out)]=array_replace(end($out),['estimate'=>$estimate,'resolution'=>'estimated',
       'display'=>'≈'.number_format(floor($estimate+0.5)).' DMG/s','assumption'=>'Uses the first high-priority alternate damage source and secondary modifiers. Competing modes may differ.']);
    }
   }
   $out[]=self::field($alt?'Secondary elemental chance':'Elemental chance',$chancePercent,'%',$alt?$element:null);
   if($alt&&!$labelsOnly&&!$shared&&$sharedStatusModifiers&&$altPoints&&$chance!==null&&$chancePercent===null&&
      !$r['model']['composition']['unresolved']&&!$r['model']['inventory']['unresolved']&&
      !array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)&&!array_filter($r['aspects'],fn($a)=>$a['unresolved'])){
    $scale=$factor('Status_Chance');
    if($scale!==null&&is_finite($x=$chance*$scale*100)&&$x>=0)
     $out[array_key_last($out)]=array_replace(end($out),['estimate'=>$x,'resolution'=>'estimated','display'=>'≈'.number_format(floor($x+0.5)).'%','assumption'=>'Uses shared elemental stat points with secondary status modifiers. Competing firing behaviors may differ.']);
   }
  }
  return $out;
 }
}


