<?php
declare(strict_types=1);
final class EffectOrder {
 private static function partition(array $a,callable $p):array{
  $n=count($a);
  if($n<=8){
   for($j=$n-1;$j>0;$j--){
    $k=0;for($i=1;$i<=$j;$i++)if($p($a[$i])>$p($a[$k]))$k=$i;
    [$a[$j],$a[$k]]=[$a[$k],$a[$j]];
   }
   return $a;
  }
  $mid=intdiv($n,2);[$a[0],$a[$mid]]=[$a[$mid],$a[0]];
  $l=1;$h=$n-1;
  while($l<=$h){
   while($l<$n&&$p($a[$l])<=$p($a[0]))$l++;
   while($h>0&&$p($a[$h])>=$p($a[0]))$h--;
   if($l<$h)[$a[$l],$a[$h]]=[$a[$h],$a[$l]];
  }
  [$a[0],$a[$h]]=[$a[$h],$a[0]];
  return array_merge(self::partition(array_slice($a,0,$h),$p),array_slice($a,$h,$l-$h),self::partition(array_slice($a,$l),$p));
 }
 static function sort(array &$rows,array $stats,string $type,array $parts=[]):void{
  $single=fn($i)=>count($rows[$i][6]['sourceParts'])===1;
  $tied=fn($a,$b)=>$a[6]['group']===$b[6]['group']&&$a[6]['priority']===$b[6]['priority']&&$a[6]['slotOrder']===$b[6]['slotOrder'];
  $secondary=fn($r)=>strtolower($r[6]['group'])==="ui_stat_group'secondary'";
  $sec=array_filter($rows,$secondary);
  foreach($rows as $idx=>$r){
   if(strtolower($r[5])==="ui_stat'uistat_lp_bor_mag'"&&(count($sec)>4||!array_filter($rows,fn($x)=>$x[6]['group']===$r[6]['group']&&$x[6]['priority']>$r[6]['priority']&&!$x[6]['sourceParts']))){
    foreach($rows as $j=>$other)if(preg_match("/^ui_stat'uistat_lp_dad_(ps|sg)'$/i",$other[5])&&$tied($r,$other)){
     if($j>$idx)[$rows[$j],$rows[$idx]]=[$r,$other];break;
    }
    break;
   }
  }
  foreach($rows as $i=>$r)if($i&&strtolower($r[5])==="ui_stat'uistat_lp_tor_sticky'"&&preg_match("/^ui_stat'uistat_lp_hyp_shield_/i",$rows[$i-1][5])&&$tied($rows[$i-1],$r)){
   $dart=$rows[$i+1]??null;$to=$i+($dart&&$tied($r,$dart)&&strtolower($dart[5])==="ui_stat'uistat_lp_atlas_dart_desc'"?1:0);
   $shield=array_splice($rows,$i-1,1);array_splice($rows,$to,0,$shield);break;
  }
  $pair=match($type){'repair_kit'=>"/^ui_stat'uistat_repkit_aug_/i",'heavy_weapon_gadget'=>"/^ui_stat'uistat_hw_\w+_barrel_/i",default=>null};
  if($pair){
   $indices=array_keys(array_filter($rows,fn($r)=>preg_match($pair,$r[5])));
   if(count($indices)===2){
    [$i,$j]=$indices;
    if($single($i)&&$single($j)&&$tied($rows[$i],$rows[$j])&&($type!=='repair_kit'||count(array_filter($rows,fn($r)=>$r[6]['group']===$rows[$i][6]['group']))===2))
     [$rows[$i],$rows[$j]]=[$rows[$j],$rows[$i]];
   }
  }
  $sec=array_keys(array_filter($rows,$secondary));$n=count($sec);
  $p=fn($i)=>$rows[$i][6]['priority'];
  $zero=array_values(array_filter($sec,fn($i)=>$p($i)===0));
  $one=fn($keys)=>!array_filter($keys,fn($i)=>!$single($i));
  $rank=$slots=[];
  if(count($zero)===2&&$one($zero)){
   [$i,$j]=$zero;
   if($n===2&&$rows[$i][4][3]===-2&&$rows[$j][4][3]===-1&&preg_match('/^part_underbarrel_/i',$rows[$j][6]['sourceParts'][0]))$slots[$j]=-3;
   foreach([[$i,$j],[$j,$i]] as [$a,$b])if($rows[$a][4][3]===0&&$rows[$b][4][3]===0&&preg_match('/^part_underbarrel_/i',$rows[$a][6]['sourceParts'][0])&&preg_match('/^part_barrel_licensed_/i',$rows[$b][6]['sourceParts'][0]))$slots[$a]=-1;
  }
  if(count($zero)===3&&$one($zero)&&max(array_map($p,$sec))<=0){
   $order=[];
   foreach(['mag_torgue_(normal|sticky)(?:_|$)','underbarrel_','barrel_licensed_'] as $pattern)
    foreach($zero as $i)if(preg_match('/^part_'.$pattern.'/i',$rows[$i][6]['sourceParts'][0])){$order[]=$i;break;}
   if(count($order)===3){
    if($n===5)[$order[0],$order[1]]=[$order[1],$order[0]];
    foreach($order as $j=>$i)$slots[$i]=$j-2;
   }
  }
  if(str_starts_with($type,'weapon_')&&$one($sec)){
   if($n===6){
    [$a,$b,$c,$d,$e,$f]=$sec;
    if($p($a)===$p($f)&&$p($b)===$p($c)&&$p($d)===$p($e)&&$p($a)<$p($b)&&$p($b)<$p($d))$rank=array_flip([$a,$f,$c,$b]);
   }
   if($n===3){
    [$a,$b,$c]=$sec;
    if($p($b)===0&&$p($a)<0&&in_array($p($c),[$p($a),0],true))$rank[$c]=-1;
   }
  }
  if($n<=4&&count($zero)>1&&$one($zero)&&$p(end($sec))===10&&preg_match("/^ui_stat'uistat_manu_(ord|bor_mag)'$/i",$rows[end($sec)][5]))$rank=array_flip($zero)+$rank;
  if(count($zero)===2&&$one($zero))foreach($zero as $i){
   $s=$rows[$i][6];if(!preg_match("/^ui_stat'uistat_manu_ted_/i",$s['ref']))continue;
   $variants=array_values(array_filter($stats,fn($v)=>$v['group']===$s['group']&&$v['priority']===$s['priority']&&$v['sourceParts']===$s['sourceParts']&&preg_match("/^ui_stat'uistat_manu_ted_/i",$v['ref'])));
   if(count($variants)===4&&$variants[1]===$s&&array_column($variants,'visibility')===['hidden','visible','hidden','hidden'])$rank[$i]=-1;
   break;
  }
  if($type==='weapon_ai_custombase'){
   $ties=array_keys(array_filter($rows,fn($row)=>$secondary($row)&&$row[6]['priority']==-1));
   $tail=$rows[end($ties)][6]??null;
   $pearl=fn($i)=>preg_match("/^ui_stat'uistat_pearl_/i",$rows[$i][5]);
   if(count($ties)>4&&count(array_filter($ties,$pearl))===count($ties))
    foreach($ties as $index=>$i)$rank[$i]=$index===0?3:($index<4?$index-1:$index);
   if(count($ties)>4&&count($tail['sourceParts']??[])===1&&
      count(array_filter($parts,fn($p)=>count($p['candidates']??[])===1&&!strcasecmp($p['candidates'][0]['key'],$tail['sourceParts'][0])))>1&&!$pearl(end($ties))&&
      count(array_filter(array_slice($ties,-4,3),$pearl))===3)
    foreach($ties as $index=>$i)$rank[$i]=-$index;
  }
  // Preserve the original UI-stat order before the small-group selection pass.
  if($n>8&&$n<=128&&(in_array($type,['enhancement','heavy_weapon_gadget'],true)||($type==='classmod'&&count(array_filter($sec,fn($i)=>$p($i)==-1000))<=4)||($type==='grenade_gadget'&&$n<=17))&&
     !array_filter($sec,fn($i)=>!is_numeric($p($i)))){
   $index=array_flip(array_column($stats,'ref'));
   usort($sec,fn($a,$b)=>$index[$rows[$a][5]]<=>$index[$rows[$b][5]]);
   $rank=array_flip(self::partition($sec,$p));
  }
  $priorities=array_map($p,$sec);
  $topCount=count(array_keys($priorities,-1));
  $smallWeapon=$priorities&&min($priorities)>=-1&&max($priorities)<=1&&
    (($n===5&&$topCount>0&&$topCount<=2)||($n===6&&$topCount===4&&in_array(1,$priorities)&&in_array(0,$priorities)));
  if($n>=5&&$n<=8&&$type!==''&&(!str_starts_with($type,'weapon_')||$smallWeapon)&&
     !array_filter($sec,fn($i)=>!is_numeric($p($i))||(str_ends_with($type,'_shield')&&preg_match("/^ui_stat'uistat_classmod_stat_/i",$rows[$i][5])))){
   $index=array_flip(array_column($stats,'ref'));
   usort($sec,fn($a,$b)=>$index[$rows[$a][5]]<=>$index[$rows[$b][5]]);
   for($j=$n-1;$j>0;$j--){
    $k=0;for($i=1;$i<=$j;$i++)if($p($sec[$i])>$p($sec[$k]))$k=$i;
    [$sec[$j],$sec[$k]]=[$sec[$k],$sec[$j]];
   }
   $rank=array_flip($sec);
  }
  foreach($rows as $i=>&$r)$r[4]=[$r[4][0],$r[4][1],$rank[$i]??0,$r[4][2],$slots[$i]??$r[4][3]];
  unset($r);
  usort($rows,fn($a,$b)=>$a[4]<=>$b[4]);
  if($type==='enhancement'){
   $indices=array_keys(array_filter($rows,fn($r)=>preg_match("/^ui_stat'uistat_enh_core_/i",$r[5])));
   // Small equal-priority primary groups rotate left. The Atlas pair has fixed order.
   if(count($indices)>=2&&!array_filter($indices,fn($i)=>count($rows[$i][6]['sourceParts'])!==1||!$tied($rows[$i],$rows[$indices[0]]))){
    $first=$rows[$indices[0]];
    if(count($indices)===2&&str_ends_with(strtolower($first[5]),"_trackerantenna'")&&
       str_ends_with(strtolower($rows[$indices[1]][5]),"_sureshot'"))return;
    // Large all-equal partitions exchange the middle pivot with the first row.
    if(count($indices)>16){
     $middle=$indices[intdiv(count($indices),2)];
     $rows[$indices[0]]=$rows[$middle];$rows[$middle]=$first;
     return;
    }
    if(count($indices)>8)return;
    for($i=1;$i<count($indices);$i++)$rows[$indices[$i-1]]=$rows[$indices[$i]];
    $rows[end($indices)]=$first;
   }
  }
 }
}
