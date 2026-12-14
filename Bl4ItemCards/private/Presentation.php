<?php
declare(strict_types=1);
require_once __DIR__.'/ShieldContext.php';
require_once __DIR__."/ResolverCondition.php";final class Presentation {
 public function kitPreview(array $r):array{
  $m=$r['model'];
  if(($m['composition']['unresolved']??null)!=='Multiple encoded compositions'||$m['inventory']['unresolved']||
     array_filter($m['parts'],fn($p)=>count($p['candidates'])!==1)||array_filter($r['aspects'],fn($a)=>$a['unresolved']))return [];
  $v=$this->repkit->values($r,$this->effects);
  $instant=$v["attribute'repair_kit_health_instant_pct'"]??null;
  $health=$v["attribute'repair_kit_health'"]??null;
  return ['Cooldown'=>$v["attribute'repair_kit_cooldown'"]??null,
   'duration'=>$v["attribute'repair_kit_duration'"]??null,
   'timed'=>isset($health,$instant,$v["attribute'repair_kit_health_over_time_pct'"])?$health*$v["attribute'repair_kit_health_over_time_pct'"]:null,
   'Initial healing'=>isset($instant,$health)?$instant*$health:null,
   'Total healing'=>$v["attribute'calc_ui_repair_kit_health_total'"]??null];
 } private Formula $formula;
 private PDOStatement $lookup;
 private array $cache=[],$effects=[],$modified=[];
 private Evaluator $engine;
 private ShieldContext $shield;
 private bool $complete,$knownSources;
 private Repkit $repkit; private PrimaryMode $mode;
 private array $bannerValues=[],$calculated=[],$cryo=[]; private StatPoints $points;
 public const STACK_REASON='Assumes competing augments suppress the Alchemic damage penalty. Native selection can vary between evaluations.';
 public ?string $cooldownReason=null;
 public string $damageReason=self::STACK_REASON;
 private array $stackEstimates=[];
 public function stackEstimate(string $key):?float{return $this->stackEstimates[$key]??null;}
 private array $alternate=[],$properties=[],$changes=[]; private Grenade $grenade; private array $grenadeBanner=[];
 private static function priority(mixed $v):int|float{
  $n=(float)$v;return $n===(float)(int)$n?(int)$n:$n;
 }
 public function __construct(private Inventory $inventory,PDO $db){
  require_once __DIR__."/Grenade.php";$this->grenade=new Grenade($db);$this->mode=$inventory->primaryMode();$this->points=new StatPoints($db);require_once __DIR__."/Repkit.php";$this->repkit=new Repkit($db);
  $this->lookup=$db->prepare('SELECT DISTINCT payload FROM ui_records WHERE ref=? LIMIT 2');
 }
 public function banners(array $r,?string $type):array{
  if($r['level']===null){
   require_once __DIR__.'/WeaponBanner.php';
   return WeaponBanner::levelIndependent($r,$this->mode,$this->points);
  }
  if($type==='grenade_gadget'){
   $tags=[];
   foreach($r['model']['parts'] as $p)
    if(count($p['candidates'])===1&&preg_match('/^part_(corrosive|fire|radiation|shock|cryo)$/i',$p['candidates'][0]['key'],$hit))$tags[]=strtolower($hit[1]);
   if(count($tags)>1||($tags&&!$this->complete)){
    $labels=count($tags)>1?['Elemental damage','Elemental chance']:
      ($tags[0]==='cryo'?['Cryo efficiency']:[ucfirst($tags[0]).' damage','Elemental chance']);
    return array_map(fn($label)=>['label'=>$label,'value'=>null,'display'=>'Unresolved','status'=>'unresolved'],$labels);
   }
  }
  if(!$this->complete){
   if(in_array('Weapon',array_column($r['model']['inventory']['chain'],'key'),true)
     && !array_filter($r['aspects'],fn($a)=>$a['unresolved'])){
    require_once __DIR__.'/WeaponBanner.php';
    return WeaponBanner::fields($r,[],[],$this->mode,$this->points,null,[],true);
   }
   return [];
  }
  $rows=[];
  if($this->calculated&&in_array('Weapon',array_column($r['model']['inventory']['chain'],'key'),true)){
   require_once __DIR__.'/WeaponBanner.php';
   return WeaponBanner::fields($r,$this->bannerValues,$this->cryo,$this->mode,$this->points,$this->engine,$this->alternate);
  }
  if($type==='grenade_gadget'){
   $elements=[];
   foreach($r['model']['parts'] as $p)if(preg_match('/^part_(corrosive|fire|radiation|shock|cryo)$/i',$p['candidates'][0]['key']??'',$m))$elements[]=strtolower($m[1]);
   if(count($elements)!==1)return [];
   $element=$elements[0];
   foreach($this->grenadeBanner as $key=>$value){
    [$label,$unit]=match($key){
     'cryoEfficiency'=>['Cryo efficiency','% Cryo Efficiency'],
     'elementalDamagePerSecond'=>[ucfirst($element).' damage',' DMG/s'],
     'elementalChancePercent'=>['Elemental chance','%']};
    $display=$value===null?'Unresolved':number_format(floor(($key==='cryoEfficiency'?f32($value*100):$value)+0.5)).$unit;
    $estimate=$this->stackEstimate($key);
    if($estimate!==null)$rows[]=['label'=>$label,'display'=>'≈'.number_format(floor($estimate+0.5)).$unit,
      'estimate'=>$estimate,'value'=>null,'status'=>'unresolved','resolution'=>'estimated','assumption'=>$this->damageReason];
    else $rows[]=compact('label','display','value')+['status'=>$value===null?'unresolved':'calculated'];
   }
  }
  if(in_array($type,['energy_shield','armor_shield'],true)){
   $elements=[];$special=false;
   foreach($r['aspects'] as $a){
    $v=$a['value'];
    if(str_ends_with($v->structtype??'',".DamageTypeAspect'")&&preg_match("/^damagetype'(shock|fire|corrosive|radiation|cryo)'$/i",$v->damagetype??'',$m))$elements[]=$m[1];
    foreach($v->uistatstoinclude??[] as $ref)if(strtolower($ref)==="ui_stat'uistat_shield_element_resist_momento'")$special=true;
   }
   if(count($elements)!==1){
    $source="attribute'shield_elemental_damage_reduction'";
    $list=$this->effects[$source]??[];$shared=$list[0]['cookedValue']??null;
    if($special||!$elements||count($elements)!==count($list)||!is_numeric($shared)||!is_finite($shared)||$shared>=0||
       array_filter($list,fn($e)=>$e['operation']!=='OverrideBaseValue'||($e['cookedValue']??null)!==$shared||!empty($e['reasons'])))return [];
    return [['label'=>'Elemental resistance','element'=>$elements[0],'display'=>'≈+'.floor(-100*$shared+0.5).'% Resist',
     'value'=>null,'estimate'=>-100*$shared,'status'=>'unresolved','resolution'=>'estimated','source'=>$source,'assumption'=>'Identical shield resistance overrides. The first damage type is the estimated banner element.']];
   }
   $res=$this->effective($special?"attribute'ui_attr_momento_element_resist'":"attribute'shield_elemental_damage_reduction'");
   if($res!==null&&$res<0)$rows[]=['label'=>'Elemental resistance','element'=>$elements[0],'display'=>'+'.floor(-100*$res+0.5).'% Resist','value'=>-100*$res,'status'=>'calculated'];
  }
  return $rows;
 }

 public function firmware(array $r):array{
  $refs=$out=[];
  foreach($r['aspects'] as $a)if(!$a['unresolved']&&isset($a['value']->firmware))$refs[strtolower($a['value']->firmware)]=true;
  foreach($r['parts'] as $p)foreach($p->aspects??[] as $v)if(isset($v->firmware))$refs[strtolower($v->firmware)]=true;
  foreach(array_keys($refs) as $ref){
   if(!preg_match("/^firmware'[^']+'$/",$ref))continue;
   $def=$this->unique($ref);
   $out[]=['ref'=>$ref,'name'=>isset($def->name)?preg_replace('/^[^,]+,\s*[a-f0-9]{32},\s*/i','',$def->name):null,
    'tiers'=>isset($def->bonusaugmentdefs)?count($def->bonusaugmentdefs):null,'equipped'=>null];
  }
  return $out;
 }
 private static function asset(?string $asset):?string{
  if(!preg_match("~^Asset'/Game/(?:uiresources/(_shared/assets/[\\w/-]+)|(DLC/[\\w/-]+))\\.[\\w-]+'$~i",$asset??'',$m))return null;
  return strtolower($m[1]?:$m[2]).'.png';
 }

 private function unique(string $ref):?object{
  $key=strtolower($ref);
  if(!array_key_exists($key,$this->cache)){
   if(count($this->cache)>=256)$this->cache=[];
   $this->lookup->execute([$key]);$rows=$this->lookup->fetchAll(PDO::FETCH_COLUMN);
   $this->cache[$key]=count($rows)===1?json_decode($rows[0]):null;
  }
  return $this->cache[$key];
 }
 private function effective(string $ref,array $seen=[]):?float{
  $key=strtolower($ref);
  if((!$this->complete&&!$this->knownSources)||isset($seen[$key])||count($seen)>=32)return null;
  if(isset($this->calculated[$key]))return $this->calculated[$key];
  $list=$this->effects[$key]??[];
  if(count($list)===1&&$list[0]['operation']==='OverrideBaseValue'){
   $e=$list[0];$seen[$key]=true;
   return $e['cookedValue']??($e['sourceAttribute']?$this->effective($e['sourceAttribute'],$seen):null);
  }
  if($list)return null;
  if(!$this->complete){
   // A condition may depend on explicit selected overrides, never on
   // assuming a missing flag defaults to false for mixed compositions.
   $kind=$this->unique($ref)->value->structtype??'';
   if(!str_ends_with($kind,".GbxExpressionValueResolver'") &&
      !str_ends_with($kind,".GbxConditionalAttributeValueResolver'"))return null;
  }
  if(!$seen&&isset($this->properties["attribute'weapon_damage'"])){
   $formula=$this->formula->resolver($ref);
   if(str_ends_with($formula->structtype??'',".BalanceFormulaValueResolver'")){
    foreach($formula as $input)if(strtolower($input->attribute??'')==="attribute'weapon_damage'")
     return $this->engine->evaluate($ref,[],fn($dep)=>strtolower($dep)==="attribute'weapon_damage'"?
      $this->properties["attribute'weapon_damage'"]:$this->effective($dep,[$key=>true]));
   }
  }
  $r=$this->unique($ref)->value??null;
  if(!isset($this->modified[$key])&&preg_match("/^attribute'weapon_ted_(?:homing|javelin|legs|combo|mirv|replicator|shooting)'$/",$key)&&
    str_ends_with($r->structtype??'',".InventoryStatsContainerValueResolver'")&&in_array($r->resolvedtype??null,['Bool','Int'],true))return 0.0;
  if(str_ends_with($r->structtype??'',".InventoryAugmentAttributeValueResolver'"))return $this->shield->magnitude($ref,true);
  $read=fn($dep)=>$this->effective($dep,$seen+[$key=>true]);return $this->engine->evaluate($ref,$seen,$read,fn($c)=>ResolverCondition::test($c,$this->formula,$this->effects,$read));
 }
 private function verifiedOrderTap(array $r):bool{
  foreach(['weapon_charge_time','weapon_max_charge_stack','weapon_auto_burst_count'] as $name)
   if(isset($this->effects["attribute'".$name."'"]))return false;
  $charges=[];
  foreach($r['aspects'] as $a){
   $v=$a['value'];
   if(!((int)($v->usemodebitmask??1)&1))continue;
   foreach($v->statmodifiers??[] as $m)if(strtolower($m->stattagname??'')==='charge_time')return false;
   if(str_ends_with($v->behavior->structtype??'',".WeaponBehaviorDef_Charge'")&&!self::flag($v->bremovefromusemodes??null))$charges[]=$v;
  }
  return count($charges)===1&&!isset($charges[0]->selectionpriority)&&strtolower($charges[0]->inv_aspect??'')==='order_charge'&&
   strtolower($charges[0]->behavior->chargetime->datatablevalue->datatable??'')==="gbx_ue_data_table'weapon_orderfiring'";
 }
 private function secondaryBarrelOnly(array $r):bool{
  if(!$this->complete||!$this->calculated||!$this->mode->singlePrimary($r['aspects']))return false;
  $manufacturers=array_column($r['roots'],'manufacturer');
  if(end($manufacturers)!=="manufacturer'Torgue'")return false;
  foreach($this->modified as $key=>$_)if(str_contains($key,'weapon_part_underbarrel_value'))return false;
  foreach($r['model']['parts'] as $p)if(stripos($p['candidates'][0]['key'],'underbarrel')!==false)return false;
  foreach($r['aspects'] as $a)if(($a['value']->usemodebitmask??null)==='2'&&($a['value']->usemodetag??null)==='barrel')return true;
  return false;
 }
 public function grenadeValue(string $label):?float{
  $key=match($label){'Cooldown'=>'gadget_cooldown','Grenade damage'=>'grenade_gadget_damage','Radius'=>'grenade_gadget_radius','Charges'=>'grenade_gadget_max_number_of_charges',default=>null};
  if(!$key)return null;
  return $this->properties["attribute'".$key."'"]??null;
 }
 public function grenadeDisplay(string $label):?string{
  $value=$this->grenadeValue($label);
  if($value===null)return null;
  return number_format(floor(($label==='Cooldown'?f32($value):$value)+0.5)).match($label){'Cooldown'=>'s','Radius'=>' cm',default=>''};
 }
 private function predicate(?object $c,?array &$trace):?bool{
  $trace=null;
  if(!isset($c->attributedef))return null;
  $key=strtolower($c->attributedef);
  $heal=$key==="attribute'repair_kit_health_over_time_value'";
  $op=$c->comparetype??(($heal||preg_match("/^attribute'uistat_cond_ted_\w+'$/",$key))?'Equal':null);
  $v=$c->comparevalue??(($heal||preg_match("/^attribute'weapon_ui_calc_elemental_dps_scalar(?:_mode02)?'$/",$key))?0:null);
  $trace=['attribute'=>$key,'comparison'=>$op,'target'=>$v,'actual'=>null];
  if(!$op||!is_numeric($v))return null;
  $x=$this->effective($key);$trace['actual']=$x;if($x===null)return null;
  return match($op){'Equal'=>$x==$v,'NotEqual'=>$x!=$v,'GreaterThan'=>$x>$v,'LessThan'=>$x<$v,'LessOrEqual'=>$x<=$v,default=>null};
 }
 private static function flag(mixed $x):bool{return $x===true||$x==='true';}
 // A mixed composition cannot supply an effective property, but its item
 // level is still known. Prove the entire operand tree before reading it.
 private function levelOnly(string $ref,array $seen=[]):bool{
  $ref=strtolower($ref);
  if(isset($seen[$ref])||isset($this->modified[$ref])||count($seen)>=32)return false;
  if($ref==="attribute'inventory_experience_level'")return true;
  $expr=$this->formula->resolver($ref);
  if(str_ends_with($expr->structtype??'',".BalanceStateValueResolver'"))
   return ($expr->valuetoresolve??null)==='ExperienceLevel';
  if(!str_ends_with($expr->structtype??'',".BalanceFormulaValueResolver'"))return false;
  $seen[$ref]=true;
  foreach((array)$expr as $input)
   if(!empty($input->attribute)&&!$this->levelOnly($input->attribute,$seen))return false;
  return true;
 }
 private function argument(?object $a,string $suffix=''):?string{
  if(str_ends_with($a->structtype??'',".StringDisplayValue'")&&!isset($a->argsmap)&&is_string($a->formattext??null)&&
     preg_match('/^[^,]+,\s*[a-f0-9]{32},\s*([+-]?\d+(?:\.\d+)?%)$/iD',$a->formattext,$literal))return $literal[1];
  if(!str_ends_with($a->structtype??'',".NumericDisplayValue'")||empty($a->attributedef)||isset($a->usemodebitmask)||isset($a->usemodeindex))return null;
  $ref=strtolower($a->attributedef);$resolver=$this->unique($ref)->value??null;$kind=$resolver->structtype??'';
  if(!$this->complete&&$kind===''&&isset($resolver->attributeinit)){
   $typed=$this->formula->resolver($ref);
   if(str_ends_with($typed->structtype??'',".GbxConstantAttributeValueResolver'")){
    $resolver=$typed;$kind=$typed->structtype;
   }
  }
  $mode=$a->attributeindex??0;
  if(!is_numeric($mode)||!in_array((float)$mode,[0.0,1.0],true))return null;
  $ice=$ref==="attribute'impact_contribution_scalar'";
  $alt=$mode==1&&preg_match("/[.](PropertyValueResolver|BalanceFormulaValueResolver)'$/",$kind)?AlternateMode::value($this->alternate,$ref,$resolver,$this->modified):null;
  if(!$ice&&$alt===null&&$mode==1&&!str_ends_with($kind,".GbxDataTableValueResolver'"))return null;
  $speedDelta=$ref==="attribute'grenade_gadget_homing_turn_speed_scale'"&&self::flag($a->bshowmodifierdelta??null)&&self::flag($a->bdisplayasoneminus??null);
  $delta=$speedDelta||self::flag($a->bshowstatmodifier??null);
  $aug=str_ends_with($kind,".InventoryAugmentAttributeValueResolver'");

  $kit=$mode==0&&preg_match("/^attribute\x27(?:repair_kit_(?:duration|cooldown|health|health_instant_value|health_over_time_value)|calc_ui_repair_kit_health_total)\x27$/",$ref);
  // Display only. A Grasp bonus requires a Replicator base, even with repeated barrels.
  if(!$delta && $mode==0 && ($this->complete || $this->knownSources) &&
     $ref==="attribute'weapon_ted_replicator'" && str_ends_with($kind,".InventoryStatsContainerValueResolver'")){
   $entries=$this->effects[$ref]??[];
   $bonuses=array_values(array_filter($entries,fn($e)=>$e['operation']===null && empty($e['sourceAttribute']) &&
     strtolower($e['part']??'')==='part_barrel_02_rubysgrasp' && is_numeric($e['cookedValue']) &&
     $e['cookedValue']>0 && floor($e['cookedValue'])==$e['cookedValue']));
   $bases=array_values(array_filter($entries,fn($e)=>$e['operation']==='OverrideBaseValue' &&
     empty($e['sourceAttribute']) && $e['cookedValue']==1));
   if($bonuses && count($bonuses)===count($entries))$replicator=0;
   if(count($entries)===2 && count($bases)===1 && count($bonuses)===1)
    $replicator=$bases[0]['cookedValue']+$bonuses[0]['cookedValue'];
  }
  // Detached duration excludes the actor skill bonus. Verify both operands.
  if($mode==0&&$ref==="attribute'att_calc_ch_cm_l03_invisibilitytimer'"&&($resolver->expression->formula??null)==='Base + Bonus'){
   $baseRef="attribute'calc_ch_cm_l03_montagemaker_stealthduration'";
   $bonusRef="attribute'att_calc_corpohacker_psv_42_goingghost_stealthduration'";
   $vars=[];
   foreach($resolver->expression->variables->variablevalues->pairs??[] as $pair)$vars[$pair->key]=$pair->value->value->value??null;
   $expected=$this->unique($baseRef)->value->datatablevalue??null;
   if($expected&&($vars['Base']??null)==$expected&&strtolower($vars['Bonus']??'')===$bonusRef&&
    !isset($this->modified[$ref])&&!isset($this->modified[$baseRef])&&!isset($this->modified[$bonusRef]))
    $detached=$this->engine->evaluate($baseRef);
  }
  if(isset($detached))$v=$detached;
  else
  // Recursive Hugger display divisor. Native displays a single damage tick.
  if($mode==0&&$ref==="attribute'att_uistat_repkit_bor_hugger_dps'"&&
     strtolower($resolver->expression->formula??'')==='attr(att_damage_repkit_bor_hugger)/attr(att_uistat_repkit_bor_hugger_dps)'&&
     !isset($this->modified[$ref])&&!isset($this->modified["attribute'att_damage_repkit_bor_hugger'"])&&
     !isset($this->modified["attribute'att_repkit_bor_hugger_damage_scale'"])&&
     ($pool=$this->effective("attribute'repair_kit_health'"))>0&&
     ($scale=$this->engine->evaluate("attribute'att_repkit_bor_hugger_damage_scale'"))>0)
    $v=round($pool*$scale);
  elseif(isset($replicator))$v=$replicator;
  elseif($mode==0&&$this->complete&&$ref==="attribute'grenade_damage_amp_duration'"&&count($this->effects[$ref]??[])>1&&!array_filter($this->effects[$ref],fn($e)=>$e['operation']!=='OverrideBaseValue'||($e['cookedValue']??null)!==$this->effects[$ref][0]['cookedValue'])){
   $entries=$this->effects[$ref];$v=$entries[0]['cookedValue']??null;
   if(!is_numeric($v)||!is_finite($v)||$v<=0||array_filter($entries,fn($e)=>$e['operation']!=='OverrideBaseValue'||
    !empty($e['sourceAttribute'])||!empty($e['reasons'])||($e['cookedValue']??null)!==$v))return null;
  }
  else
  if($alt!==null)$v=$alt;elseif($delta)$v=$this->changes[$ref]??null;elseif($aug)$v=$this->complete?$this->shield->magnitude($ref,true):null;elseif($ice)$v=$this->cryo[(int)$mode]??null;elseif($kit)$v=$this->effective($ref);
  elseif($mode==0&&str_ends_with($kind,".PropertyValueResolver'"))$v=$this->properties[$ref]??null;
  else {
  if(isset($this->modified[$ref])&&!$aug&&!str_ends_with($kind,".InventoryStatsContainerValueResolver'"))return null;
  // A direct table-backed constant needs no composition context.
  // The modified-reference guard above and Evaluator's input whitelist still apply.
  if(!$this->complete && $mode==0 && str_ends_with($kind,".GbxConstantAttributeValueResolver'")
     && ((isset($resolver->attributeinit->datatablevalue->rowname)
       && isset($resolver->attributeinit->datatablevalue->columnname))
       || (is_numeric($resolver->attributeinit->constant??null)
        && strtolower($resolver->attributeinit->datatablevalue->datatable??'')==="gbx_ue_data_table'none'"
        && !isset($resolver->attributeinit->attribute))))
    $v=$this->engine->evaluate($ref);
  elseif(str_ends_with($kind,".GbxDataTableValueResolver'"))$v=$this->engine->evaluate($ref);
  elseif(str_ends_with($kind,".GbxExpressionValueResolver'")){
   $modified=false;
   $v=$this->engine->evaluate($ref,[],function($dep)use(&$modified){
    if(isset($this->modified[strtolower($dep)]))$modified=true;
    return $this->engine->evaluate($dep);
   });if($modified)return null;
  }elseif(!$this->complete&&str_ends_with($kind,".BalanceFormulaValueResolver'")){
   if(!$this->levelOnly($ref))return null;
   $v=$this->engine->evaluate($ref);
  }else $v=$this->effective($ref);
  }
  if($v===null&&$kind==="Asset'/Script/GbxEngine.GbxBlackboardValueResolver'"&&count((array)$resolver)===2){
   $f=$resolver->defaultvalue??null;
   if(($f->targettype??null)==='Float'&&($f->value->type??null)==='Float'&&is_numeric($f->value->value))$v=(float)$f->value->value;
  }
  if($v===null||!is_finite($v))return null;
  $pct=self::flag($a->bdisplayaspercentage??null);$plus=self::flag($a->bdisplayplussign??null);
  $reduce=$speedDelta||self::flag($a->bcalculatewithreductionmath??null);
  if($reduce){if($v>0)return null;$v=$v/(1-$v);}
  if(!$delta&&self::flag($a->bdisplayasoneminus??null))$v=1-$v;
  $v=match($a->signstyle??''){'Positive'=>abs($v),'Negative'=>-abs($v),'OppositeSign'=>$delta?$v:-$v,default=>$v};
  // Intl percent formatting shifts the shortest decimal before rounding.
  if($aug&&$ref==="attribute'shield_eng_trigger_happy_value_firerate'")$v=abs($v);
  if($pct){
   if(isset($a->roundingmode)||$kit)$v*=100;
   else{
    $decimal=explode('e',json_encode($v,JSON_THROW_ON_ERROR));
    $v=(float)($decimal[0].'e'.((int)($decimal[1]??0)+2));
   }
  }
  $v=match($a->roundingmode??($kit?'RoundToInt':'')){'FloorToInt'=>floor($v),'CeilToInt'=>ceil($v),'RoundToInt'=>floor(($kit?f32($v):$v)+0.5),default=>$v};
  $integer=$delta||($resolver->augmenttag??'')==='unv_resistant'||$mode==1||$reduce||preg_match("/health_(scale|regen)'$/",$ref)||($pct?
   ($aug||preg_match("/^attribute'(classmod_stat_|enh_stat_|weapon_tor_sticky_stacking_damage_scale)/",$ref)):
   (preg_match("/damage|nova|overshield|_dmg'|classmod_stat_(?:max_health|shield_capacity)'/",$ref)||preg_match('~^\s+(Overshield|Damage|Health/s)\b~i',$suffix)));
  if($pct&&($delta||str_starts_with($ref,"attribute'classmod_stat_"))&&!preg_match("/^attribute'grenade_gadget_(damage|radius)'$/",$ref))$v=f32($v);
  if($mode==1&&!$pct&&!$plus&&$ref==="attribute'weapon_damage'"&&$v>=100000&&$v<999500)return floor($v/1000+0.5).'k';
  if($pct&&$delta&&$ref==="attribute'gadget_cooldown'")$v=round($v,0,PHP_ROUND_HALF_EVEN);
  $text=number_format($v,$integer?0:3,'.',',');
  if(!$integer)$text=rtrim(rtrim($text,'0'),'.');
  return ($plus&&$v>0&&$text!=='0'?'+':'').$text.($pct?'%':'');
 }
 private function text(?object $row,bool $foreignDuration=false):array{
  $v=$row->statvalue??null;$type=$v->structtype??'';
  $template=is_string($v->formattext??null)?preg_replace('/^[^,]+,\s*[a-f0-9]{32},\s*/i','',$v->formattext):null;
  $literal=str_ends_with($type,".StringDisplayValue'");
  $dynamic=isset($v->argsmap)||preg_match('/\{[^}]+\}/',$template??'');
  $args=$folded=[];$missing=[];
  foreach($v->argsmap->pairs??[] as $p)$args[$p->key]=$p->value;
  foreach($args as $k=>$arg){$low=strtolower((string)$k);$folded[$low]=array_key_exists($low,$folded)?null:$arg;}
  $cooked=preg_replace_callback('/\{([^}]+)\}/',function($m)use($args,$folded,&$missing,$template,$foreignDuration){
   $k=$m[1][0];$a=$args[$k]??$folded[strtolower($k)]??null;
   if($foreignDuration&&$k==='duration'&&strtolower($a->attributedef??'')==="attribute'repair_kit_duration'"&&
      ($template[$m[0][1]+strlen($m[0][0])]??null)==='s')return '0';
   $text=$this->argument($a,substr($template,$m[0][1]+strlen($m[0][0])));
   if($text===null)$missing[]=$k;
   return $text??$m[0][0];
  },$template??'',-1,$count,PREG_OFFSET_CAPTURE);
  $display=$literal&&!$dynamic?$template:null;
  if(str_ends_with($type,".NumericDisplayValue'")){
   $display=$this->argument($v);
   if($display===null)$missing[]='value';
   elseif(self::flag($v->buseformattext??null)&&str_contains($template??'','$VALUE$'))$display=str_replace('$VALUE$',$display,$template);
  }
  $title=$literal&&!$dynamic&&preg_match('~^\[rarity_legendary\][^\[\]]+\[/rarity_legendary\]$~i',trim($template??''));
  $state=match(true){!$row=>'missing-reference',(bool)$title=>'title-only',(bool)$missing=>'unresolved-arguments',
   ($template&&($literal||$dynamic))||$display!==null=>'resolved',(bool)$template=>'unsupported-display-value',default=>'no-format-text'};
  return [$template,$display,$dynamic&&!$missing&&$template!==null?$cooked:null,$state,$missing,$dynamic&&$missing?$cooked:null];
 }
 public function rows(array $resolved,?int $level):array{
  require_once __DIR__."/Shield.php";
  $shield=Shield::fields($resolved);
  $this->properties=["attribute'shield_capacity'"=>$shield["Capacity"]??null,"attribute'shield_regen_rate'"=>$shield["Recharge rate"]??null];
  $m=$resolved['model'];$this->formula=$resolved["formula"];$this->engine=new Evaluator($resolved['formula'],$level);$this->shield=new ShieldContext($resolved);
  $this->complete=!$m['inventory']['unresolved']&&!$m['composition']['unresolved'];
  $this->effects=$this->modified=[];$refs=$excluded=$sources=$out=[];
  foreach($m['parts'] as $p)if(count($p['candidates'])!==1)$this->complete=false;
  $this->knownSources=!$m['inventory']['unresolved'] &&
   !array_filter($m['parts'],fn($p)=>count($p['candidates'])!==1) &&
   !array_filter($resolved['aspects'],fn($a)=>$a['unresolved']);
  foreach($resolved['inputs'] as $e){
   $k=strtolower($e['attribute']??'');$this->modified[$k]=true;
   if(($e['useModeMask']??1)&1)$this->effects[$k][]=$e;
  }
  $this->bannerValues=$this->calculated=$this->complete&&!array_filter($resolved["aspects"],fn($a)=>$a["unresolved"])?$this->mode->values($resolved):[];
  require_once __DIR__."/AlternateMode.php";
  $this->alternate=$this->calculated?AlternateMode::trace($resolved,$this->engine,$this->points):[];
  $this->cryo=[];if($this->calculated){require_once __DIR__."/Elements.php";$this->calculated+=Elements::scalars($resolved);$this->cryo=Elements::cryo($resolved,$this->points);}
  if($this->calculated)$this->properties["attribute'weapon_damage'"]=PrimaryDamage::displayValue($resolved,$this->calculated);
  if(($this->calculated['orderSingleDisplay']??false)&&$this->verifiedOrderTap($resolved)&&!isset($this->calculated["attribute'weapon_projectile_per_shot'"]))
   $this->calculated["attribute'weapon_compare_projectiles_per_shot'"]=1;
  unset($this->calculated['heatRatio'],$this->calculated['reloadContext'],$this->calculated['dps'],$this->calculated['cadence'],$this->calculated['reload'],$this->calculated['accuracy']);
  unset($this->calculated["attribute'weapon_damage'"],$this->calculated["orderSingleDisplay"],$this->calculated["ambiguousProjectileEffects"],$this->calculated["usesHeatMagazine"]);$this->properties["attribute'weapon_max_loaded_ammo'"]=$this->calculated["attribute'weapon_max_loaded_ammo'"]??null;
  foreach(['shield_capacity'=>'Capacity','shield_regen_rate'=>'Recharge rate','shield_regen_delay'=>'Recharge delay','shield_segments'=>'Armor segments'] as $attr=>$label)
   if(isset($shield[$label]))$this->calculated["attribute'".$attr."'"]=$shield[$label];
  $this->cooldownReason=null;
  $this->damageReason=self::STACK_REASON;
  $this->stackEstimates=$this->grenadeBanner=$this->changes=[];
  if(isset($resolved['firstGrenadeParent'])&&!$this->complete){
   [$trial]=$this->grenade->resolve($resolved['firstGrenadeParent'],$this->engine);
   // Display-only. Do not substitute a missing base or use the conflict projection.
   $duration=$trial["attribute'gadget_cooldown'"]??null;
   $base=null;
   foreach($resolved['firstGrenadeParent']['inputs'] as $input){
    if(strtolower($input['attribute']??'')!=="attribute'gadget_cooldown'")continue;
    $value=$input['cookedValue']??null;
    if(!in_array($input['operation']??null,['OverrideBaseValue','ScaleMultiply'],true)||
       !($value>0)||!is_finite($value)){ $duration=null;break; }
    if($input['operation']==='OverrideBaseValue'){
     if($base!==null&&$base!=$value){ $duration=null;break; }
     $base=$value;
    }
   }
   if($base!==null&&$duration>0&&is_finite(f32($duration))&&$this->grenadeValue('Cooldown')===null){
    $this->stackEstimates['Cooldown']=f32($duration);
    $this->cooldownReason='Assumes the leading composition supplies inherited cooldown scaling. Explicit cooldown bases must agree.';
   }
   $n=$trial["attribute'grenade_gadget_damage'"]??null;
   if($n>0&&$n<100000&&is_finite($n)){
    $this->stackEstimates['Grenade damage']=$n;
    $this->damageReason='Assumes the first composition supplies inherited grenade damage. All explicit parts are retained.';
   }
  }
  if($this->complete&&in_array('grenade_gadget',array_column($m['inventory']['chain'],'key'),true)&&!array_filter($resolved['aspects'],fn($a)=>$a['unresolved'])){
   foreach($this->effects as $key=>$rows){
    if(count($rows)<2||array_filter($rows,fn($e)=>$e['operation']!=='OverrideBaseValue'||$e['cookedValue']===null))continue;
    foreach($rows as $i=>$e){
     foreach($rows as $j=>$other)if($i!==$j&&!str_starts_with(strtolower($e['part']),strtolower($other['part']).'_'))continue 2;
     $this->calculated[$key]=$e['cookedValue'];break;
    }
   }
   [$fields,$this->changes,$this->grenadeBanner,$cooldownProjection]=$this->grenade->resolve($resolved,$this->engine);
   $this->properties+=$fields;
   if($this->grenadeValue('Cooldown')===null&&$cooldownProjection>0)$this->stackEstimates['Cooldown']=$cooldownProjection;
   $cd=$this->grenadeValue('Cooldown');
   if($cd>0 && array_filter($m["parts"],fn($p)=>strtolower($p["candidates"][0]["key"]??"")==="part_borg"))foreach($m['parts'] as $part){
    if(!preg_match('/^part_(02_divider_(02_seeker|04_repeater)_borg|06_lingering_05_alchemic|07_damage_amp_02_suppressor)$/i',$part['candidates'][0]['key']??''))continue;
    $projection=$resolved;
    $projection['inputs']=array_filter($resolved['inputs'],fn($e)=>!(
      strtolower($e['part']??'')==='part_07_damage_amp_03_penetrator' &&
      strtolower($e['attribute']??'')==="attribute'gadget_cooldown'" && $e['operation']==='ScaleMultiply'));
    if(count($projection['inputs'])<count($resolved['inputs'])){
     [$trial,,$banner]=$this->grenade->resolve($projection,$this->engine);
     $n=$trial["attribute'gadget_cooldown'"]??null;
     if($n>0&&round($n)!==round($cd))$this->stackEstimates['Cooldown']=$n;
    }
    break;
   }
   if($this->grenadeValue('Charges')===null)$this->stackEstimates['Charges']=$this->grenade->projectedCharges($resolved);
   // Estimate on a separate input list. Never change the calculated attributes.
   $filtered=array_filter($resolved['inputs'],fn($e)=>!(
    strtolower($e['part']??'')==='part_06_lingering_05_alchemic'&&
    strtolower($e['attribute']??'')==="attribute'grenade_gadget_damage'"&&$e['operation']==='ScaleMultiply'&&
    strtolower($e['explicit']->rowname??'')==='mirv'&&strtolower($e['proposed']->rowname??'')==='lingering_alchemic'));
   $competing=0;$payloads=[];$prior=false;$distinctAugments=[];$seenAlchemic=false;
   foreach($m['parts'] as $part){
    $key=strtolower($part['candidates'][0]['key']??'');
    if(str_starts_with($key,'part_payload_'))$payloads[$key]=true;
    if(preg_match('/^part_0[1-7]_[a-z_]+_[0-9]{2}_/',$key)&&!in_array($key,['part_06_lingering_05_alchemic','part_05_singularity_04_repulsor'],true)){
     $competing++;
     $distinctAugments[$key]=true;
     if(!$seenAlchemic)$prior=true;
    }
    if($key==='part_06_lingering_05_alchemic')$seenAlchemic=true;
   }
   $copies=count($resolved['inputs'])-count($filtered);
   $mixedRivals=count($payloads)>1&&(count($distinctAugments)+(int)($copies>0))>1;
   $projectAlchemic=$copies>0&&(($prior&&count($distinctAugments)>=2)||($copies>1&&$competing)||$mixedRivals||($copies>1&&count($payloads)>1));
   if($projectAlchemic){
    $projection=$resolved;$projection['inputs']=$filtered;
    [$trial,,$banner]=$this->grenade->resolve($projection,$this->engine);
    $n=$trial["attribute'grenade_gadget_damage'"]??null;
    if($n>0){
     $this->stackEstimates['Grenade damage']=$n;
     if(($banner['elementalDamagePerSecond']??0)>0)$this->stackEstimates['elementalDamagePerSecond']=$banner['elementalDamagePerSecond'];
    }
   }
   $mixedMicro=count($payloads)>1&&isset($distinctAugments['part_01_mirv_03_micro_mirv']);
   if($mixedRivals&&!$mixedMicro&&isset($distinctAugments['part_03_spring_03_compound'])){
    $projection=$resolved;
    $projection['inputs']=array_filter($projectAlchemic?$filtered:$resolved['inputs'],fn($e)=>!(($e['part']??'')==='part_03_spring_03_compound'&&$e['operation']==='ScaleMultiply'&&strtolower($e['attribute']??'')==="attribute'grenade_gadget_damage'"));
    [$trial,,$banner]=$this->grenade->resolve($projection,$this->engine);
    $n=$trial["attribute'grenade_gadget_damage'"]??null;
    if($n>0&&is_finite($n)&&$n!=$this->grenadeValue('Grenade damage')){
     $this->stackEstimates['Grenade damage']=$n;
     if(($banner['elementalDamagePerSecond']??0)>0)$this->stackEstimates['elementalDamagePerSecond']=$banner['elementalDamagePerSecond'];
     $this->damageReason='Assumes competing numbered augments suppress Compound and Alchemic damage scaling. Mixed payload selection may differ.';
    }
   }
   if(($mixedMicro||($mixedRivals&&isset($distinctAugments['part_07_damage_amp_03_penetrator'])))&&$this->grenadeValue('Cooldown')===null){
    $projection=$resolved;
    $projection['inputs']=array_filter($resolved['inputs'],fn($e)=>!(strtolower($e['attribute']??'')==="attribute'gadget_cooldown'"&&$e['operation']==='ScaleMultiply'&&
     (($e['part']??'')==='part_07_damage_amp_03_penetrator'||(($e['part']??'')==='part_01_mirv_03_micro_mirv'&&$e['tableCell']==='missing row'&&
     ($e['proposed']->datatable??'')==="gbx_ue_data_table'GrenadeMod_Augment_Init'"&&($e['proposed']->rowname??'')==='None'&&
     str_starts_with($e['proposed']->columnname??'','Cooldown_Scale_')))));
    [$trial,,,$last]=$this->grenade->resolve($projection,$this->engine);
    $n=$last??$trial["attribute'gadget_cooldown'"]??null;
    if($n>0&&is_finite($n)){
     $this->stackEstimates['Cooldown']=$n;
     $this->cooldownReason=!$mixedMicro?'Uses the last cooldown base without Penetrator scaling when numbered augments compete.':'Uses the last cooldown base with a neutral missing Micro MIRV scale. Competing augments may suppress Penetrator.';
    }
   }
   if((count($payloads)<=1||$mixedMicro)&&$this->grenadeValue('Grenade damage')===null&&!isset($this->stackEstimates['Grenade damage'])){
    $source=$projectAlchemic?$filtered:$resolved['inputs'];
    if($mixedMicro)$source=array_filter($source,fn($e)=>!(($e['part']??'')==='part_03_spring_03_compound'&&$e['operation']==='ScaleMultiply'&&strtolower($e['attribute']??'')==="attribute'grenade_gadget_damage'"));
    $trialInputs=array_filter($source,fn($e)=>!(($e['part']??'')==='part_01_mirv_03_micro_mirv'&&$e['operation']==='ScaleMultiply'&&
     strtolower($e['attribute']??'')==="attribute'grenade_gadget_damage'"&&$e['tableCell']==='missing row'&&
     ($e['proposed']->datatable??'')==="gbx_ue_data_table'GrenadeMod_Augment_Init'"&&($e['proposed']->rowname??'')==='None'&&
     str_starts_with($e['proposed']->columnname??'','Damage_Scale_')&&$e['cookedValue']===null));
    if(count($trialInputs)<count($source)){
     $projection=$resolved;$projection['inputs']=$trialInputs;
     [$trial,,$banner]=$this->grenade->resolve($projection,$this->engine);
     $n=$trial["attribute'grenade_gadget_damage'"]??null;
     if($n>0&&is_finite($n)){
      $this->stackEstimates['Grenade damage']=$n;
      if(($banner['elementalDamagePerSecond']??0)>0)$this->stackEstimates['elementalDamagePerSecond']=$banner['elementalDamagePerSecond'];
      $this->damageReason=$mixedMicro?'Assumes the missing Micro MIRV scale is neutral and competing augments suppress Compound and Alchemic damage penalties.':'Assumes a Micro MIRV multiplier with no selected table row is neutral. Competing augments may also suppress the Alchemic penalty.';
     }
    }
   }
   $counts=[];
   foreach($resolved['aspects'] as $a){
    $b=$a['value']->behavior??null;$count=$b->mirvcount??null;
    if(str_ends_with($b->structtype??'',".GrenadeBehaviorDef_PayloadMirv'")&&
     strtolower($count->attribute??'')==="attribute'grenade_mirv_count'"&&
     strtolower($count->datatablevalue->datatable??'')==="gbx_ue_data_table'none'"&&
     (!isset($count->constant)||(is_string($count->constant)&&trim($count->constant)!=='')))
      $counts[]=isset($count->constant)?StatPoints::number($count->constant):'implicit';
   }
   if(in_array('implicit',$counts,true))
    $counts=array_values(array_filter($counts,fn($n)=>$n!=='implicit'))?:[4.0];
   $mirv="attribute'grenade_mirv_count'";
   $adds=$this->effects[$mirv]??[];
   if($counts&&count(array_unique($counts,SORT_REGULAR))===1&&$counts[0]>0&&floor($counts[0])===$counts[0]&&
      !array_filter($adds,fn($e)=>$e['operation']!=='PreAdd'||$e['cookedValue']===null||floor($e['cookedValue'])!=$e['cookedValue']))
    $this->calculated[$mirv]=$counts[0]+array_sum(array_column($adds,'cookedValue'));
   $this->calculated["attribute'grenade_gadget_damage'"]=$fields["attribute'grenade_gadget_damage'"];
  }
  $isKit=in_array("repair_kit",array_column($m["inventory"]["chain"],"key"),true);
  $durationInputs=array_filter($resolved['inputs'],fn($e)=>strtolower($e['attribute']??'')==="attribute'repair_kit_duration'");
  $foreignDuration=$this->complete&&!$isKit&&in_array('Armor_Shield',array_column($m['inventory']['chain'],'key'),true)&&
   $durationInputs&&!array_filter($durationInputs,fn($e)=>$e['operation']!==null||$e['tableCell']!=='absent'||$e['cookedValue']!==null||
    strtolower($e['proposed']->datatable??'')!=="gbx_ue_data_table'repkit_augmentdata'"||
    !preg_match('/^duration_scale_/i',$e['proposed']->columnname??'')||
    !preg_match('/^(o_firerate|o_reloadspeed|u_movespeed)$/iD',$e['proposed']->rowname??''));
  if($isKit&&$this->complete&&!array_filter($resolved["aspects"],fn($a)=>$a["unresolved"])){
   $this->calculated=$this->repkit->values($resolved,$this->effects);
   $this->properties["attribute'repair_kit_max_charges'"]=$this->effective("attribute'repair_kit_max_charges'");
  }
  foreach($resolved['aspects'] as $a){
   $v=$a['value'];
   foreach($v->uistatstoinclude??[] as $ref)$sources[$ref][$a['part']]=true;
   if(!$a['unresolved']&&str_ends_with($v->structtype??'',".UIStatAspect'"))
    foreach($v->uistatstoexclude??[] as $ref)$excluded[strtolower($ref)][]=$a['part'];
  }
  foreach($resolved['parts'] as $d){
   foreach($d->uistats??[] as $ref)$refs[$ref]=true;
   foreach($d->aspects??[] as $v)foreach($v->uistatstoinclude??[] as $ref)$refs[$ref]=true;
  }
  if(!$m['inventory']['unresolved'])foreach($resolved['roots'] as $d)foreach($d->uistats??[] as $ref)$refs[$ref]=true;
  foreach(array_keys($refs) as $ref){
   $row=$this->unique($ref);$c=$row->displaycondition??null;$effective=$c;
   if($isKit&&strtolower($ref)==="ui_stat'uistat_repkit_charges'"&&strtolower($c->attributedef??"")==="attribute'repair_kit_max_charges'"&&($c->comparevalue??null)==2&&!isset($c->comparetype)){$effective=clone $c;$effective->comparetype="Equal";}
   $result=$this->predicate($effective,$trace);
   $predicate=$c?['original'=>array_intersect_key((array)$c,array_flip(['attributedef','comparetype','comparevalue','structtype'])),'effective'=>$trace,'result'=>$result]:null;
   $ex=$excluded[strtolower($ref)]??[];
   $visibility=$ex||$result===false?'hidden':(!$row||($c&&$result===null)?'unresolved':'visible');
   $rule=$ex?'explicit-exclusion':($result!==null?'predicate':($visibility==='unresolved'?'unresolved':'included'));
   if(!$ex&&strtolower($ref)==="ui_stat'uistat_manu_tor_sticky'"&&count((array)$c)===1&&
     strtolower($c->attributedef??'')==="attribute'weapon_part_underbarrel_value'"&&$this->secondaryBarrelOnly($resolved)){
    $visibility='visible';$rule='composition';
   }
   [$template,$display,$cookedText,$textState,$missing,$partialText]=$this->text($row,$foreignDuration&&
     preg_match("/^ui_stat'uistat_repkit_aug_(o_firerate|o_reloadspeed|u_movespeed)'$/iD",$ref));
   $group=$row->displaygroup??null;$sourceParts=array_keys($sources[$ref]??[]);
   $secondary=in_array('Shield',array_column($m['inventory']['chain'],'key'),true)&&array_filter($sourceParts,fn($part)=>str_ends_with(strtolower($part),'_secondary'));
   if($this->complete&&$visibility==='visible'&&$textState==='unresolved-arguments'&&$missing===['damage']&&
      in_array($ref,["ui_stat'uistat_UB_MAL_SM_03'","ui_stat'uistat_UB_MAL_SM_01'"],true)){
    $args=array_filter((array)($row->statvalue->argsmap->pairs??[]),fn($p)=>$p->key==='damage'&&
      ($p->value->attributedef??null)==="attribute'weapon_damage'"&&($p->value->attributeindex??null)==1);
    require_once __DIR__.'/PositionPreview.php';
    $hit=count($args)===1?PositionPreview::alternate($resolved,$this->points,$this->engine,$ref):null;
    if($hit!==null){
     $whole=floor(f32($hit+.5));
     $shown=$whole>=100000?number_format(round(f32($whole/1000))).'k':number_format($whole);
     $cookedText=str_replace('{damage}','≈'.$shown,$partialText);
     $textState='resolved';$missing=[];$partialText=null;
    }
   }
   $out[]=compact('ref','group','template','visibility','rule','display','cookedText','textState','partialText','sourceParts','missing')+
    ['priority'=>is_numeric($row->sortingpriority??null)?self::priority($row->sortingpriority):0,'icon'=>self::asset($row->staticon??null),
     'slotOrder'=>$secondary?-1:(strtolower($ref)==="ui_stat'uistat_lp_tor_gyro'"?-2:(preg_match("/^ui_stat'uistat_(?:ub_|manu_ted_shooting)/i",$ref)?-1:0)),
     'decision'=>['rule'=>$rule,'predicate'=>$predicate,'result'=>$visibility,'sources'=>array_map(fn($part)=>['part'=>$part,'applied'=>true],$ex)],
     'condition'=>$c,'predicateResult'=>$result,'excludedBy'=>$ex,'activity'=>'unknown','note'=>$ex?'BL4 intentionally hides this stat. The effect is likely disabled for this build, but gameplay is unverified.':null];
  }
  return $out;
 }
}






