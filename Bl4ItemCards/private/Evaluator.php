<?php
declare(strict_types=1);
require_once __DIR__.'/Expression.php';
require_once __DIR__.'/lib.php';
require_once __DIR__.'/Inventory.php';
final class Evaluator {
 private array $cache=[];
 public function __construct(private Formula $formula,private ?int $level){}
 private function scalar(mixed $v):?float{return is_string($v)&&is_numeric($v)&&is_finite((float)$v)?(float)$v:null;}
 private function table(object $a):?float{return $this->scalar($this->formula->lookup($a)->value??null);}
 private function parameter(mixed $p,array $chain):?float{
  if(!is_object($p))return null;
  $a=$p->datatablevalue??null;
  if(!empty($a->datatable)&&strtolower($a->datatable)!=="gbx_ue_data_table'none'"){
   if(!isset($a->rowname,$a->columnname)&&empty($a->rowname)&&empty($a->columnname)&&empty($p->attribute))return $this->scalar($p->constant??null);
   return !empty($p->attribute)?null:$this->formula->numeric($a,$this->formula->lookup($a));
  }
  if(empty($p->attribute))return $this->scalar($p->constant??null);
  if(property_exists($p,'constant'))return null;
  if(strtolower($p->attribute)==="attribute'inventory_experience_level'")return $this->level;
  return $this->evaluate($p->attribute,$chain);
 }
 public function evaluate(string $ref,array $chain=[],?Closure $dependency=null,?Closure $condition=null,?array &$operands=null):?float{
  $key=strtolower($ref);
  if(isset($chain[$key])||count($chain)>=32)return null;
  $chain[$key]=true;
  if(count($this->cache)>=512)$this->cache=[];
  if(!array_key_exists($key,$this->cache))$this->cache[$key]=$this->formula->resolver($ref);
  $r=$this->cache[$key];$type=$r->structtype??'';
  if(str_ends_with($type,".GbxConditionalAttributeValueResolver'")){
   if(!$dependency||!$condition||!is_array($r->conditionalvalues??null))return null;
   $p=$r->defaultvalue??null;
   foreach($r->conditionalvalues as $b){
    $ok=$condition($b->condition??null);if(!is_bool($ok))return null;
    if($ok){$p=$b->value??null;break;}
   }
   return isset($p->attribute)&&count((array)$p)===1?$dependency($p->attribute):$this->parameter($p,$chain);
  }
  if(str_ends_with($type,".GbxExpressionValueResolver'"))
   return Expression::run($r->expression??null,$dependency??fn($name)=>$this->evaluate($name,$chain),fn($a)=>$this->table($a));
  if(str_ends_with($type,".BalanceStateValueResolver'")&&($r->valuetoresolve??null)==='ExperienceLevel')return $this->level;
  if(preg_match("/\.(?:Gbx)?ConstantAttributeValueResolver'$/i",$type)){
   $p=$r->attributeinit??(object)[];
   if(array_diff(array_keys((array)$p),['constant','datatablevalue','postscale']))return null;
   $base=$this->parameter($p,$chain);$scale=property_exists($p,'postscale')?$this->scalar($p->postscale):1;
   return $base===null||$scale===null?null:$base*$scale;
  }
  if(str_ends_with($type,".GbxDataTableValueResolver'"))return $this->table($r->datatablevalue??(object)[]);
  if(!str_ends_with($type,".BalanceFormulaValueResolver'"))return null;
  $slots=['multiplier','level','power','scalar','offset'];
  if(array_diff(array_keys((array)$r),['structtype',...$slots]))return null;
  $v=[];
  foreach($slots as $slot){
   $p=$r->$slot??null;
   if($slot==='power'&&(is_int($p)||is_float($p)||is_string($p))&&preg_match('/^-?[0-9]+(?:[.][0-9]+)?$/D',(string)$p)&&is_finite((float)$p)){
    $operands[$slot]=(float)$p;$v[]=f32((float)$p);continue;
   }
   if(!property_exists($r,$slot)&&$slot!=='multiplier')$n=$slot==='offset'?0:1;
   elseif($dependency&&!empty($p->attribute)&&(empty($p->datatablevalue->datatable)||strtolower($p->datatablevalue->datatable)==="gbx_ue_data_table'none'"))$n=$dependency($p->attribute);
   else $n=$this->parameter($p,$chain);
   if($n===null)return null;$operands[$slot]=$n;$v[]=f32($n);
  }
  [$m,$growth,$power,$scale,$offset]=$v;
  $out=f32(f32(f32($m*f32($growth**$power))*$scale)+$offset);
  return is_finite($out)?$out:null;
 }
}


