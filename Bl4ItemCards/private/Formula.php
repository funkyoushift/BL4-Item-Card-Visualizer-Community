<?php
declare(strict_types=1);
final class Formula {
 private PDOStatement $attr,$table,$row;
 private object $defaults;
 public function __construct(PDO $db){
  $this->attr=$db->prepare('SELECT DISTINCT payload,parent FROM formula_attributes WHERE ref=?');
  $this->table=$db->prepare('SELECT DISTINCT variant,struct FROM formula_tables WHERE ref=?');
  $this->row=$db->prepare('SELECT fields FROM formula_rows WHERE variant=? AND name=? LIMIT 2');
  $this->defaults=json_decode($db->query("SELECT payload FROM struct_defaults WHERE name='Struct_Weapon_Barrel_Init'")->fetchColumn());
 }
 public function resolver(string $ref,array $seen=[]):?object{
  $key=strtolower($ref);$this->attr->execute([$key]);
  $rows=$this->attr->fetchAll(PDO::FETCH_NUM);
  if(count(array_unique(array_column($rows,0)))!==1)return null;
  $v=json_decode($rows[0][0]);if(isset($v->structtype))return $v;
  if(count($rows)!==1||isset($seen[$key])||count($seen)>=32)return null;
  $seen[$key]=true;$parent=$this->resolver($rows[0][1],$seen);$type=$parent->structtype??'';
  if(isset($v->attributeinit)&&preg_match("/\.(?:Gbx)?ConstantAttributeValueResolver'$/i",$type)&&!isset($parent->attributeinit)&&count((array)$v)===1)
   return (object)['structtype'=>$type,'attributeinit'=>$v->attributeinit];
  return isset($v->expression)&&str_ends_with($type,".GbxExpressionValueResolver'")?(object)['structtype'=>$type,'expression'=>$v->expression]:null;
 }
 private function clean(string $s):string{return preg_replace('/_\d+_[0-9a-f]{32}$/','',strtolower($s));}
 public function lookup(object $a):object{
  if(($a->datatable??'')===''||($a->rowname??'')==='')return (object)['status'=>'incomplete address'];
  $this->table->execute([strtolower($a->datatable)]);$tables=$this->table->fetchAll(PDO::FETCH_NUM);
  if(count($tables)!==1)return (object)['status'=>$tables?'ambiguous table':'missing table'];
  [$variant,$struct]=$tables[0];$this->row->execute([$variant,strtolower($a->rowname)]);$rows=$this->row->fetchAll(PDO::FETCH_COLUMN);
  if(count($rows)!==1)return (object)['status'=>$rows?'ambiguous row':'missing row'];
  $skill=stripos($struct??'',"/Struct_SkillBalance.Struct_SkillBalance'")!==false;
  $norm=fn($k)=>$skill?preg_replace('/\s+/','',$this->clean($k)):$this->clean($k);
  $key=strtolower($a->columnname??'none');$exact=$fallback=[];
  foreach(json_decode($rows[0]) as $column=>$value){
   $pair=(object)['status'=>'found','column'=>(string)$column,'value'=>$value];
   if(strtolower((string)$column)===$key)$exact[]=$pair;
   elseif($norm((string)$column)===$norm($key))$fallback[]=$pair;
  }
  $matches=$exact?:$fallback;
  if(!$matches)return (object)(['status'=>'absent']+($struct===null?[]:['rowStruct'=>$struct]));
  return count($matches)===1?$matches[0]:(object)['status'=>'ambiguous column'];
 }
 public function numeric(object $a,object $cell):?float{
  $b=$this->defaults;$key=$a->columnname??'';
  if($cell->status!=='absent'||strcasecmp($cell->rowStruct??'',"asset'".$b->package.'.'.$b->struct."'")!==0){
   $v=$cell->value??null;return is_string($v)&&is_numeric($v)&&is_finite((float)$v)?(float)$v:null;
  }
  if($this->clean($key)!=='damage_scale')return null;
  $fields=array_values(array_filter($b->fields,fn($f)=>$this->clean($f->name)==='damage_scale'&&(strtolower($key)==='damage_scale'||strcasecmp($key,$f->name)===0)));
  if(count($fields)!==1||$fields[0]->type!=='DoubleProperty')return null;
  $v=$fields[0]->default??null;return is_int($v)||is_float($v)?$v:null;
 }
}
