<?php
declare(strict_types=1);
final class ContextTrial {
 private const PRIORITY=['Default'=>0,'Low'=>1,'Medium'=>2,'High'=>3,'Ultra'=>4,'Legendary'=>5];
 private TertiaryStats $tertiary;
 private HeavyCooldown $cooldown;
 private Dps $dps; private Cadence $cadence; private Accuracy $accuracy; private Reload $reload; private PrimaryDamage $damage; private object $barrel; private Magazine $magazine;
 function __construct(PDO $db){require_once __DIR__.'/TertiaryStats.php';$this->tertiary=new TertiaryStats($db);require_once __DIR__.'/HeavyCooldown.php';$this->cooldown=new HeavyCooldown($db);
  require_once __DIR__."/Dps.php";$this->dps=new Dps($db);require_once __DIR__."/Cadence.php";$this->cadence=new Cadence($db);require_once __DIR__."/Accuracy.php";$this->accuracy=new Accuracy($db);require_once __DIR__."/Reload.php";$this->reload=new Reload($db);require_once __DIR__."/Magazine.php";require_once __DIR__."/PrimaryDamage.php";$this->damage=new PrimaryDamage($db);$this->magazine=new Magazine($db);$this->barrel=json_decode($db->query("SELECT payload FROM struct_defaults WHERE name='Struct_Weapon_Barrel_Init'")->fetchColumn());
 }
 public function singlePrimary(array $aspects):bool{return count($this->select($aspects)[0])===1;}
 public function alternateElementDamage(array $r,object $selected,array $effects):?float{
  return $this->damage->resolve($r,$selected,$effects);
 }
 public function elementContext(array $r):array{
  [$modes,$count]=$this->select($r['aspects']);
  $mode=count($modes)===1?$modes[0]:null;$part=null;
  if($mode)foreach($r['aspects'] as $a)if($a['value']===$mode){$part=$a['part'];break;}
  return [$mode,$part,$count];
 }
 private function select(array $aspects):array{
  $best=-1;$candidates=$parts=[];$modes=[];$count=0;$unique=[];
  foreach($aspects as $a){
   $v=$a['value'];
   if(!((int)($v->usemodebitmask??1)&1)||in_array($v->bremovefromusemodes??false,[true,'true'],true)||
     !preg_match('/^barrel(?:_\d+)?$/i',$v->usemodetag??'')||empty($v->behavior->firerate))continue;
   $candidates[]=$a;$count++;$unique[json_encode($v->behavior)]=true;$priority=self::PRIORITY[$v->selectionpriority??'Default']??null;
   if($priority===null)return [[],0,0,null,[]];
   if($priority>$best){$best=$priority;$modes=[];}
   if($priority===$best){
    $id=json_encode([$v->usemodetag,$v->behavior]);
    $modes[$id]=$v;$parts[$id]=strtolower($a['part']);
   }
  }
  $first=$candidates[0]??null;$ordered=null;
  if(count($modes)>1&&$best===0&&$first['value']->usemodetag==='barrel'&&count(array_unique($parts))===count($modes)){
   $seen=0;$ok=true;
   foreach($candidates as $a){
    if(!preg_match('/^part_barrel_/i',$a['part'])||$a['value']->behavior->structtype!=="Asset'/Script/OakGame.WeaponBehaviorDef_FireProjectile'")$ok=false;
    if(!strcasecmp($a['part'],$first['part']))$seen++;
   }
   if($ok&&$seen===1&&in_array(strtolower($first['part']),$parts,true))$ordered=$first;
  }
  return [array_values($modes),$count,count($unique),$ordered,$candidates];
 }
 public static function operand(array $r,?float $default=null):?float{
  if($r['cookedValue']!==null)return $r['cookedValue'];
  if($r['baseCandidate']!==null){
   $s=$r['postScale']??1;
   return is_numeric($s)?$r['baseCandidate']*(float)$s:null;
  }
  return $r['tableCell']==='absent'?$default:null;
 }
 private static function apply(?float $base,array $effects,bool $cost):?float{
  if($base===null)return null;$add=0.0;$scales=[];
  foreach($effects as $e){
   if($cost&&$e['operation']==='OverrideBaseValue')continue;
   if($e['operation']==='PreAdd'){
    $x=self::operand($e,$cost?0:null);if($x===null)return null;$add+=$x;
   }elseif($e['operation']==='ScaleMultiply'){
    $x=self::operand($e,1);if($x===null)return null;$scales[]=$x;
   }else return null;
  }
  $result=$base+$add;foreach($scales as $v)$result*=$v;
  return is_finite($result)?$result:null;
 }
 private static function scalar(mixed $v):?float{return is_string($v)&&is_numeric($v)&&is_finite((float)$v)?(float)$v:null;}
 private function cost(array $modes,array $rows,Formula $f,bool &$explicit):?float{
  $overrides=[];$costs=[];
  foreach($rows as $r)if($r['operation']==='OverrideBaseValue'&&$r['tableCell']!=='absent'){
   $v=self::operand($r);if(!in_array($v,$overrides,true))$overrides[]=$v;
  }
  foreach($modes as $b)if(property_exists($b,'shotammocost')){
   $x=$b->shotammocost;$v=self::scalar(isset($x->datatablevalue)?$f->lookup($x->datatablevalue)->value??null:$x);
   if(!in_array($v,$costs,true))$costs[]=$v;
  }
  $explicit=count($overrides)===1||count($costs)===1;
  $base=count($overrides)===1?$overrides[0]:(!$overrides&&count($costs)<=1?($costs?$costs[0]:1):null);
  return self::apply($base,$rows,true);
 }
 private function projectiles(object $b,int $count,array $rows,Formula $f,bool $heavy):?float{
  $o=$b->projectilespershot??null;$a=$o->datatablevalue??null;$base=null;
  if($a&&(!empty($a->rowname)||!empty($a->columnname)||!isset($o->constant))){
   $cell=$f->lookup($a);$base=self::scalar($cell->value??null);
   $s=$this->barrel;
   if($cell->status==='absent'&&strcasecmp($cell->rowStruct??'',"asset'".$s->package.'.'.$s->struct."'")===0)
    foreach($s->fields as $field)if(preg_match('/^projectilespershot_value_/i',$field->name)){$base=$field->default??null;break;}
  }elseif($o)$base=self::scalar($o->constant??null);
  else{
   $type=$b->structtype??'';
   $order=$heavy&&!$rows&&str_ends_with($type,".WeaponBehaviorDef_OrderFireProjectile'")&&($b->automaticburstcount??null)==1&&
    ((isset($b->loadedshotsadditionalprojectiles->constant)&&$b->loadedshotsadditionalprojectiles->constant==0)||
    (!isset($b->loadedshotsadditionalprojectiles)&&in_array($b->bburstcountoverridesadditionalprojectiles??null,[false,'false'],true)));
   if(($count===1&&!$rows&&str_ends_with($type,".WeaponBehaviorDef_FireBeam'")&&!empty($b->lightbeam))||
    (!empty($b->lightprojectile)&&($order||str_ends_with($type,".WeaponBehaviorDef_FireProjectile'"))))$base=1;
  }
  return self::apply($base,$rows,false);
 }
 function namingVariants(array $r):array{
  [$selected]=$this->select($r['aspects']);
  if(count($selected)<2)return [];
  $effects=[];$out=[];
  foreach($r['inputs'] as $row)if(($row['useModeMask']??1)&1)$effects[strtolower($row['attribute']??'')][]=$row;
  foreach($selected as $v){
   $id=json_encode([$v->usemodetag,$v->behavior]);
   $out[$id]=['Damage'=>$this->damage->resolve($r,$v,$effects),'FireRate'=>$this->cadence->values($r,$effects,[$v->behavior],null)['rate']];
  }
  return $out;
 }
 function values(array $r,?object $projection=null):array{
  $keys=array_map('strtolower',array_column($r['model']['inventory']['chain'],'key'));
  if(!in_array('weapon',$keys,true))return [];
  [$selected,$count,$unique,$ordered,$leaders]=$this->select($r['aspects']);
  if($projection){$selected=[$projection];$ordered=null;}
  $modes=array_column($selected,"behavior");$effects=[];
  foreach($r['inputs'] as $row)if(($row['useModeMask']??1)&1)$effects[strtolower($row['attribute']??'')][]=$row;
  $cost="attribute'weapon_shot_cost'";$projectiles="attribute'weapon_projectile_per_shot'";
  $b=count($modes)===1?$modes[0]:null;
  $one=$b&&str_ends_with($b->structtype??"", ".WeaponBehaviorDef_OrderFireProjectile\x27")&&!empty($b->lightprojectile)&&empty($b->projectilespershot)&&empty($effects[$projectiles])&&array_intersect($keys,["weapon_sg","weapon_ar","weapon_sr","weapon_ps","weapon_sm"]);
  $extra=["attribute\x27weapon_damage\x27"=>$b?$this->damage->resolve($r,$selected[0],$effects,$projection!==null):null,"orderSingleDisplay"=>$one,"ambiguousProjectileEffects"=>$unique>1&&!empty($effects[$projectiles])];
  $extra['cadence']=$this->cadence->values($r,$effects,$modes,$ordered);
  // Only use a tied source for spread/impulse, never for damage, title or DPS.
  // Repeated copies keep their modifiers. Only project the first source
  // when all candidates share the ordinary projectile behavior family.
  $spreadSource=$rateSource=null;
  if(!$projection&&!$b&&count($selected)>1&&!$ordered&&empty($r['model']['composition']['unresolved'])){

   $first=$leaders[0]??null;
   if($first&&!array_filter($leaders,fn($a)=>($a['value']->selectionpriority??'Default')!=='Default'||
      !preg_match('/^part_(?:unique_)?barrel_/i',$a['part'])||
      !str_ends_with($a['value']->behavior->structtype??'',".WeaponBehaviorDef_FireProjectile'"))){
    $copies=array_filter($leaders,fn($a)=>!strcasecmp($a['part'],$first['part']));
    if(count($copies)===1&&!in_array('heavy_weapon_gadget',$keys,true))$spreadSource=$first['value'];
    if($first['value']->usemodetag==='barrel')$rateSource=$first;
   }
  }
  if($rateSource&&$extra['cadence']['rate']===null)
   $extra['cadence']=$this->cadence->values($r,$effects,$modes,$rateSource);
  $accuracyMode=$b?$selected[0]:null;
  if(!$accuracyMode&&$ordered&&empty($r['model']['composition']['unresolved'])){
   $candidate=$ordered['value'];
   $ref=strtolower($candidate->behavior->damage->attribute??'');
   if(preg_match("/^attribute'[a-z0-9]+_(ar|ps|sg|sm|sr)_/",$ref,$family)
      &&in_array('weapon_'.$family[1],$keys,true))
    $accuracyMode=$candidate;
  }
  // Spread and impulse read the selected projectile even across inventory families.
  $spreadMode=$accuracyMode??$spreadSource??(empty($r['model']['composition']['unresolved'])?($ordered['value']??null):null);
  if($ordered&&$spreadMode){
   foreach($selected as $peer)if(StatPoints::sniperFactor($r,$peer)!==1.0){
    $spreadMode=clone $spreadMode;
    $spreadMode->usemodetag=$peer->usemodetag;
    break;
   }
  }
  $extra['accuracy']=$this->accuracy->value($r,$effects,$spreadMode,$count);
  $context=[];$extra['reload']=$this->reload->values($r,$effects,$b,$context);
  $explicit=false;
  $values=[$cost=>$this->cost($modes,$effects[$cost]??[],$r['formula'],$explicit),
   $projectiles=>count($modes)===1?$this->projectiles($modes[0],$count,$effects[$projectiles]??[],$r['formula'],in_array('heavy_weapon_gadget',$keys,true)):null]+$this->magazine->values($r,$effects,in_array("heavy_weapon_gadget",$keys,true))+$extra;
  if(in_array('heavy_weapon_gadget',$keys,true))$values['cooldown']=$this->cooldown->value($r,$effects["attribute'gadget_cooldown'"]??[]);
  // Display-only projection. No inference about cycle, element or active mode.
  // Low-priority mode-specific magazine overrides vary by composition.
  if(!$b&&$accuracyMode&&empty($effects[$projectiles])&&
     !array_filter($r['aspects'],fn($a)=>strcasecmp($a['value']->comparisiontag??'','BorgMagAttrMode01')===0)){
   $values['orderedDisplay']=[
    "attribute'weapon_damage'"=>$this->damage->resolve($r,$accuracyMode,$effects,true),
    $projectiles=>$this->projectiles($accuracyMode->behavior,$count,[],$r['formula'],false)];
  }
  $values['explicitShotCost']=$explicit;
  $values+=$this->tertiary->values($r,$effects);
  $values['reloadContext']=$context;
  $values['dps']=$this->dps->evaluate($r,$values,$effects,$b?$selected[0]:null,$count,$keys,$context);
  if(isset($values['orderedDisplay'])&&!in_array('heavy_weapon_gadget',$keys,true)){
   // Run the whole cycle with one mode, preserving all modifier inputs.
   $cycle=$this->values($r,$accuracyMode)['dps'];
   $n=$cycle['value'];
   if($n!==null&&($n<100000||$n>=1000000||fmod($n,1000)<500))$values['displayCycle']=$cycle;
  }
  return $values;
 }
}

