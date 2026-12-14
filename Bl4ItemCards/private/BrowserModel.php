<?php
declare(strict_types=1);
final class BrowserModel {
 public static function identityFor(array $r):array{
  return self::identity($r,json_decode(file_get_contents(__DIR__.'/card-maps.json'),true,512,JSON_THROW_ON_ERROR));
 }
 private static function identity(array $r,array $maps,?string &$projection=null):array{
  $type=$manufacturer=$rarity=$fallback=null;
  foreach($r['roots'] as $root){
   $key=strtolower($root->inv??'');
   if($key==='weapon_ai_custombase'||isset($maps['typeLabels'][$key]))$type=$key;
   if(!empty($root->manufacturer))$manufacturer=$root->manufacturer;
  }
  $id=preg_match("/^manufacturer'([^']+)'$/i",$manufacturer??'',$m)?strtolower($m[1]):'';
  $parts=array_values(array_filter($r['parts'],fn($p)=>isset($p->inv_comp)));
  foreach([count($parts)===1?$parts[0]:null,...$r['parents']] as $p){
   if(!$fallback&&preg_match('/^(?:base_)?comp_\d+_(common|uncommon|rare|epic|legendary|pearlescent)$/i',$p->inv_comp??'',$m))$fallback=$m[1];
   if(!$rarity&&preg_match("/^rarity'\d+_([^']+)'$/i",$p->rarity??'',$m))$rarity=$m[1];
  }
  if(count($parts)>1&&count($parts)===count($r['identityParents']??[])){
   $choices=[];
   foreach($parts as $k=>$part){
    $chain=$r['identityParents'][$k];
    if($chain===null)break;
    $choices[]=self::identity(['roots'=>$r['roots'],'parents'=>$chain,'parts'=>[$part]],$maps)['rarity'];
   }
   if(count($choices)===count($parts)&&count(array_unique($choices))===1)$rarity=$choices[0];
   elseif(count(array_filter($choices))===count($parts))$projection=$choices[0];
  }
  $rarity??=$fallback;
  return ['type'=>$type,'typeLabel'=>match($type){'weapon_ai_custombase'=>$type,'weapon_sm'=>'Submachine Gun','heavy_weapon_gadget'=>'Heavy Gun Ordnance',default=>$maps['typeLabels'][$type]??null},'manufacturer'=>$maps['manufacturerLabels'][$id]??null,'rarity'=>$rarity?ucfirst(strtolower($rarity)):null];
 }
 private static function red(array $stats,array $r,bool $class):?string{
  $red=array_values(array_filter($stats,fn($s)=>strtolower($s['group']??'')==="ui_stat_group'redtext'"&&$s['visibility']!=='hidden'));
  if(!$red)return null;
  foreach($red as $s)if($s['visibility']!=='visible'||!$s['display'])return 'Unresolved';
  if(count(array_unique(array_column($red,'display')))===1)return $red[0]['display'];
  // Identical serialized class bodies can yield different native tie winners.
  if($class)foreach($red as $row)if(str_starts_with(strtolower($row['ref']),"ui_stat'uistat_cm_"))return 'Unresolved';
  if(count($red)===2&&is_numeric($red[0]['priority'])&&is_numeric($red[1]['priority'])&&$red[0]['priority']!=$red[1]['priority'])
   return $red[$red[0]['priority']<$red[1]['priority']?0:1]['display'];
  if(count($red)>8)return 'Unresolved';
  $refs=array_column($red,'ref');$ordered=[];
  foreach($r['aspects'] as $a){
   if($a['unresolved'])return 'Unresolved';
   foreach($a['value']->uistatstoinclude??[] as $ref)if(in_array($ref,$refs,true))$ordered[]=$ref;
  }
  $min=min(array_column($red,'priority'));
  return !array_diff($refs,$ordered)&&array_slice($refs,0,2)===array_slice($ordered,0,2)&&$red[0]['priority']===$min&&$red[1]['priority']===$min?$red[1]['display']:'Unresolved';
 }
 static function make(array $r,array $name,array $tiles,array $stats,Presentation $ui):array{
  static $maps=null;
  $maps??=json_decode(file_get_contents(__DIR__.'/card-maps.json'),true,512,JSON_THROW_ON_ERROR);
  $identity=self::identity($r,$maps,$projection);
  $properties=[['label'=>'Name','display'=>$name['name']??'Unresolved']];
  foreach($r['model']['parts'] as $part){
   if(count($part['candidates'])!==1||strtolower($part['candidates'][0]['key'])!=='part_07_damage_amp_03_penetrator')continue;
   foreach(['customvalue2'=>'Damage taken increase','customvalue1'=>'Damage amp duration'] as $column=>$label){
    $address=(object)['datatable'=>"gbx_ue_data_table'grenademod_augment_init'",'rowname'=>'DamageAmp_Penetrator','columnname'=>$column];
    $value=$r['formula']->numeric($address,$r['formula']->lookup($address));
    if($value===null)continue;
    $properties[]=compact('label','value')+['display'=>$column==='customvalue2'?round($value*100).'%':$value.'s','source'=>'DamageAmp_Penetrator.'.$column,'status'=>'calculated'];
   }
   break;
  }
  if(!empty($name['titleProjection'])){
   $estimate=$name['titleProjection'];
   $properties[0]=['label'=>'Name','display'=>'≈'.$estimate,'estimate'=>$estimate,'resolution'=>'estimated',
    'status'=>'unresolved','assumption'=>$name['titleReason']];
  }
  if(!$name['name']&&!empty($name['heavyEstimate'])){
   $estimate=$name['heavyEstimate'];
   $properties[0]=['label'=>'Name','display'=>'≈'.$estimate,'estimate'=>$estimate,'resolution'=>'estimated',
    'status'=>'unresolved','assumption'=>!empty($name['localHeavy'])?'Uses the local heavy barrel title over an imported accessory at equal priority. Prefix precedence is uncertain.':(!empty($name['barrelProjection'])?'Uses the last named barrel and local body modifiers. Repeated modifiers may suppress the prefix.':'Uses sorted body slots and outer accessory letters. Repeated body modifiers may suppress the prefix.')];
  }
  if(!$name['name']&&!empty($name['gearEstimate'])){
   $estimate=$name['gearEstimate'];
   $properties[0]=['label'=>'Name','display'=>'≈'.$estimate,'estimate'=>$estimate,'resolution'=>'estimated',
    'status'=>'unresolved','assumption'=>'Uses ranked titles in part order and category prefix rules. Mixed titles and repeated prefixes may change the result.'];
  }
  if(!$name['name']&&!empty($name['classEstimate'])){
   $estimate=$name['classEstimate'];
   $properties[0]=['label'=>'Name','display'=>'≈'.$estimate,'estimate'=>$estimate,'resolution'=>'estimated',
    'status'=>'unresolved','assumption'=>'Uses the first class body skill table and highest priority title. Mixed composition or capped skill precedence is uncertain.'];
  }
  if(!$name['name']&&!empty($name['grenadeEstimate'])){
   $estimate=$name['grenadeEstimate'];
   $properties[0]=['label'=>'Name','display'=>'≈'.$estimate,'estimate'=>$estimate,'resolution'=>'estimated',
    'status'=>'unresolved','assumption'=>'Uses title priority, then aspect priority, and three stat prefixes in swap-removal order. Mixed title and prefix priorities are uncertain.'];
  }
  if(!$name['name']&&!empty($name['weapon']['estimate'])){
   $estimate=$name['weapon']['estimate'];
   $properties[0]=['label'=>'Name','display'=>'≈'.$estimate,'estimate'=>$estimate,'resolution'=>'estimated',
    'status'=>'unresolved','assumption'=>!empty($name['weapon']['damageWord'])?'Assumes the stacked damage multipliers meet the damage threshold alongside the critical damage bonus. Unknown scales are treated as neutral for naming only.':(!empty($name['weapon']['intrinsicShield'])&&!empty($name['weapon']['mixedLicense'])?'Omits the shield prefix because only the barrel supplies the shield tag. Licensing precedence is uncertain.':(!empty($name['weapon']['mixedLicense'])?'Omits the licensed prefix because a Jakobs accessory competes with other magazine or selector tags. Prefix precedence is uncertain.':'Ranked title and available prefixes only. Prefix eligibility or title order is uncertain.'))];
  }
  foreach($tiles as $t){
   if($identity['type']==='classmod')continue;
   $label=match($t['label']){'Total healing'=>'Healing','Initial healing'=>'Instant Heal','Healing over time'=>'Heal Over Time',default=>$t['label']};
   $properties[]=['label'=>$label,'display'=>$t['preview']??$t['text']??'Unresolved','full'=>$t['full'],'value'=>$t['value']??null,'status'=>$t['resolved']?'calculated':'unresolved']+
    array_intersect_key($t,['resolution'=>true,'projectiles'=>true,'estimate'=>true,'assumption'=>true]);
  }
  array_push($properties,...$ui->banners($r,$identity['type']));
  $red=self::red($stats,$r,$identity['type']==='classmod');
  // Keep class flavor in the inspector when a weapon has one distinct barrel line.
  if($red==='Unresolved' && (str_starts_with($identity['type']??'','weapon_')||($identity['type']??'')==='heavy_weapon_gadget')){
   $primary=[];$foreign=[];
   foreach($stats as $stat){
    if(strtolower($stat['group']??'')!=="ui_stat_group'redtext'"||$stat['visibility']==='hidden')continue;
    if($stat['visibility']!=='visible'||empty($stat['display'])){$primary=[];break;}
    if(str_starts_with(strtolower($stat['ref']),"ui_stat'uistat_cm_"))$foreign[]=$stat;
    else $primary[]=$stat;
   }
   if($foreign && count($primary)===1 && array_filter($primary[0]['sourceParts']??[],fn($p)=>str_starts_with(strtolower($p),'part_barrel_')))
    $red=$primary[0]['display'];
  }
  $extra=[];
  if($red!==null&&$red!=='Unresolved'){
   $tied=array_values(array_filter($stats,fn($s)=>strtolower($s['group']??'')==="ui_stat_group'redtext'"&&$s['visibility']!=='hidden'));
   if(count($tied)>=2&&count($tied)<=8&&$tied[1]['display']===$red&&$tied[0]['display']!==$red&&
      !array_filter($tied,fn($s)=>$s['visibility']!=='visible'||!$s['display']||!is_numeric($s['priority'])||$s['priority']<$tied[0]['priority'])&&
      $tied[0]['priority']===$tied[1]['priority']&&array_filter(array_slice($tied,1),fn($s)=>in_array('part_predatordrone',array_map('strtolower',$s['sourceParts']??[]),true))){
    $red='≈'.$tied[0]['display'];$extra=['source'=>$tied[0]['ref'],'status'=>'estimated','resolution'=>'estimated','assumption'=>'Estimates the first tied flavor line when Predator Drone competes with other parts. Native ordering is uncertain.'];
   }
  }
  if($red==='Unresolved' && !empty($identity['type'])){
   $group=array_values(array_filter($stats,fn($s)=>strtolower($s['group']??'')==="ui_stat_group'redtext'"&&$s['visibility']!=='hidden'));
   $n=count($group);
   if($n>=2&&!array_filter($group,fn($s)=>$s['visibility']!=='visible'||empty($s['display'])||!is_numeric($s['priority']??null))){
    $priorities=array_column($group,'priority');$min=min($priorities);
    $winner=$identity['type']==='classmod'&&$n<5?null:($n<=8?($priorities[0]==$min&&$priorities[1]==$min?$group[1]:null):((max($priorities)==$min||($n<=11&&$priorities[0]==$min&&$priorities[intdiv($n,2)]==$min))?$group[intdiv($n,2)]:null));
    $ordinary=false;
    if($identity['type']==='classmod'&&$n<5&&max($priorities)==$min){
     $bodies=[];$family=null;
     foreach($group as $row){
      if(!preg_match("/^ui_stat'uistat_cm_(robo|srn|pld|exo|grav)_legendary_l(0[1-4])_redtext'$/i",$row['ref'],$match)
         ||($family!==null&&$family!==$match[1]))break;
      $family=$match[1];$bodies[$match[2]]=$row;
     }
     ksort($bodies);
     $ordinary=count($bodies)===$n&&in_array(implode(',',array_keys($bodies)),['01,02','01,02,03','01,02,04'],true);
     if($ordinary)$winner=$bodies['02'];
    }
    if(!$winner&&$n<=8&&max($priorities)!=$min){
     $work=$group;
     for($end=$n-1;$end>0;$end--){
      $high=0;
      for($j=1;$j<=$end;$j++)if($work[$j]['priority']>$work[$high]['priority'])$high=$j;
      [$work[$high],$work[$end]]=[$work[$end],$work[$high]];
     }
     $winner=$work[0];
    }
    if(!$winner&&$identity['type']==='classmod'&&$n<5&&max($priorities)==$min&&
       array_filter($group,fn($s)=>!preg_match("/^ui_stat'uistat_cm_(robo|srn|pld|exo|grav)_legendary_l(0[1-4])_redtext'$/i",$s['ref']))){
     $raids=preg_grep("/_raid\d+_redtext'/i",array_column($group,'ref'));
     $pairBeforeRaid=$n===3&&count($raids)===1&&preg_match("/^ui_stat'uistat_cm_(robo|srn|pld|exo|grav)_legendary_l0[1-4]_redtext'$/i",$group[0]['ref'],$family)
       &&preg_match("/^ui_stat'uistat_cm_".$family[1]."_legendary_l0[1-4]_redtext'$/i",$group[1]['ref'])
       &&preg_match("/^ui_stat'uistat_cm_".$family[1]."_legendary_raid[0-9]+_redtext'$/i",$group[2]['ref']);
     if($pairBeforeRaid||!$raids||preg_grep("/_dlc\d+_redtext'/i",array_column($group,'ref')))$winner=$group[1];
     elseif(count($raids)===1&&$n===2)foreach($group as $s)if(preg_match("/_l02_redtext'/i",$s['ref']))$winner=$s;
    }
    if(!$winner&&$n>8&&$priorities[intdiv($n,2)]==$min&&count(array_filter($priorities,fn($p)=>$p!=$min))===1)$winner=$group[intdiv($n,2)];
    // Mirror the minimum partition of the JS flavor estimate.
    if(!$winner&&$n>8&&($n%2||$priorities[intdiv($n,2)]!=$min||$priorities[intdiv($n,2)-1]!=$min)){
     $work=$group;
     while(count($work)>8){
      $mid=intdiv(count($work),2);
      [$work[0],$work[$mid]]=[$work[$mid],$work[0]];
      $left=1;$right=count($work)-1;
      while($left<=$right){
       while($left<=$right&&$work[$left]['priority']<=$work[0]['priority'])$left++;
       while($right>0&&$work[$right]['priority']>=$work[0]['priority'])$right--;
       if($left<$right)[$work[$left],$work[$right]]=[$work[$right],$work[$left]];
      }
      if(!$right){$work=[$work[0]];break;}
      $work[0]=$work[$right];$work=array_slice($work,0,$right);
     }
     for($end=count($work)-1;$end>0;$end--){
      $high=0;
      for($j=1;$j<=$end;$j++)if($work[$j]['priority']>$work[$high]['priority'])$high=$j;
      $work[$high]=$work[$end];
     }
     $winner=$work[0];
    }
    if($winner){
     $red='≈'.$winner['display'];
     $extra=['source'=>$winner['ref'],'status'=>'estimated','resolution'=>'estimated','assumption'=>$ordinary?'Estimated from tied legendary body descriptions in the same class. Body order alone does not establish flavor priority.':'Tied flavor text uses visible UI-stat order. Repeated parts may change the winner.'];
    }
   }
  }
  if($red!==null && in_array($identity['type']??null,['weapon_ar','grenade_gadget'],true)){
   $tied=array_values(array_filter($stats,fn($s)=>strtolower($s['group']??'')==="ui_stat_group'redtext'"&&$s['visibility']!=='hidden'));
   if(count($tied)>=3&&count($tied)<=8&&!array_filter($tied,fn($s)=>$s['visibility']!=='visible'||!$s['display']||
      !is_numeric($s['priority'])||$s['priority']!=$tied[0]['priority'])&&in_array($red,[$tied[1]['display'],'≈'.$tied[1]['display']],true)){
    $pair=implode('/',array_map(fn($s)=>count($s['sourceParts']??[])===1?strtolower($s['sourceParts'][0]):'',array_slice($tied,0,2)));
    if($identity['type']==='weapon_ar'?$pair==='part_barrel_02_plasmacoil/part_barrel_coldshoulder':
       in_array($pair,['body_flare/part_barb','part_vla_waterfall/part_predatordrone'],true)){
     $red='≈'.$tied[0]['display'];
     $extra=['source'=>$tied[0]['ref'],'status'=>'estimated','resolution'=>'estimated','assumption'=>'Estimated from tied flavor sources that retained their line under order reversal. Other combinations may differ.'];
    }
   }
  }
  if(($extra['resolution']??null)==='estimated' && in_array($identity['type']??null,['weapon_ps','grenade_gadget'],true)){
   $rows=array_values(array_filter($stats,fn($s)=>strtolower($s['group']??'')==="ui_stat_group'redtext'"&&$s['visibility']!=='hidden'));
   if(count($rows)>=3&&count($rows)<=8&&!array_filter($rows,fn($s)=>$s['visibility']!=='visible'||!$s['display']||!is_numeric($s['priority']))){
    $min=min(array_column($rows,'priority'));
    $low=array_values(array_filter($rows,fn($s)=>$s['priority']===$min));
    $keys=array_map(fn($s)=>count($s['sourceParts']??[])===1?strtolower($s['sourceParts'][0]):'',$low);
    $j=array_search('part_vla_waterfall',$keys,true);
    if($j!==false&&$j<=1&&($keys[$j+1]??null)==='part_predatordrone'){
     $red='≈'.$low[$j]['display'];$extra['source']=$low[$j]['ref'];
     $extra['assumption']='Estimates Waterfall over a competing Predator Drone. Imported flavor priority is uncertain.';
    }
   }
  }
  if($red!==null)$properties[]=['label'=>'Red text','display'=>$red]+$extra;
  if(!$identity['rarity']&&$projection)$properties[]=['label'=>'Rarity','display'=>'≈'.$projection,
   'estimate'=>$projection,'resolution'=>'estimated','status'=>'unresolved','value'=>null,'assumption'=>'Uses the first inherited composition rarity for display only. Mixed scaling remains uncertain.'];
  $firmware=$ui->firmware($r);
  foreach($firmware as &$f){
   // Native firmware widget casing differs from the localization fallback.
   $f['name']=match($f['name']){'Goojfc'=>'GOOJFC','Bullets To Spare'=>'Bullets to Spare',default=>$f['name']};
   $key=explode("'",$f['ref'])[1];
   $f['icon']=$maps['firmware'][$key]??($key==='fw_raid1_skillcraft'?$maps['raidBadge']:null);
  }unset($f);
  $count=count($firmware);
  if($count>1&&!array_filter($firmware,fn($fw)=>empty($fw['name']))){
   $selected=$firmware[$count===2?0:intdiv($count,2)];
   $properties[]=['label'=>'Firmware','display'=>'≈'.$selected['name'],'estimate'=>$selected['name'],
    'resolution'=>'estimated','value'=>null,'status'=>'unresolved','source'=>$selected['ref'],'assumption'=>'Estimated card label from distinct firmware order. Uses the first of two or the middle of a larger group. Equipped bonuses are unknown.'];
  }
  $bonuses=[];
  $slots=empty($name['skills']['bonuses'])?[]:require __DIR__.'/EmptySkillSlots.php';
  $passiveIcons=empty($name['skills']['bonuses'])?[]:require __DIR__.'/PassiveIcons.php';
  foreach($name['skills']['bonuses']??[] as $b)$bonuses[]=(isset($slots[$b['key']])&&!isset($b['presentation']->name)&&!isset($passiveIcons[$b['key']])?['emptyCoordinate'=>true,'sourceParts'=>$b['sourceParts'],'nodeType'=>'None']:[])+['key'=>$b['key']??null,'points'=>$b['points'],'maxRank'=>$b['skillNode']->maxProgressPoints??null,'presentation'=>['name'=>$b['presentation']->name??null,'icon'=>$b['presentation']->icon??$passiveIcons[$b['key']]??null]];
  $selection=[];
  if($identity['type']==='classmod'){
   $refs=[];
   foreach($stats as $stat)if(strtolower($stat['group']??'')==="ui_stat_group'text'"&&
     str_starts_with(strtolower($stat['ref']),"ui_stat'uistat_cm_")&&$stat['visibility']!=='hidden')
    $refs[$stat['ref']]=$stat['visibility'];
   if($refs){
    $unique=count($refs)===1&&reset($refs)==='visible';
    $selection['classLegendary']=['status'=>$unique?'resolved':'unresolved',
     'headline'=>$unique?array_key_first($refs):null,'candidates'=>array_keys($refs)];
   }
  }
  return compact('identity','properties')+['presentation'=>$selection+['partialTitle'=>$name['weapon']['partialTitle']??$name['heavyTitle']??null,'firmware'=>$firmware,'titles'=>$name['titles']??[]],
   'classModPassives'=>['bonuses'=>$bonuses],'markupIcons'=>$maps['markupIcons'],'markupTints'=>$maps['markupTints']];
 }
}
