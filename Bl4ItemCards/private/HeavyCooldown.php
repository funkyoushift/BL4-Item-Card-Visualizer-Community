<?php
declare(strict_types=1);
require_once __DIR__.'/StatPoints.php';
final class HeavyCooldown {
 private StatPoints $points;
 private array $schemas=[];
 function __construct(PDO $db){
  $this->points=new StatPoints($db);
  foreach($db->query("SELECT name,payload FROM struct_defaults WHERE name IN ('Struct_Gadget_HW_Barrel_Init','Struct_Gadget_HW_Rarity')") as $row)
   $this->schemas[$row['name']]=json_decode($row['payload']);
 }
 private function operand(array $input,Formula $formula,bool $base):?float{
  $address=$input['proposed']??null;
  $schema=$this->schemas[$base?'Struct_Gadget_HW_Barrel_Init':'Struct_Gadget_HW_Rarity']??null;
  if($input['tableCell']==='absent'&&$schema&&is_object($address)){
   $cell=$formula->lookup($address);
   if($cell->status==='absent'&&!strcasecmp($cell->rowStruct??'',"Asset'".$schema->package.'.'.$schema->struct."'")){
    foreach($schema->fields as $field)if(!strcasecmp($field->name,$address->columnname??'')){
     if(is_float($field->default)||is_int($field->default))return $field->default;
     break;
    }
   }
  }
  return $base?$input['cookedValue']:PrimaryMode::operand($input);
 }
 function value(array $r,array $inputs):?float{
  $base=null;$conflict=false;$scales=[];$mods=[];
  foreach($inputs as $x){
   $override=$x['operation']==='OverrideBaseValue';
   if(!$override&&$x['operation']!=='ScaleMultiply')return null;
   $v=$this->operand($x,$r['formula'],$override);
   if($v===null||!is_finite($v))return null;
   if(!$override)$scales[]=$v;
   elseif($base!==null&&$base!==$v)$conflict=true;
   else $base=$v;
  }
  if($base===null)return null;
  foreach($scales as $scale)$base*=$scale;
  foreach($r['aspects'] as $a){
   $v=$a['value'];
   if(((int)($v->usemodebitmask??1)&1))foreach($v->statmodifiers??[] as $mod)$mods[]=$mod;
  }
  if($conflict){
   if(!is_finite($base))return null;
   return $this->points->apply(1.0,$r,$mods,'cooldown_reduction','Cooldown_Reduction',-1)===0.0?0.0:null;
  }
  return $this->points->apply($base,$r,$mods,'cooldown_reduction','Cooldown_Reduction',-1);
 }
}
