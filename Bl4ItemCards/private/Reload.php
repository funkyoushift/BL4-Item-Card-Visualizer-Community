<?php
declare(strict_types=1);
require_once __DIR__."/StatPoints.php";
final class Reload {
 private StatPoints $points;
 private ?object $schema;
 function __construct(PDO $db){
  $this->points=new StatPoints($db);
  $this->schema=json_decode($db->query("SELECT payload FROM struct_defaults WHERE name='Struct_Weapon_Magazine_Init'")->fetchColumn()?:'null');
 }
 private function operand(array $r,array $e):?float{
  $a=$e['proposed'];$s=$this->schema;
  if($s&&$a&&$e['tableCell']==='absent'&&!strcasecmp($r['formula']->lookup($a)->rowStruct??'',"Asset'".$s->package.'.'.$s->struct."'")){
   foreach($s->fields as $f)if(!strcasecmp($f->name,$a->columnname??'')){
    if(is_float($f->default??null)||is_int($f->default??null))return $f->default;
    break;
   }
  }
  return $e['cookedValue'];
 }
 private static function rounded(float $x):?float{
  $n=floor($x*10+0.5)/10;
  // Compare the exact binary input against the nearest decimal midpoint.
  $fixed=(float)sprintf('%.1F',$x);
  if($x>=0&&fmod($x*4,2.0)===1.0)$fixed=$n;
  return $fixed===$n?$n:null;
 }
 function values(array $r,array $effects,?object $behavior,array &$context=[]):array{
  // Match the primary reload scope without changing the underlying effect list.
  $key="attribute'weapon_reload_time'";
  $all=$effects[$key]??[];
  $primary=array_values(array_filter($all,fn($e)=>$e['operation']==='OverrideBaseValue'&&
    preg_match('/^part_mag_/i',$e['part'])&&!preg_match('/_(barrel|acc)_/i',$e['part'])));
  if(count($primary)>=2&&count(array_filter($all,fn($e)=>$e['operation']!=='OverrideBaseValue'))<=1){
   [$x,$y]=array_slice($primary,-2);
   if(!preg_match('/^part_mag_ted_thrown_/i',$x['part'])||!preg_match('/^part_mag_ted_thrown_/i',$y['part'])||
      $x['cookedValue']!==$y['cookedValue'])
    $effects[$key]=array_values(array_filter($all,fn($e)=>$e['operation']!=='OverrideBaseValue'||
      !preg_match('/^part_(underbarrel_|mag_.*_(barrel|acc)_)/i',$e['part'])));
  }
  $mods=$stocks=$generic=$bases=$rows=[];$high=$removed=false;$onlyStock=true;$scoped=$masked=0.0;
  $split=preg_match("/^attribute'jak_sg_barrel_/i",$behavior->damage->attribute??'');
  foreach($r['aspects'] as $a){
   $v=$a['value'];$kind=$v->behavior->structtype??'';
   if(($v->inv_aspect??'')==='magazine_attr_base_values'&&($v->selectionpriority??'')==='Medium')$generic[$a['part']]=true;
   if(!((int)($v->usemodebitmask??1)&1))continue;
   $reload=strtolower($v->inv_aspect??'')==='reload';
   $remove=in_array($v->bremovefromusemodes??null,[true,'true'],true);$priority=$v->selectionpriority??null;
   if($reload&&$remove&&$priority==='Legendary'&&str_ends_with($v->structtype??'',".WeaponUseModeBehaviorAspect'"))$removed=true;
   if($reload||str_ends_with($kind,"Reload'")){
    $stocks[]=$v;$cut=$remove&&$priority==='High';$high=$high||$cut;
    if($a['unresolved']||$kind!=="Asset'/Script/OakGame.WeaponBehaviorDef_StockReload'"||($priority&&!$cut))$onlyStock=false;
   }
   foreach($v->statmodifiers??[] as $m)if(strtolower($m->stattagname??'')==='reload_speed'){
    $mods[]=$m;
    if(isset($v->usemodebitmask))$masked+=StatPoints::number($m->modifiervalue->constant??null)??NAN;
   }
  }
  $context=['removed'=>$removed||($high&&$onlyStock),'stock'=>false];

  $removed=$context['removed'];
  if($removed){
   $rows=array_values(array_filter($effects["attribute'weapon_reload_time'"]??[],fn($e)=>$e['operation']==='OverrideBaseValue'));
   $bases=array_map(fn($e)=>$this->operand($r,$e),$rows);
   if($bases&&min($bases)>0&&count(array_unique($bases))===1)$context['removedBase']=$bases[0];
   return [null,$high&&$onlyStock?0.0:null];
  }
  $up=$down=0.0;$scales=[];$add=null;
  foreach($effects["attribute'weapon_reload_time'"]??[] as $e){
   $op=$e['operation'];
   if($op==='OverrideBaseValue'){$rows[]=$e;$bases[]=$this->operand($r,$e);}
   elseif($op==='ScaleAdd'&&$add===null&&$e['cookedValue']>0&&empty($e['reasons'])&&
          (empty($e['sourceAttribute'])||strtolower($e['sourceAttribute'])==="attribute'none'"))$add=$e['cookedValue'];
   elseif($op==='ScaleMultiply'&&$e['cookedValue']!==null)$scales[]=$e['cookedValue'];
   elseif($op===null){
    $x=PrimaryMode::operand($e,0);if($x===null)return [null,null];
    if($x<0)$down-=$x;else $up+=$x;
   }else return [null,null];
  }
  if($add!==null){
   if(count($rows)+1!==count($effects["attribute'weapon_reload_time'"]))return [null,null];
   $scales[]=1+$add;
  }
  $adjust=static function($x)use($scales,$up,$down){
   if($x===null)return null;
   foreach($scales as $s)$x*=$s;
   return $x*(1+$up)/(1+$down);
  };
  $unique=[];foreach($bases as $x)$unique[json_encode($x)]=$x;
  $base=null;$ordered=null;$last=null;$groups=[];$ok=true;
  if(!$rows&&count($stocks)===1&&$onlyStock&&!in_array($stocks[0]->bremovefromusemodes??null,[true,'true'],true)){
   $time=StatPoints::number($stocks[0]->behavior->reloadtime??null);
   if($time>0){$base=$time;$context["stock"]=true;}
  }elseif(count($unique)===1)$base=$bases[0];
  elseif(count($unique)>1){
   $caps=array_values(array_filter($effects["attribute'weapon_max_loaded_ammo'"]??[],fn($e)=>$e['operation']==='OverrideBaseValue'));
   $matches=[];$under=[];
   foreach($rows as $i=>$e){
    $p=$e['part'];$a=$e['proposed'];
    if(!$i||$rows[$i-1]['part']!==$p){if(isset($groups[$p]))$ok=false;$groups[$p]=1;}
    if(preg_match('/^part_mag_/i',$p))$last=$i;
    elseif(preg_match('/^part_underbarrel_/i',$p)&&isset($generic[$p]))$under[]=$i;
    else $ok=false;
    if(count($caps)===1&&$p===$caps[0]['part']&&!empty($a->rowname)&&($a->datatable??null)===($caps[0]['proposed']->datatable??null)&&
      !strcasecmp($a->rowname,$caps[0]['proposed']->rowname??''))$matches[]=$i;
   }
   if($ok&&$last!==null)$last=Magazine::pairedIndex($rows,$r)??$last;
   if(count($rows)===2&&count($matches)===1&&array_diff($under,$matches)){$base=$rows[$matches[0]]["cookedValue"];$context["scoped"]=true;}
   if(!$mods&&!in_array(null,$bases,true))$ordered=$adjust(end($bases));
  }
  if($ordered>0)$context['orderedTiming']=$ordered;
  $base=$adjust($base);
  if(preg_match("/^attribute'ted_sg_barrel_/i",$behavior->damage->attribute??'')&&
     array_filter($r['roots'],fn($d)=>strtolower($d->inv??'')==='weapon_sg')&&
     array_filter($r['aspects'],fn($a)=>!isset($a['value']->usemodebitmask)&&array_filter($a['value']->statmodifiers??[],fn($m)=>strtolower($m->stattagname??'')==='reload_speed')))$split=true;
  $scoped=$split?$masked:0.0;
  $factors=$this->points->reloadFactors($r,$mods,$scoped);
  if(!$factors)return [null,null];
  [$a,$b]=$factors;$factor=max(0,$a)*max(0,$b);
  $timingRows=array_filter($rows,fn($e)=>!preg_match('/^part_mag_.*_barrel_/i',$e['part']));
  if(count($timingRows)>=3&&$factor>0){
   [$one,$two,$underTail]=array_slice($timingRows,-3);
   if(preg_match('/^part_underbarrel_/i',$underTail['part'])&&preg_match('/^part_mag_ted_thrown_/i',$one['part'])&&
      preg_match('/^part_mag_ted_thrown_/i',$two['part'])&&$one['cookedValue']>0&&$one['cookedValue']==$two['cookedValue'])
    $context['thrownTime']=$factor*$one['cookedValue'];
  }
  if(count($unique)>1&&count($rows)===count($effects["attribute'weapon_reload_time'"]??[])&&!array_filter($bases,fn($x)=>!($x>0)))$context['invariant']=$factor;
  if(!$split&&$masked>0&&$factor>0&&!empty($behavior->lightbeam)&&count($unique)>1&&
     count($rows)+1===count($effects[$key])&&$up>0&&$up<=1&&end($bases)>0&&preg_match('/^part_mag_ted_thrown_/i',end($rows)['part'])){
   $pair=$this->points->reloadFactors($r,$mods,$masked);
   if($pair&&$pair[0]>0&&$pair[0]<1&&$pair[1]>0)
    $context['thrownPreview']=$adjust(end($bases))*$pair[0]*$pair[1];
  }
  if($masked>0&&$factor>0&&count($unique)>1&&$last!==null&&$bases[$last]>0&&count($rows)===count($effects[$key])&&
     !array_filter(array_slice($rows,$last+1),fn($e)=>!preg_match('/^part_underbarrel_/i',$e['part']))&&
     !array_filter($mods,fn($m)=>!isset($m->modifiervalue->constant))&&
     array_sum(array_map(fn($m)=>(float)$m->modifiervalue->constant,$mods))==$masked)
   $context['magazineSeconds']=$bases[$last]*$factor;
  // Display projection only. No rounded values enter cycle timing.
  if(!$split&&$masked>0&&count($unique)>1&&count($rows)>=2&&$factor>0&&
     count($rows)===count($effects["attribute'weapon_reload_time'"]??[])&&
     !array_filter(array_slice($rows,-2),fn($e)=>!preg_match('/^part_mag_/i',$e['part']))&&
     end($bases)>0&&end($bases)===$bases[count($bases)-2]){
   $pair=$this->points->reloadFactors($r,$mods,$masked);
   if($pair&&$pair[0]>0&&$pair[0]<1&&($seconds=end($bases)*$pair[0]*$pair[1])>=0.05&&is_finite($seconds))
    $context['splitPreview']=$seconds;
  }
  if($mods&&$factor>0&&count($rows)===count($effects["attribute'weapon_reload_time'"]??[])&&end($bases)>0&&
     preg_match('/^part_mag_/i',end($rows)['part']))$context['finalOperand']=end($bases)*$factor;
  if(count($rows)>=2&&count($rows)===count($effects["attribute'weapon_reload_time'"]??[])&&end($bases)>0){
   $context['matchingTail']=end($bases)===$bases[count($bases)-2];
   if(!strcasecmp(end($rows)['part'],'part_mag_05_borg'))$context['ripperTail']=end($bases);
  }
  if(!$split&&$masked>0&&$factor==0&&count($unique)>1&&count($rows)===count($effects[$key])&&end($bases)>0&&
     preg_match('/^part_mag_/i',end($rows)['part'])){
   $pair=$this->points->reloadFactors($r,$mods,$masked);
   if($pair&&$pair[0]>0&&$pair[0]<1&&$pair[1]>0)$context['mixedLoopBase']=$adjust(end($bases))*$pair[0]*$pair[1];
  }
  // Keep the last explicit magazine operand available for the single-load expression.
  if(count($rows)>2&&count(array_unique($bases))<count($rows)&&$last!==null&&$last===count($rows)-1&&$factor>0&&$bases[$last]>0)
   $context['loopBase']=$adjust($bases[$last])*$factor;
  if(count($unique)>1&&$factor==0&&!array_filter($bases,fn($x)=>$x===null||$adjust($x)<0))$context['zeroScaled']=true;
  if($base!==null){
   $raw=$base*$a*$b;
   return [$raw,$raw<0&&$factor==0&&$base>=0?0.0:$raw];
  }
  if($mods&&count($unique)>1){
   // Preserve all operations. Earlier thrown magazine bases can be unbound.
   if($factor>0&&count($rows)===count($effects["attribute'weapon_reload_time'"]??[])&&
      !array_filter($rows,fn($e)=>!preg_match('/^part_mag_/i',$e['part']))&&
      !strcasecmp(end($rows)['part'],'part_mag_05_borg')&&end($bases)>0){
    $terminal=$adjust(end($bases))*$factor;
    if(($tile=self::rounded($terminal))!==null){
     $context['terminalRipper']=$terminal;
     if(!$ok||in_array(null,$bases,true))return [null,$tile];
    }
   }
   $times=[];
   foreach($bases as $x){
    $v=$adjust($x);if($v===null||$v<0||($round=self::rounded($down>0?f32($v*$factor):$v*$factor))===null)return [null,null];
    $times[]=$round;
   }
   if($ok&&$last!==null&&$factor>0)$context['selected']=$adjust($bases[$last])*$factor;
   if(count(array_unique($times))===1){
    if($times[0]==0)$context['roundsToZero']=true;
    return [null,$times[0]];
   }
   if($ok&&$last!==null)return [null,$times[$last]];
  }
  return [null,$ordered!==null&&self::rounded($ordered)!==null?$ordered:null];
 }
}
