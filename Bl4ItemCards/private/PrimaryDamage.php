<?php
declare(strict_types=1);
final class PrimaryDamage {
 private StatPoints $points;
 function __construct(PDO $db){$this->points=new StatPoints($db);}
 function resolve(array $r,object $mode,array $effects,bool $orderedTie=false,?bool &$mixedPoints=null,bool $alternateProjection=false):?float{
  $b=$mode->behavior;$ref=$b->damage->attribute??null;
  $numbered=preg_match('/^barrel_\d+$/i',$mode->usemodetag)&&str_ends_with($b->structtype??'',".WeaponBehaviorDef_FireProjectile'");
  if(!$ref||($mode->usemodetag!=='barrel'&&!$numbered&&!($alternateProjection&&preg_match('/^(?:barrel|Underbarrel_(?:Rockets|Rcokets|Taser|MirvGrenade))$/i',$mode->usemodetag??'')))||$r['level']===null)return null;
  $engine=new Evaluator($r['formula'],$r['level']);
  $base=$engine->evaluate($ref);
  if($base===null&&!empty($r['heavyTrial'])){
   $resolver=$r['formula']->resolver($ref);
   $a=$resolver->level->datatablevalue??null;
   $cell=($a->columnname??null)==='Damage_Scale'?$r['formula']->lookup($a):null;
   if(str_ends_with($resolver->structtype??'',".BalanceFormulaValueResolver'")&&!array_diff(array_keys((array)$resolver),['structtype','level','multiplier','power'])&&($cell->status??null)==='absent'&&str_ends_with($cell->rowStruct??'',"/Struct_AI_WeaponInit.Struct_AI_WeaponInit'")&&
      ($resolver->multiplier->attribute??null)==="attribute'weapon_damage_formula'"&&
      ($resolver->power->constant??null)==1&&!isset($resolver->scalar)&&!isset($resolver->offset))
    $base=$engine->evaluate($resolver->multiplier->attribute);
  }
  if($base===null)return null;
  $ops=[];
  foreach($effects["attribute'weapon_damage'"]??[] as $e){
   $op=$e['operation'];$ops[]=[$op,PrimaryMode::operand($e,$op==='ScaleMultiply'?1:null)];
  }
  $direct=stack($base,$ops,false);if($direct===null)return null;
  $mods=[];$scoped=0.0;
  $shared=false; $split=(str_ends_with($b->structtype??'',".WeaponBehaviorDef_OrderFireProjectile'")&&
    preg_match("/^attribute'tor_hw_barrel_/i",$ref)&&in_array('heavy_weapon_gadget',array_map(fn($d)=>strtolower($d->inv??''),$r['roots']),true))||$orderedTie||(!empty($b->lightbeam)&&preg_match("/^attribute'bor_hw_barrel_[0-9]+_/i",$ref))||preg_match("/^attribute'(?:(?:jak_sg|vla_sr)_barrel_|vla_(?:hw|sm)_barrel_\d+_)/i",$ref);
  foreach($r['aspects'] as $a){
   $v=$a['value'];if(!((int)($v->usemodebitmask??1)&1))continue;
   foreach(is_array($v->statmodifiers??null)?$v->statmodifiers:[] as $mod){
    if(strtolower($mod->stattagname??'')!=='damage')continue;
    $mods[]=$mod; if(!isset($v->usemodebitmask))$shared=true;
    if($split&&isset($v->usemodebitmask)){
     if(!is_numeric($mod->modifiervalue->constant??null))return null;
     $scoped+=(float)$mod->modifiervalue->constant;
    }
   }
  }
  if((!$shared||!in_array('weapon_sr',array_map(fn($d)=>strtolower($d->inv??''),$r['roots']),true))&&!$orderedTie&&preg_match("/^attribute'vla_sr_barrel_/i",$ref))$scoped=0.0;
  if(!$shared&&!$orderedTie&&preg_match("/^attribute'(?:vla_(?:sm|hw)|bor_hw|tor_hw)_barrel_/i",$ref))$scoped=0.0;
  $factor=StatPoints::sniperFactor($r,$mode);
  if($orderedTie||preg_match("/^attribute'vla_hw_barrel_/i",$ref))foreach($r['aspects'] as $a){
   $v=$a['value'];
   if(isset($v->behavior,$v->usemodetag))$factor=max($factor,StatPoints::sniperFactor($r,$v));
  }
  $mixedPoints=$shared&&$scoped>0&&preg_match("/^attribute'vla_hw_barrel_[0-9]+_/i",$ref)&&
    array_sum(array_map(fn($mod)=>(float)($mod->modifiervalue->constant??0),$mods))>$scoped;
  return $this->points->apply($direct,$r,$mods,'damage','Damage',1,$factor,$scoped);
 }
 static function text(array $r,array $values):string{
  $x=self::displayValue($r,$values);$p=$values["attribute'weapon_projectile_per_shot'"]??null;
  return $x===null?"Unresolved":number_format($x).($p>1?" × ".number_format($p):"");
 }
 static function displayValue(array $r,array $values):?float{
  $m=$r['model'];$x=$values["attribute'weapon_damage'"]??null;
  if($x===null||$x<0||!is_finite($x)||$m['inventory']['unresolved']||$m['composition']['unresolved']||
     array_filter($m['parts'],fn($p)=>count($p['candidates'])!==1)||array_filter($r['aspects'],fn($a)=>$a['unresolved']))return null;
  if(!($values["attribute'weapon_projectile_per_shot'"]>0||$values['orderSingleDisplay'])||$values['ambiguousProjectileEffects'])return null;
  return $x;
 }
}
