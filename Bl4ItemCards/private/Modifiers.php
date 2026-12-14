<?php
declare(strict_types=1);
require_once __DIR__.'/Evaluator.php';
final class Modifiers {
 private PDOStatement $defs,$templates,$implicit;
 private Formula $formula;
 function __construct(private Inventory $inventory,PDO $db){
  $this->defs=$db->prepare('SELECT payload FROM part_data WHERE id=?');
  $this->templates=$db->prepare('SELECT DISTINCT payload FROM templates WHERE name=? LIMIT 2');
  $this->implicit=$db->prepare('SELECT id FROM implicit_parts WHERE name=? ORDER BY id DESC LIMIT 1');
  $this->formula=$inventory->formulas();
 }
 private function merge(mixed $base,mixed $override):mixed{
  if(!is_object($override))return $override;
  $copy=(object)(array)$base;
  foreach($override as $k=>$v)if($k!=='parent')$copy->$k=$this->merge($base->$k??null,$v);
  return $copy;
 }
 private function expand(object $aspect,array &$missing,array $seen=[]):object{
  $key=strtolower($aspect->parent??'');$base=null;
  if($key!==''&&$key!=="inv_aspect'none'"){
   if(isset($seen[$key]))$missing[]='Cycle: '.$key;
   else{
    $seen[$key]=true;$this->templates->execute([$key]);$rows=$this->templates->fetchAll(PDO::FETCH_COLUMN);
    if(count($rows)!==1)$missing[]=$key;
    else $base=$this->expand(json_decode($rows[0]),$missing,$seen);
   }
  }
  return $this->merge($base,$aspect);
 }
 private function definition(int $id):object{
  $this->defs->execute([$id]);return json_decode($this->defs->fetchColumn(),false,512,JSON_THROW_ON_ERROR);
 }
 private function addImplicit(array &$selected):void{
  $tags=[];$group=null;
  foreach($selected as $part){
   if(!empty($part->stat_group1))return;
   foreach([...($part->addtags??[]),...($part->basetags??[])] as $tag)foreach($tag as $name=>$_)$tags[strtolower($name)]=true;
   if(isset($part->inv_comp))foreach($part->parttypeselectionrules->pairs??[] as $rule)
    if(($rule->key??null)==='stat_group1'){$group=$rule->value;break;}
  }
  if(count($group->parts??[])!==1)return;
  $this->implicit->execute([strtolower($group->parts[0]->part??'')]);$id=$this->implicit->fetchColumn();
  if(!$id)return;
  $part=$this->definition($id);$requires=false;
  foreach($part->dependencytags??[] as $tag)foreach($tag as $k=>$_){
   if(!isset($tags[strtolower($k)]))return;$requires=true;
  }
  if($requires)$selected[]=$part;
 }
 public function resolve(string $decoded,bool $firstParent=false):array{
  if(!preg_match('/^[^,]+,\s*\d+,\s*\d+,\s*(\d+)\s*\|/',$decoded,$h))throw new InvalidArgumentException();
  $kind=(int)explode(',',$decoded)[2];
  // A kind-2 first block without a level block retains its original payload.
  $level=$kind===1?(int)$h[1]:($kind===2&&str_starts_with(ltrim(substr($decoded,strlen($h[0]))),'|')?1:null);
  if($kind===6&&preg_match('/^\s*2\s*,\s*\d+\s*\|\s*\|/',substr($decoded,strlen($h[0]))))$level=1;
  $engine=new Evaluator($this->formula,$level);$model=$this->inventory->resolve($decoded,$ids,$identityPaths);
  $cache=[];$groups=[];

  $identityParents=[];
  foreach($identityPaths as $path)$identityParents[]=$path===null?null:array_map(fn($id)=>$this->definition($id),$path);
  foreach($ids as $group){
   $list=[];foreach($group as $id)$list[]=$cache[$id]??=$this->definition($id);$groups[]=$list;
  }
  [$roots,$parents,$parts]=$groups;
  if($firstParent)$parents=$identityParents[0];
  if(!$model['inventory']['unresolved']&&!$model['composition']['unresolved'])
   foreach($roots as $r)if(strtolower($r->inv??'')==='classmod'){$this->addImplicit($parts);break;}
  $inputs=[];$aspects=[];
  foreach([...$roots,...$parents,...$parts] as $origin=>$def)foreach($def->aspects??[] as $raw){
   $missing=[];$a=$this->expand($raw,$missing);$part=((array)$def)[array_key_first((array)$def)];
   $aspects[]=['part'=>$part,'value'=>$a,'unresolved'=>$missing,'origin'=>$origin];
   foreach([$a,...(is_array($a->usemodeattributeeffects??null)?$a->usemodeattributeeffects:[])] as $group)
    foreach((is_array($group->attributeeffects??null)?$group->attributeeffects:[]) as $e)$inputs[]=$this->input($part,$a,$group,$e,$engine,$missing)+['origin'=>$origin];
  }
  $type=trim(explode(",",$decoded)[0]);$formula=$this->formula;$result=compact("identityParents","aspects","inputs","model","roots","parents","parts","type","formula","level");
  // Keep the projection out of normal composition and cooldown resolution.
  if(!$firstParent&&$level&&count($identityParents)>=3&&count($identityParents)<=7&&
     isset($parts[0]->inv_comp)&&!in_array(null,$identityParents,true)&&!$model['inventory']['unresolved']&&
     in_array('grenade_gadget',array_column($model['inventory']['chain'],'key'),true)&&
     !array_filter($model['parts'],fn($p)=>count($p['candidates'])!==1)){
    foreach($identityParents as $chain)foreach($chain as $def)foreach($def->aspects??[] as $raw){
     $missing=[];$a=$this->expand($raw,$missing);
     if($missing||str_contains($a->structtype??'','GrenadeBehaviorAspect'))return $result;
    }
    $trial=$this->resolve($decoded,true);
    if(!array_filter($trial['aspects'],fn($a)=>$a['unresolved']||str_contains($a['value']->structtype??'','GrenadeBehaviorAspect')))
     $result['firstGrenadeParent']=$trial;
  }
  return $result;
 }
 private function input(mixed $part,object $a,object $group,object $e,Evaluator $engine,array $missing):array{
  $v=$e->modifiervalue??(object)[];$p=$v->datatablevalue??null;
  $template=$a->attributeeffecttemplate->modifiervalue->datatablevalue??null;
  $enabled=in_array($a->battributeeffecttemplateset??null,[true,'true'],true);
  $none="gbx_ue_data_table'none'";$source=$v->attribute??null;
  $literal=strtolower($p->datatable??'')===$none&&empty($p->columnname)&&isset($v->constant)&&!$source;
  if($p&&$enabled&&$template&&!$literal)$p=(object)array_merge((array)$p,(array)$template);
  $table=strtolower($p->datatable??'');$value=$status=$base=null;
  if(!$table||empty($p->columnname)||$table===$none){
   if((!$source||strtolower($source)==="attribute'none'")&&is_string($v->constant??null)&&is_numeric($v->constant)&&is_finite((float)$v->constant))$value=(float)$v->constant;
  }
  if($value===null&&$table&&$table!==$none){
   $cell=$this->formula->lookup($p);
   if($cell->status==='found'&&is_string($cell->value)&&is_numeric($cell->value)&&is_finite((float)$cell->value))$value=(float)$cell->value;
   else $status=$cell->status==='found'?'non-scalar cell':$cell->status;
  }
  if($value===null&&$source&&strtolower($source)!=="attribute'none'")$base=$engine->evaluate($source,[],null,null,$operands);
  $turret=($a->structtype??'')==="Asset'/Script/OakGame.TurretWeaponAttributeEffectAspect'"&&
    strtolower($e->attributetomodify??'')==="attribute'weapon_projectile_per_shot'";
  return ($turret?['turretProjectile'=>true]:[])+['part'=>$part,'attribute'=>$e->attributetomodify??null,'operation'=>$e->modifiertype??null,'sourceAttribute'=>$source,
   'proposed'=>$p,'postScale'=>$v->postscale??null,'useModeMask'=>isset($group->usemodebitmask)?(int)$group->usemodebitmask:null,
   'cookedValue'=>$value,'tableCell'=>$status,'baseCandidate'=>$base,'unresolvedParents'=>$missing,'operands'=>$operands??null,'explicit'=>$v->datatablevalue??null,'templateChanged'=>$enabled&&$template&&($v->datatablevalue->rowname??null)!==($p->rowname??null)];
 }
}



