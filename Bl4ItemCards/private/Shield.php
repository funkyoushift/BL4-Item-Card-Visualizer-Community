<?php
declare(strict_types=1);
require_once __DIR__."/ShieldContext.php";
final class Shield {
 static function fields(array $resolved,?array &$trace=null,bool $project=false):array {
  $m=$resolved['model'];$keys=array_column($m['inventory']['chain'],'key');
  if(!in_array('Shield',$keys,true))return [];
  $energy=in_array('energy_shield',$keys,true);
  if(!$energy&&!in_array('armor_shield',array_map('strtolower',$keys),true))return [];
  $targets=['Capacity'=>'shield_capacity']+($energy?['Recharge rate'=>'shield_regen_rate','Recharge delay'=>'shield_regen_delay']:['Damage reduction'=>'shield_armor_damage_reduction']);
  $ok=!$m['inventory']['unresolved']&&!$m['composition']['unresolved'];
  foreach($m['parts'] as $p)if(count($p['candidates'])!==1)$ok=false;
  foreach($resolved['aspects'] as $a)if($a['unresolved'])$ok=false;
  $out=[];$context=new ShieldContext($resolved);if(!$energy)$targets["Armor segments"]="shield_segments";
  $overflow=$project&&($energy?$context->largeEnergyPair():$context->largeCapacity());
  foreach($targets as $label=>$key){
   $out[$label]=null;if(!$ok)continue;
   $inputs=array_filter($resolved["inputs"],fn($r)=>$r["attribute"]==="attribute'".$key."'");if($key==="shield_segments"){$out[$label]=$context->segments($inputs);continue;} $initial=[];$ops=[];$used=[];
   foreach($resolved['inputs'] as $index=>$row){
    if($row['attribute']!=="attribute'$key'")continue;
    if($project&&$key==='shield_regen_rate'&&$row['part']==='stat2_shield_regen_rate')continue;
    $op=$row['operation'];$value=$row['cookedValue'];
    if($op==='OverrideBaseValue'){$initial[]=$row;continue;}
     if(!$energy&&$overflow&&$key==='shield_capacity'&&$row['part']==='part_unv_capacity_secondary'&&$op==='ScaleMultiply'&&$row['sourceAttribute']==="attribute'shield_unv_capacity_value'")continue;
   if(($energy||(!$overflow&&$key==="shield_capacity"&&$op==="ScaleMultiply"&&$row["part"]==="part_unv_capacity_secondary"))&&$context->paired($row,$inputs,$energy&&$project)){
     $used[$index]=['operation'=>'Paired augment','detail'=>'Included in the combined primary and secondary value once.'];
     continue;
    }
    if($row["sourceAttribute"]&&($op===null||$value===null)){$value=$context->magnitude($row["sourceAttribute"],false,$project,$overflow&&!$energy&&$key==='shield_capacity',$overflow&&$energy&&$key==='shield_capacity');if($value===null)continue 2;}
    if($value===null&&$row['tableCell']==='absent')$value=$op==='ScaleMultiply'?1:0;
    if($op!==null&&$op!=='ScaleMultiply')continue 2;
    if($op===null)$used[$index]=['operation'=>'Shield fractional modifier','value'=>$value,
     'detail'=>$key==='shield_armor_damage_reduction'?'Applied before conversion to damage reduction.':'Applied by the shield stacking calculation.'];
    $ops[]=[$op,$value,$row['part']];
   }
   if(count($initial)!==1)continue;
   $i=$initial[0];$base=$i['cookedValue']??$i['baseCandidate'];
   if($energy&&$key==='shield_capacity'&&$i['cookedValue']===null&&strtolower($i['sourceAttribute']??'')==="attribute'player_shield_capacity_formula'"&&count($i['operands']??[])===5){
    $b=$i['operands'];$base=$b['multiplier']*f32($b['level'])**$b['power']*$b['scalar'];
   }
   if($base===null)continue;
   $v=stack($base,$ops,false);if($v===null)continue;
   // Match the separate Float32 accumulators used for projected armor and energy capacity.
   if($project&&$key==='shield_capacity'&&is_finite($v)){
    // Only the capacity projection changes order. Keep repeated operands
    // and their trace indices intact, and apply inherited bonuses last.
    $parents=array_map('strtolower',array_column($m['composition']['parents'],'key'));
    $first=$m['parts'][0]??null;
    $hasComposition=false;
    foreach($m['composition']['candidates'] as $c){
     if($c['scope']===($first['scope']??null)&&!strcasecmp($c['key'],$first['candidates'][0]['key']??''))$hasComposition=true;
    }
    $ordinary=$inherited=[];
    foreach($ops as $entry){
     if(!in_array(strtolower($entry[2]),$parents,true))$ordinary[]=$entry;
     elseif($hasComposition)$inherited[]=$entry;
    }
    if($i['cookedValue']===null&&strtolower($i['sourceAttribute']??'')==="attribute'player_shield_capacity_formula'"&&
       isset($i['operands']['multiplier'],$i['operands']['level'],$i['operands']['power'],$i['operands']['offset'],$i['operands']['scalar'])){
     $b=$i['operands'];
     $raised=f32(f32($b['level'])**f32($b['power']));
     $base=f32(f32($b['scalar'])*f32(f32($b['multiplier'])*f32(f32($b['offset'])+$raised)));
    }
    $product=1.0;$up=$down=0.0;
    foreach([...$ordinary,...$inherited] as [$op,$amount]){
     if($op==='ScaleMultiply')$product=f32($product*f32($amount));
     elseif($amount<0)$down=f32($down-f32($amount));
     else $up=f32($up+f32($amount));
    }
    $ratio=f32(f32(1+$up)/f32(1+$down));
    $projected=f32(f32($ratio*$product)*f32($base));
    if(is_finite($projected)&&$projected>0)$v=$projected;
   }
   if($key==='shield_armor_damage_reduction')$v=$v<=0?100*(-$v/(1-$v)):null;
   if($v!==null&&$v>=0&&is_finite($v)){$out[$label]=$v;if($trace!==null)$trace+=$used;}
  }
  return $out;
 }
}

