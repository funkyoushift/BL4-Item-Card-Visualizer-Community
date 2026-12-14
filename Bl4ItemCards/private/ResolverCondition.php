<?php
declare(strict_types=1);
final class ResolverCondition {
 static function test(?object $c,Formula $formula,array $effects,Closure $read):?bool{
  if(($c->type??null)==='ValueResolver'){
   if(($c->inlinestruct->structtype??null)!=="Asset'/Script/GbxEngine.GbxExpressionValueResolver'")return null;
   $x=Expression::run($c->inlinestruct->expression??null,$read,fn($addr)=>StatPoints::number($formula->lookup($addr)->value??null));
   return $x===null?null:$x!=0;
  }
  if(!isset($c->externalattribute)||count((array)$c)!==1)return null;
  $def=$formula->resolver($c->externalattribute);
  if(($def->structtype??null)!=="Asset'/Script/OakGame.GbxCondition_WeaponPartValue'"||($def->type??null)!=='Reload'||!is_numeric($def->value??null))return null;
  $result=null;
  foreach($effects["attribute'weapon_part_reload_value'"]??[] as $r){
   if($r['operation']!=='OverrideBaseValue'||$r['cookedValue']===null)return null;
   $test=$r['cookedValue']==(float)$def->value;
   if($result!==null&&$result!==$test)return null;
   $result=$test;
  }
  return $result;
 }
}
