<?php
declare(strict_types=1);
final class Repkit {
 private array $defaults=[];
 function __construct(PDO $db){
  foreach($db->query("SELECT payload FROM struct_defaults WHERE name IN ('Struct_RepKit_BaseData','Struct_RepKit_Augment','Struct_RepKit_Manufacturer')") as $row){
   $s=json_decode($row['payload']);$this->defaults[strtolower("Asset'".$s->package.'.'.$s->struct."'")]=$s;
  }
 }
 private function operand(array $r,Formula $f,bool $fraction=false,bool $base=false):?float{
  if($r['cookedValue']!==null)return $r['cookedValue'];
  if($r['baseCandidate']!==null){
   $scale=$r['postScale']??1;return is_numeric($scale)?$r['baseCandidate']*(float)$scale:null;
  }
  if($base||$r['tableCell']!=='absent'||!$r['proposed'])return null;
  $a=$r['proposed'];$struct=$this->defaults[strtolower($f->lookup($a)->rowStruct??'')]??null;
  if(!$struct||($struct->struct==='Struct_RepKit_Manufacturer')!==$fraction)return null;
  $key=strtolower($a->columnname??'');
  if($fraction&&!in_array($key,['health_instant','health_overtime'],true))return null;
  foreach($struct->fields as $field){
   $name=strtolower($field->name);
   if($fraction)$name=preg_replace('/_\d+_[a-f0-9]{32}$/','',$name);
   if($name===$key)return is_int($field->default??null)||is_float($field->default??null)?$field->default:null;
  }
  return null;
 }
 private function scaled(array $rows,Formula $f,string $op):?float{
  $scale=1.0;$plus=$minus=0.0;$base=null;
  foreach($rows as $r){
   $type=$r['operation'];
   if($type===$op){
    if($base!==null)return null;
    $base=$this->operand($r,$f,false,true);if($base===null)return null;
    continue;
   }
   if(!in_array($type,[null,'ScaleMultiply','ScaleAdd'],true))return null;
   $v=$this->operand($r,$f);if($v===null)return null;
   if($type==='ScaleMultiply')$scale=f32($scale*f32($v));
   elseif($v<0)$minus-=$v;else $plus+=$v;
  }
  if($base===null)return null;
  $v=f32($base*f32($scale*(1+$plus)/(1+$minus)));
  return is_finite($v)&&$v>=0?$v:null;
 }
 private function suppressed(array $aspects):bool{
  $matches=0;
  foreach($aspects as $a){
   $rows=$a['value']->attributeeffects??null;
   if(!is_array($rows))continue;
   $scale=$instant=$over=false;
   foreach($rows as $row){
    $k=strtolower($row->attributetomodify??'');$op=$row->modifiertype??null;
    if($k==="attribute'repair_kit_health'"){
     if(!in_array($op,[null,'ScaleMultiply','PreAdd','ScaleAdd'],true))return false;
     if($op==='ScaleMultiply'&&!property_exists($row,'modifiervalue'))$scale=true;
    }
    if($op!=='OverrideBaseValue')continue;
    if($k==="attribute'repair_kit_health_over_time_pct'"&&!property_exists($row,'modifiervalue'))$over=true;
    $v=$row->modifiervalue??null;
    if($k==="attribute'repair_kit_health_instant_pct'"&&($v->constant??null)==1&&count((array)$v)===1)$instant=true;
   }
   if(!$a['unresolved']&&$instant&&$over&&$scale)$matches++;
  }
  return $matches===1;
 }
 public function values(array $resolved,array $effects):array{
  $f=$resolved['formula'];$out=[];
  foreach(['health_instant_pct','health_over_time_pct','duration','cooldown','health'] as $field){
   $k="attribute'repair_kit_".$field."'";$rows=$effects[$k]??[];
   if(str_ends_with($field,'_pct')){
    if(count($rows)!==1||$rows[0]['operation']!=='OverrideBaseValue')continue;
    $v=$this->operand($rows[0],$f,true);if($v===null||$v<0||$v>1)continue;
   }else $v=$this->scaled($rows,$f,$field==='health'?'PreAdd':'OverrideBaseValue');
   if($v!==null)$out[$k]=$v;
  }
  $health="attribute'repair_kit_health'";$total="attribute'calc_ui_repair_kit_health_total'";
  if($this->suppressed($resolved['aspects'])){
   unset($out[$health]);$out[$total]=$out["attribute'repair_kit_health_instant_value'"]=$out["attribute'repair_kit_health_over_time_value'"]=0.0;
  }elseif(isset($out[$health],$out["attribute'repair_kit_health_instant_pct'"],$out["attribute'repair_kit_health_over_time_pct'"])){
   $out[$total]=$out[$health]*($out["attribute'repair_kit_health_instant_pct'"]+$out["attribute'repair_kit_health_over_time_pct'"]);
  }
  return $out;
 }
}
