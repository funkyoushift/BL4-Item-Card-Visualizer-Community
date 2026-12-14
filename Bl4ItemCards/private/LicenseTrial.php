<?php
declare(strict_types=1);
final class LicenseTrial { public array $tested=[];
 private array $tables=[],$strategies=[];
 private StatPoints $points;
 private ?object $switcher;
 function __construct(private PDO $db,private PrimaryMode $mode){
  $this->points=new StatPoints($db);
  $this->switcher=json_decode($db->query("SELECT payload FROM struct_defaults WHERE name='Struct_Weapon_Dad_UB_AmmoSwitcher_Init'")->fetchColumn()?:'null');
 }
 private static function text($v):?string{return is_string($v)?preg_replace('/^[^,]+,\s*[a-f0-9]{32},\s*/i','',$v):null;}
 private function table(string $key):array{
  if(isset($this->tables[$key]))return $this->tables[$key];
  $q=$this->db->prepare('SELECT DISTINCT variant FROM formula_tables WHERE ref=?');
  $q->execute(["gbx_ue_data_table'".strtolower($key)."'"]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
  if(count($ids)!==1)return [];
  $q=$this->db->prepare('SELECT name,fields FROM formula_rows WHERE variant=? ORDER BY rowid');
  $q->execute($ids);$rows=[];
  foreach($q as $r){
   $cols=[];
   foreach(json_decode($r['fields']) as $k=>$v)$cols[preg_replace('/_\d+_[a-f0-9]{32}$/i','',$k)]=$v;
   $rows[]=[$r['name'],$cols];
  }
  return $this->tables[$key]=$rows;
 }
 private function license(array $r,string $manu,array $titles):?string{
  $tags=$mags=$hits=$fallbacks=[];
  foreach($r['parts'] as $d)foreach($d->addtags??[] as $set)foreach((array)$set as $k=>$_)$tags[strtolower($k)]=true;
  foreach($r['parts'] as $d)if(isset($d->magazine_acc))foreach($d->dependencytags??[] as $set)foreach((array)$set as $k=>$_)if(str_ends_with($k,'_mag'))$tags[strtolower($k)]=true; foreach($r['model']['parts'] as $p){
   $key=$p['candidates'][0]['key'];
   if(preg_match('/^part_mag_/i',$key))$mags[]=$key;
  }
  $rows=$this->table($manu.'_Weapon_LicensedPartPrefix_Table');
  if(!$rows)return null;
  foreach($rows as [$row,$cols]){
   $strip=in_array($cols['use_payload_prefix']??false,[true,'true'],true);
   foreach($cols as $k=>$v){
    $col=strtolower($k);$word=self::text($v);
    if($strip&&$word)$word=preg_replace('/^-/','',$word);
    if(($row==='default'&&($col==='default'||isset($tags[$col])))||($row!=='default'&&isset($tags[$row])&&$col==='default'&&$v!==null))$fallbacks[]=[$row,$col,$word];
    if(isset($tags[$row],$tags[$col]))$hits[]=[$row,$word,$col];
   }
  }
  $this->tested=compact("hits","fallbacks","mags","manu");$single=!$hits&&count($fallbacks)===1&&count($mags)===1;
  $priorities=array_column($titles,'priority');
  $ranked=$single&&$manu==='BOR'&&$fallbacks[0][0]==='jak_barrel_acc'&&count(array_keys($priorities,max($priorities)))===1;
  if(count($titles)>1&&!$ranked&&($manu==='ORD'||(!$hits&&$fallbacks)))return null;
  if($hits){
   $name=null;foreach($hits as [$row,$word])if($row===$hits[0][0])$name=$word;
   return $name;
  }
  if(!$fallbacks)return '';
  $magTags=array_values(preg_grep('/_mag$/',array_keys($tags)));$tag=$magTags[0]??'';
  if($tag==='tor_mag')$mags=preg_grep('/^part_mag_torgue_(normal|sticky)(?:_|$)/i',$mags,PREG_GREP_INVERT);
  if($manu==='DAD'&&$tag==='borg_mag'&&count($mags)===2&&preg_grep('/^part_mag_\d+_borg$/i',$mags)){
   foreach($mags as $i=>$key)if(preg_match('/^part_mag_(?:\d+_)?borg_barrel_\d+$/i',$key)){
    $as=array_filter($r['aspects'],fn($a)=>$a['part']===$key);
    if($as&&!array_filter($as,fn($a)=>$a['unresolved']||($a['value']->inv_aspect??null)!=='magazine_attr_base_values'))unset($mags[$i]);
   }
  }
  $allowed=['JAK'=>['borg_mag','tor_mag','cov_mag'],'DAD'=>['borg_mag','cov_mag','tor_mag'],'BOR'=>['cov_mag','tor_mag'],'TOR'=>['borg_mag','cov_mag'],'ORD'=>['tor_mag']];
  $specific=[];
  foreach($fallbacks as [$row,$col,$word])if($row!=='default'||($single&&$manu==='TED'&&$col==='default')||
   (count($magTags)===1&&count($mags)===1&&$col===$tag&&in_array($tag,$allowed[$manu]??[],true))||
   (in_array($manu,['TED','MAL','VLA'],true)&&$col!=='default'))$specific[]=$word;
  return count($specific)===1?$specific[0]:null;
 }
 private function stat(string $strategy,array $ratios):?string{
  if(!preg_match("/^inv_name_strategy'(namestrat_[a-z]+)'$/",$strategy,$m))return null;
  if(!isset($this->strategies[$strategy])){
   $q=$this->db->prepare("SELECT typed FROM definitions WHERE namespace='inv_name_strategy' AND name=? COLLATE NOCASE AND layer=4 LIMIT 2");
   $q->execute([$m[1]]);$rows=$q->fetchAll(PDO::FETCH_COLUMN);
   if(count($rows)!==1)return null;
   $this->strategies[$strategy]=json_decode($rows[0])->namingstrategy;
  }
  $s=$this->strategies[$strategy];$tiers=$leaders=[];$highest=-INF;
  foreach($s->namingattributethresholds as $row){
   $k=$row->attributename;$x=$ratios[$k]??null;if($x===null||!is_finite($x))continue;
   $pass=fn($t)=>is_numeric($t)&&($t<1?$x<=$t:$x>=$t);
   $second=$k==='CritDamage'&&$row->secondthreshold>1?$x>$row->secondthreshold:$pass($row->secondthreshold);
   $tiers[$k]=$second?2:($pass($row->firstthreshold)?1:0);
  }
  $rows=array_merge($s->singlenames??[],$s->doublenames??[],$s->combinationnames??[]);
  if(!$rows)return null;
  foreach($rows as $row){
   $a=$row->firstattributename;$b=$row->secondattributename??null;
   $confirmed=true;
   foreach($a===$b?[$a=>2]:($b?[$a=>1,$b=>1]:[$a=>1]) as $k=>$need){
    if(!isset($tiers[$k]))$confirmed=false;
    elseif($tiers[$k]<$need)continue 2;
   }
   $word=self::text($row->namepart->partname??null);$p=$row->namepart->priority??null;
   if(!$word||!is_numeric($p))return null;
   if($p>$highest){$leaders=[];$highest=(float)$p;}
   if($p==$highest)$leaders[]=[$a,$b,$word,$confirmed];
  }
  if(!$leaders)return '';
  foreach($leaders as [$a,$b,$word,$confirmed])if($confirmed&&$a===$b&&
   !array_filter($leaders,fn($e)=>!$e[3]||$e[0]!==$a||($e[1]&&($e[1]!==$a||$e[2]!==$word))))return $word;
  return count(array_unique(array_column($leaders,2)))===1&&in_array(true,array_column($leaders,3),true)?$leaders[0][2]:null;
 }

 private function operands(array $r):array{
  $v=$this->mode->values($r);$effects=$mods=[];
  foreach($r['inputs'] as $e)if(($e['useModeMask']??1)&1)$effects[strtolower($e['attribute']??'')][]=$e;
  foreach($r['aspects'] as $a)if((int)($a['value']->usemodebitmask??1)&1)
   foreach($a['value']->statmodifiers??[] as $mod)$mods[]=$mod;
  $crit=0.0;
  foreach($effects["attribute'weapon_damage_modifier_add_critical_hit'"]??[] as $e){
   $x=match($e['operation']){'PreAdd'=>PrimaryMode::operand($e,0),'PostAdd'=>PrimaryMode::operand($e),default=>null};
   if($x===null){$crit=null;break;}$crit+=$x;
  }
  $crit=$this->points->apply($crit,$r,$mods,'critical_damage','Critical_Damage');
  $status=null;$product=1.0;
  foreach($effects["attribute'weapon_damage_modifier_base_status_effect_damage'"]??[] as $e){
   if($e['operation']==='OverrideBaseValue'&&$status===null&&$e['cookedValue']!==null)$status=$e['cookedValue'];
   elseif($e['operation']==='ScaleMultiply'&&($n=PrimaryMode::operand($e,1))!==null)$product*=$n;
   else{$status=null;break;}
  }
  $zoom=null;
  foreach($effects["attribute'weapon_zoom_duration'"]??[] as $e){
   $n=$e['cookedValue'];$s=$this->switcher;$p=$e['proposed'];
   if($s&&$e['tableCell']==='absent'&&strtolower($p->columnname??'')==='zoomduration_scale'&&
    !strcasecmp($r['formula']->lookup($p)->rowStruct??'',"Asset'".$s->package.'.'.$s->struct."'")){
    foreach($s->fields as $field)if(preg_match('/^zoomduration_scale(?:_\d+_[a-f0-9]{32})?$/i',$field->name)){$n=$field->default??null;break;}
   }
   if(!is_numeric($n)||$e['operation']!=='ScaleMultiply'){$zoom=null;break;}
   $zoom=($zoom??1)*$n;
  }
  foreach($mods as $mod)if(preg_match('/ads|zoom/i',$mod->stattagname??'')&&strtolower($mod->stattagname)!=='ads_proficiency')$zoom=null;
  $zoom=$this->points->apply($zoom,$r,$mods,'ads_proficiency','Zoom_Speed',-1);
  return ['heat'=>$v['usesHeatMagazine']?($v['heatRatio']??null):null,'invariant'=>$v['reloadContext']['invariant']??null,'removed'=>$v['reloadContext']['removedBase']??null,'Damage'=>$v["attribute'weapon_damage'"],'FireRate'=>$v['cadence']['rate'],'ReloadSpeed'=>$v['reload'][0],
   'MagSize'=>$v["attribute'weapon_max_loaded_ammo'"],'ElementalPower'=>$status===null?null:$status*$product,
   'Accuracy'=>$v['accuracy']===null?null:1-$v['accuracy']/100,'CritDamage'=>$crit===null?null:1+$crit,'ADSProficiency'=>$zoom];
 }
 static function selectTitle(array $r,array $titles):array{
  if(!$titles)return [];
  $rank=[];$flags=[];$disabled=false;
  foreach($r['aspects'] as $a){
   $v=$a['value'];$disabled=$disabled||in_array($v->bdisableprefixes??null,[true,'true'],true);
   foreach($v->titlepartlist??[] as $ref){
    $k=strtolower($ref);$n=array_search($v->selectionpriority??'Default',['Default','Low','Medium','High','Ultra','Legendary'],true);
    if($n===false)return [];
    $rank[$k]=max($rank[$k]??0,$n);
    $flags[$k][$n][]=in_array($v->bdisableprefixes??null,[true,'true'],true);
   }
  }
  $unique=false;$best=null;
  foreach($titles as $t){
   if(!$t['text']||(count($titles)>1&&$t['priority']===null))return [];
   $score=[$t['priority'],$rank[strtolower($t['ref'])]??0];
   if($score===$best)$unique=false;
   if(!$best||$score>$best){$unique=true;$best=$score;$title=$t['text'];$winner=strtolower($t['ref']);}
  }
  $partialTitle=$unique?$title:null;
  return compact('partialTitle','title','winner','flags','best','disabled');
 }
 function resolve(array $r,array $titles,string $strategy,string $manufacturer):array{
  $manu=["manufacturer'borg'"=>'BOR',"manufacturer'daedalus'"=>'DAD',"manufacturer'jakobs'"=>'JAK',"manufacturer'maliwan'"=>'MAL',
   "manufacturer'order'"=>'ORD',"manufacturer'tediore'"=>'TED',"manufacturer'torgue'"=>'TOR',"manufacturer'vladof'"=>'VLA'][$manufacturer]??null;
  if(!$manu||!$titles)return [];
  $selection=self::selectTitle($r,$titles);if(!$selection)return [];
  ['partialTitle'=>$partialTitle,'title'=>$title,'winner'=>$winner,'flags'=>$flags,'best'=>$best,'disabled'=>$disabled]=$selection;
  if($disabled){
   $winning=$flags[$winner][$best[1]]??[];
   $name=$winning&&!in_array(false,$winning,true)?$title:null;
   return compact('title','name','partialTitle');
  }
  $license=$this->license($r,$manu,$titles);
  $baseline=$r;
  foreach($baseline['aspects'] as &$a){$a['value']=clone $a['value'];$a['value']->statmodifiers=[];}unset($a);
  $baseline['inputs']=array_values(array_filter($r['inputs'],fn($e)=>$e['operation']==='OverrideBaseValue'));
  $now=$this->operands($r);$base=$this->operands($baseline);$ratios=[];
  foreach($now as $k=>$x)if($x!==null&&$base[$k]>0)$ratios[$k]=$x/$base[$k];
  if($now['ADSProficiency']>0)$ratios['ADSProficiency']=$now['ADSProficiency'];
  if($now['removed']>0&&$base['removed']>0)$ratios['ReloadSpeed']=0;
  if($base['invariant']==1&&$now['invariant']>0)$ratios['ReloadSpeed']??=$now['invariant'];
  if($base['heat']==1&&$now['heat']>0)$ratios['MagSize']??=$now['heat'];
  if(!isset($ratios['Damage'],$ratios['FireRate'])){
   $variants=$this->mode->namingVariants($r);
   if($variants){
    $bases=$this->mode->namingVariants($baseline);
    foreach(['Damage','FireRate'] as $field){
     if(isset($ratios[$field]))continue;
     $common=null;
     foreach($variants as $id=>$candidate){
      $den=$bases[$id][$field]??null;
      if(!($den>0)||$candidate[$field]===null)continue 2;
      $ratio=f32($candidate[$field]/$den);
      if(!is_finite($ratio)||($common!==null&&$common!==$ratio))continue 2;
      $common=$ratio;
     }
     $ratios[$field]=$common;
    }
   }
  }
  $prefix=$this->stat($strategy,$ratios);
  $name=$license!==null&&!str_starts_with($license,'-')&&$prefix!==null&&($prefix!==''||($license&&count($titles)===1))?
   implode(' ',array_filter([$license,$prefix,$title])):null;
  return compact('name','title','partialTitle','license','prefix','ratios');
 }
}
