<?php
// Funk's detached preview calculations, bounded to the tested source families.
final class PositionPreview {
 static function alternate(array $r,StatPoints $points,Evaluator $engine,string $ref):?float{
  if(!in_array('MAL_SM',array_column($r['model']['inventory']['chain'],'key'),true)||
     count($r['model']['composition']['candidates'])!==1)return null;
  $tag=match($ref){"ui_stat'uistat_UB_MAL_SM_03'"=>'Underbarrel_Railgun',"ui_stat'uistat_UB_MAL_SM_01'"=>'Underbarrel_Laserwire',default=>null};
  if(!$tag)return null;
  $m=[];$mods=[];$multi=[[],[]];
  foreach($r['aspects']as $a){
   if($a['unresolved'])return null;
   $v=$a['value'];
   if(($v->usemodebitmask??null)==2&&isset($v->behavior->damage))$m[]=$v;
   if(!(($v->usemodebitmask??3)&2))continue;
   foreach($v->statmodifiers??[]as $mod)if(strtolower($mod->stattagname??'')==='damage'){
    if(!isset($v->usemodebitmask)||!isset($mod->modifiervalue->constant))return null;
    $mods[]=$mod;
   }
  }
  if(count($m)!==1||$m[0]->usemodetag!==$tag||empty($m[0]->behavior->damage->attribute))return null;
  $base=$engine->evaluate($m[0]->behavior->damage->attribute);
  if(!($base>0))return null;
  foreach($r['inputs']as $x){
   if(!(($x['useModeMask']??3)&2)||strtolower($x['attribute']??'')!=="attribute'weapon_damage'")continue;
   if($x['operation']!=='ScaleMultiply')return null;
   $n=$x['cookedValue'];
   if($n===null&&$x['tableCell']==='absent'&&$x['proposed'])$n=$points->alternateDefault($x['proposed'],$r['formula']);
   if(!is_numeric($n))return null;
   $multi[(int)isset($x['useModeMask'])][]=$n;
  }
  $bonus=$points->apply(1,$r+['trialAlt'=>true,'positionPreview'=>true],$mods,'damage','Damage');
  if($bonus===null)return null;
  $scale=1;foreach([...$multi[0],$bonus,...$multi[1]]as $n)$scale=f32($scale*f32($n));
  $hit=f32(f32($base)*$scale);
  return $hit>0&&$hit<9999999?$hit:null;
 }

 static function project(array $r,array $rows,PrimaryMode $mode, array $values):array{
  if(!$r['level']||$r['model']['inventory']['unresolved']||$r['model']['composition']['unresolved']||
     count($r['model']['composition']['candidates'])!==1||
     array_filter($r['model']['parts'],fn($p)=>count($p['candidates'])!==1)||
     array_filter($r['aspects'],fn($a)=>$a['unresolved']))return [];
  $chain=array_column($r['model']['inventory']['chain'],'key');
  $late=!isset($r['parts'][0]->inv_comp);
  $f=$r['formula'];$expr=fn($name,$args)=>Expression::run($f->resolver("attribute'".$name."'")->expression??null,
    fn($k)=>$args[strtolower($k)]??null,fn()=>null,true);
  $ui=array_column($rows,'visibility','ref');
  $active=[];
  foreach($r['aspects'] as $a){
   $b=$a['value'];
   if((($b->usemodebitmask??1)&1)&&preg_match('/^barrel(?:_\d+)?$/i',$b->usemodetag??'')&&isset($b->behavior->firerate))$active[]=$b->behavior;
  }
  if(!$active)return [];
  if(in_array('BOR_SG',$chain,true)&&($ui["ui_stat'uistat_dps_headline_relay'"]??null)==='visible'&&
     ($ui["ui_stat'uistat_dps_headline'"]??null)==='hidden'&&
     array_filter($active,fn($b)=>strtolower($b->damage->attribute??'')==="attribute'bor_sg_relay_damage'")){
   $v=$mode->values($r+['positionPreview'=>true]);
   $c=$v['trialMode']??$v;
   $a=$c['dps']['relayInputs']??null;
   return $a?['DPS'=>$expr('weapon_dps_estimate_relay',$a)]:[];
  }
  if(!in_array('BOR_HW',$chain,true)||!isset($ui["ui_stat'uistat_dps_estimate_heavy'"])||
     ($ui["ui_stat'uistat_damage_heavy'"]??null)!=='visible'||$values['usesHeatMagazine']||
     $values['cadence']['burstCount']!=1||$values['cadence']['showsCyclicRate']||
     isset($values["attribute'weapon_projectile_per_shot'"]))return [];
  foreach($active as $b)if(empty($b->lightbeam)||$b->lightbeam!==$active[0]->lightbeam||
    isset($b->projectilespershot)||strtolower($b->damage->attribute??'')!=="attribute'bor_hw_barrel_01_damage'")return [];
  foreach($r['aspects']as $a)foreach($a['value']->statmodifiers??[]as $mod)if(strtolower($mod->stattagname??'')==='damage')return [];
  $groups=[[],[]];$count=[];
  foreach($r['inputs']as $x){
   if(!(($x['useModeMask']??3)&1))continue;
   $key=strtolower($x['attribute']??'');
   if(in_array($key,["attribute'grenade_gadget_damage'","attribute'weapon_compare_projectiles_per_shot'","attribute'ordnance_damage_compare'"],true))return [];
   if($key==="attribute'weapon_projectile_per_shot'")$count[]=$x;
   if($key!=="attribute'weapon_damage'")continue;
   if($x['operation']!=='ScaleMultiply'||!is_finite($x['cookedValue']??NAN))return [];
   if(!$late||!str_starts_with($x['part'],'comp_'))$groups[(int)isset($x['useModeMask'])][]=$x['cookedValue'];
  }
  if(count($count)!==1||$count[0]['operation']!=='OverrideBaseValue'||$count[0]['cookedValue']!=1)return [];
  $base=(new Evaluator($f,$r['level']))->evaluate($active[0]->damage->attribute);
  $mag=$values["attribute'weapon_max_loaded_ammo'"]??null;$rate=$values['cadence']['rate']??null;
  if(!($base>0&&$mag>0&&floor($mag)==$mag&&$rate>0))return [];
  $scale=1;foreach([...$groups[0],...$groups[1]]as $x)$scale=f32($scale*f32($x));
  $hit=f32(f32($base)*$scale);
  $shot=$expr('weapon_damage_per_shot',["attribute'weapon_damage'"=>$hit,"attribute'weapon_compare_projectiles_per_shot'"=>1]);
  if(!($shot>0))return [];
  return ['Damage'=>$hit,'DPS'=>$expr('weapon_dps_estimate_heavy',["attribute'ordnance_damage_compare'"=>$shot,"attribute'weapon_max_loaded_ammo'"=>$mag,"attribute'weapon_compare_burst_fire_rate'"=>$rate])];
 }
}
