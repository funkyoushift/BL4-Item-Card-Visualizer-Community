<?php
declare(strict_types=1);
require_once __DIR__.'/StatPoints.php';
require_once __DIR__.'/Expression.php';
final class Accuracy {
 private StatPoints $points;
 private array $schemas=[];
 function __construct(PDO $db){
  $this->points=new StatPoints($db);
  foreach($db->query("SELECT name,payload FROM struct_defaults WHERE name IN ('Struct_WeaponAcc','Struct_Weapon_Barrel_Init','Struct_Gadget_HW_Barrel_Init')") as $row)
   $this->schemas[$row['name']]=json_decode($row['payload']);
 }
 static function text(?float $x):string{return $x===null?'Unresolved':number_format(floor($x+0.5)).'%';}
 private static function single(array $effects,string $key):?array{
  $rows=$effects["attribute'".$key."'"]??[];
  return count($rows)===1&&$rows[0]['operation']==='OverrideBaseValue'?$rows[0]:null;
 }
 private function impulseDefault(object $cell,string $col,?string &$source):?float{
  if($cell->status!=='absent'||!$col)return null;
  foreach(['Struct_Weapon_Barrel_Init','Struct_Gadget_HW_Barrel_Init'] as $name){
   $s=$this->schemas[$name]??null;
   if(!$s||strcasecmp($cell->rowStruct??'',"Asset'".$s->package.'.'.$s->struct."'"))continue;
   $matches=[];
   foreach($s->fields as $field){
    $key=strtolower($field->name);
    if($key===$col||($col==='accimpulse_value'&&preg_replace('/_\d+_[a-f0-9]{32}$/','',$key)===$col))$matches[]=$field;
   }
   if(count($matches)!==1||$matches[0]->type!=='DoubleProperty'||!is_numeric($matches[0]->default??null))return null;
   $source=$name;return (float)$matches[0]->default;
  }
  return null;
 }
 function value(array $r,array $effects,?object $mode,int $count,?bool &$unchanged=null,bool $trial=false,bool $project=false):?float{
  if(!$mode)return null;
  $b=$mode->behavior;$f=$r['formula'];$mods=$sways=[];$default=null;
  $heavyColumn=null;$omittedImpulse=false;
  if($trial){
   $leaf=$r['roots'][array_key_last($r['roots'])]??null;
   if(str_ends_with($b->structtype??'',".WeaponBehaviorDef_FireProjectile'")&&
      preg_match("/^inv_stat'(borg|maliwan|torgue|vladof)_heavy_weapon'$/i",$leaf->stats??'',$profile)){
    $heavyColumn=$profile[1];
    $omittedImpulse=!isset($b->accuracyimpulse)&&empty($effects["attribute'weapon_accuracy_impulse'"]);
   }
  }
  $beam=($project||$count===1)&&str_ends_with($b->structtype??'',".WeaponBehaviorDef_FireBeam'")&&!empty($b->lightbeam);
  foreach(['spread','accuracyimpulse'] as $k){
   $op=$b->$k??null;$a=$op->datatablevalue??null;
   if(empty($a->datatable)||$a->datatable!==($b->spread->datatablevalue->datatable??null)||empty($a->columnname)||!empty($a->rowname)||!empty($op->attribute)||isset($op->constant))$beam=false;
  }
  
  foreach($r['aspects'] as $entry){
   $v=$entry['value'];if(!((int)($v->usemodebitmask??1)&1))continue;
   if(($v->behavior->structtype??null)==="Asset'/Script/GbxWeapon.WeaponBehaviorDef_Sway'")$sways[]=$v->behavior;
   foreach($v->statmodifiers??[] as $mod)$mods[]=$mod;
  }
  $table=fn($a)=>StatPoints::number($f->lookup($a)->value??null);
  $attrs=[];$factor=$trial&&$heavyColumn===null?2.6:StatPoints::sniperFactor($r,$mode);
  foreach(['spread'=>'weapon_spread','accuracyimpulse'=>'weapon_accuracy_impulse','sway'=>'weapon_sway'] as $k=>$attr){
   $weight=self::single($effects,$attr.'_ui_weight')['cookedValue']??null;
   $limit=self::single($effects,$attr.'_max_to_normalize');$max=$limit['cookedValue']??null;
   if($k==='sway'){
    if(count($sways)!==1)return null;
    $dims=["attribute'weapon_sway_x_scale'"=>StatPoints::number($sways[0]->widthscale??null),
     "attribute'weapon_sway_y_scale'"=>StatPoints::number($sways[0]->heightscale??null)];
    $value=Expression::run($f->resolver("attribute'weapon_sway_ui_value'")->expression??null,fn($ref)=>$dims[strtolower($ref)]??null,$table);
    if(($limit['tableCell']??null)==='absent'&&strtolower($limit['proposed']->datatable??'')==="gbx_ue_data_table'weapon_acc_uistat_init'"){
     foreach($this->schemas['Struct_WeaponAcc']->fields??[] as $field)
      if($field->name===($limit['proposed']->columnname??null)){$max??=$field->default??null;break;}
    }
    // The normalized denominator retains sway. The comparison numerator omits sway loss.
    $attrs[$attr.'_ui_value']=0.0;
   }else{
    $op=$b->$k??null;$a=$op->datatablevalue??null;
    if(!empty($op->attribute)&&strtolower($op->attribute)!=="attribute'none'")return null;
    $value=!empty($a->datatable)&&strtolower($a->datatable)!=="gbx_ue_data_table'none'"&&!empty($a->rowname)?$table($a):StatPoints::number($op->constant??null);
    if($value===null&&$a&&$k==='accuracyimpulse'&&empty($op->attribute))$value=$this->impulseDefault($f->lookup($a),strtolower($a->columnname??''),$default);
    if($value===null&&$beam)$value=0.0;
    if($value===null&&$k==='accuracyimpulse'&&$omittedImpulse)$value=0.0;
    if($value===null)return null;
    $base=$value;$product=1.0;
    foreach($effects["attribute'".$attr."'"]??[] as $e){
     $n=PrimaryMode::operand($e,1);
     if($e['operation']!=='ScaleMultiply'||$n===null)return null;
     if($heavyColumn!==null)$product=f32($product*f32($n));else $value*=$n;
    }
    if($k==='spread')$spread=$value;else $impulseBefore=abs($value);
    $row=$k==='spread'?'Spread':'Accuracy_Impulse';
    if($heavyColumn!==null){
     $pointMultiplier=$this->points->apply(1.0,$r,$mods,'accuracy',$row,-1,pointTotal:$total,heavyAccuracyColumn:$heavyColumn);
     if($pointMultiplier===null||(!$total&&!$omittedImpulse))return null;
     $value=abs(f32(f32($product*$pointMultiplier)*f32($base)));
    }else{
     $value=$this->points->apply($k==='spread'?$value:abs($value),$r,$mods,'accuracy',$row,-1,$factor,pointTotal:$total);
     if($trial&&!$total)return null;
    }
    if($k==='spread')$adjusted=$value;else $unchanged=$adjusted==$spread&&$value==$impulseBefore;
    $attrs[$attr.($k==='spread'?'':'_abs')]=$value;
   }
   if($value===null||$weight===null||!($max>0))return null;
   $attrs[$attr.'_normalized']=max($value,$max);$attrs[$attr.'_ui_weight']=$weight;
  }
  if($project&&!$beam&&!($default==='Struct_Gadget_HW_Barrel_Init'&&$spread>0&&$adjusted==0))return null;
  if(!$project&&!$trial&&$default==='Struct_Gadget_HW_Barrel_Init'&&$spread>0&&$adjusted==0)return null;
  $ratio=Expression::run($f->resolver("attribute'weapon_accuracy_ui_compare'")->expression??null,
    fn($ref)=>$attrs[substr(strtolower($ref),10,-1)]??null,$table,$heavyColumn!==null);
  return $ratio===null?null:$ratio*100;
 }
}
