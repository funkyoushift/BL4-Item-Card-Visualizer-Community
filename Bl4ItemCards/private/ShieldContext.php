<?php
declare(strict_types=1);
final class ShieldContext {
 function __construct(private array $r){}
 function bodies():array{
  $defs=[...$this->r['roots'],...$this->r['parents'],...array_filter($this->r['parts'],fn($p)=>isset($p->inv_comp))];
  $slot=false;
  foreach($defs as $d){
   foreach($d->parttypes??[] as $s)if(strtolower($s)==='body')$slot=true;
   foreach($d->parttypeselectionrules->pairs??[] as $s)if(strtolower($s->key??'')==='body')$slot=true;
  }
  if(!$slot)return [];
  $scopes=[$this->r['type']];
  foreach($this->r['roots'] as $d)if(isset($d->serialindex->index))$scopes[]=(string)$d->serialindex->index;
  $found=[];
  foreach($this->r['model']['parts'] as $i=>$row){
   if(!in_array($row['scope'],$scopes,true)||!isset($this->r['parts'][$i]->body))continue;
   $found[]=$row['scope'].':'.strtolower($row['candidates'][0]['key']);
  }
  return array_map(fn($id)=>explode(':',$id,2)[1],array_keys(array_count_values($found),1,true));
 }
 function projectedSegments(?bool &$paired=null,?bool &$partial=null):?int{
  $m=$this->r['model'];
  $partial=$m['composition']['unresolved']==='No encoded composition';
  if($m['inventory']['unresolved']||(!$partial&&$m['composition']['unresolved'])||
    array_filter($m['parts'],fn($p)=>count($p['candidates'])!==1)||array_filter($this->r['aspects'],fn($a)=>$a['unresolved']))return null;
  $pre=$post=$bases=[];$body=null;
  foreach($this->r['inputs'] as $e){
   if($e['attribute']!=="attribute'shield_segments'")continue;
   $part=strtolower($e['part']);
   if($e['operation']==='OverrideBaseValue'){
    if($part==='part_unique_hydrowerks'&&$e['tableCell']==='absent'&&$e['cookedValue']===null){$partial=true;continue;}
    $bases[]=$e['cookedValue'];
    if(str_starts_with($part,'part_body_'))$body=$e;
   }elseif(!preg_match('/^part_ra_armor_segment_(primary|secondary)$/',$part))return null;
   elseif($e['operation']==='PreAdd'&&$e['sourceAttribute']==="attribute'shield_ra_armor_segment_value'")$pre[]=$part;
   elseif($e['operation']==='PostAdd'&&$e['cookedValue']==1)$post[]=$part;
   else return null;
  }
  sort($pre);sort($post);
  if($pre!==$post)return null;
  $primary=count(array_filter($post,fn($k)=>str_ends_with($k,'_primary')));
  $paired=$primary>0&&$primary<count($post);
  if($body)$partial=$m['composition']['unresolved']==='No encoded composition';
  if($partial&&!$paired)return null;
  $slots=['primary'=>0,'secondary'=>0];
  foreach($m['parts'] as $part)
   if(preg_match('/^part_(?:eng|unv|ra)_.*_(primary|secondary)$/i',$part['candidates'][0]['key']??'',$matches))
    $slots[strtolower($matches[1])]++;
  $bonus=$paired?$primary*(max($slots)>128?1:2):count($post);
  $n=$body?$body['cookedValue']:(count(array_unique($bases))===1?$bases[0]:null);
  return $n!==null&&$n>=0&&floor($n)==$n?(int)$n+$bonus:null;
 }
 function segments(array $inputs):?float{
  $base=[];$additional=[];
  if(count($inputs)===2){
   $chain=array_column($this->r['model']['inventory']['chain'],'key');
   $root=strtolower(end($chain));
   $defaults=array_values(array_filter($inputs,fn($a)=>strtolower($a['part'])===$root&&$a['operation']==='OverrideBaseValue'));
   foreach($inputs as $a)if($a['operation']==='OverrideBaseValue'&&($a['tableCell']??null)==='absent'&&
    ($a['explicit']->columnname??null)==='ArmorSegments'&&str_starts_with(strtolower($a['explicit']->datatable??''),"gbx_ue_data_table'unique_shield_armor_")&&
    count($defaults)===1&&($v=$defaults[0]['cookedValue'])>0&&floor($v)==$v)return $v;
  }
  foreach($inputs as $r){
   if($r['operation']==='OverrideBaseValue'){
    $v=$r['cookedValue']??$r['baseCandidate'];
    if($v===null)return null;
    if($r['cookedValue']===null&&isset($r['postScale'])){
     if(!is_numeric($r['postScale']))return null;
     $v*=(float)$r['postScale'];
    }
    $base[]=[$r['part'],$v];
   }else $additional[]=$r;
  }
  if(!$base)return null;
  $v=$base[0][1];$agree=count(array_unique(array_column($base,1),SORT_REGULAR))===1;
  if(count($base)===1&&floor($v)==$v&&!array_filter($additional,fn($r)=>$r['operation']!=='ScaleMultiply')){
   foreach($additional as $r){
    $scale=$r['cookedValue']??$r['baseCandidate'];if($scale===null)return null;
    $v*=$scale;
   }
   return ceil($v)===floor($v+0.5)&&$v>=0?ceil($v):null;
  }
  if(!$additional&&count($base)===2){
   $keys=array_column($this->r['model']['inventory']['chain'],'key');
   $bodies=$this->bodies();
   $body=array_values(array_filter($base,fn($a)=>in_array(strtolower($a[0]),$bodies,true)));
   $defaults=array_filter($base,fn($a)=>strtolower($a[0])===strtolower(end($keys)));
   if(count($defaults)===1&&count($body)===1&&$body[0][1]>=0&&floor($body[0][1])==$body[0][1])return $body[0][1];
  }
  if(!$agree||floor($v)!=$v)return null;
  if(!$additional&&$v>0)return $v;
  if(count($additional)===2){
   $by=array_column($additional,null,'operation');$pre=$by['PreAdd']??null;$post=$by['PostAdd']??null;
   if($pre&&$post&&strtolower($pre['part'])==='part_ra_armor_segment_secondary'&&$pre['part']===$post['part']&&
    $pre['sourceAttribute']==="attribute'shield_ra_armor_segment_value'"&&($post['cookedValue']??$post['baseCandidate'])==1)return $v+1;
  }
  return null;
 }
 function paired(array $r,array $inputs,bool $project=false):bool{
  if(!preg_match('/^part_(unv_capacity|eng_recharge_rate|eng_recharge_delay)_secondary$/',$r['part'],$m))return false;
  $tag=$m[1];
  if($r['sourceAttribute']!=="attribute'shield_".$tag."_value'"||!in_array($r['operation'],[null,'ScaleMultiply'],true))return false;
  $peers=array_filter($inputs,fn($other)=>$r['operation']===$other['operation']&&$r['sourceAttribute']===$other['sourceAttribute']);
  if($project&&(count($peers)===4||($tag==='unv_capacity'&&count($peers)>4&&$this->largeEnergyPair()))&&count(array_filter($peers,fn($x)=>$x['part']==='part_'.$tag.'_primary'))*2===count($peers))return true;
  return count($peers)===2&&in_array('part_'.$tag.'_primary',array_column($peers,'part'),true)&&count($this->slots($tag))===2;
 }
 private function slots(string $tag):array{
  return array_column(array_filter($this->r['aspects'],fn($a)=>($a['value']->augment->tag??null)===$tag),'part');
 }
 function largeEnergyPair():bool{
  $slots=$this->slots('unv_turtle');
  return in_array('part_unv_turtle_primary',$slots,true)&&in_array('part_unv_turtle_secondary',$slots,true)&&
   max(array_map('count',$this->augmentSlots()))>128;
 }
 private function augmentSlots():array{
  $lists=['primary'=>[],'secondary'=>[]];
  foreach($this->r['aspects'] as $a){
   $tag=$a['value']->augment->tag??null;
   if($tag&&preg_match('/_(primary|secondary)$/',$a['part'],$m))$lists[$m[1]][]=$tag;
  }
  return $lists;
 }
 private function missesPair(string $tag):bool{
  foreach($this->augmentSlots() as $list){
   $n=count($list)%256;
   if($n>128||!in_array($tag,array_slice($list,0,$n),true))return true;
  }
  return false;
 }
 function largeCapacity():bool{
  $counts=$caps=['primary'=>0,'secondary'=>0];
  foreach($this->r['aspects'] as $a){
   $tag=$a['value']->augment->tag??null;
   if(!$tag||!preg_match('/_(primary|secondary)$/',$a['part'],$m))continue;
   $counts[$m[1]]++;
   if($tag==='unv_capacity')$caps[$m[1]]++;
  }
  return min($counts)>128&&$caps['primary']>2&&$caps['primary']===$caps['secondary'];
 }
 function magnitude(string $ref,bool $display=false,bool $project=false,bool $overflow=false,bool $largeEnergy=false):?float{
  $f=$this->r['formula'];$resolver=$f->resolver($ref);
  if(!str_ends_with($resolver->structtype??'',".InventoryAugmentAttributeValueResolver'"))return null;
  $tag=$resolver->augmenttag??'';$idx=$resolver->augmentindex??0;
  if(!preg_match('/^(eng|unv|ra)_/',$tag,$m)||!in_array((string)$idx,['0','1'],true)&&!($display&&$idx==2&&in_array($tag,['unv_adaptive','unv_pinpoint'],true)))return null;
  $slots=$this->slots($tag);$p=$s=false;
  if($display){
   if(array_filter($this->r['aspects'],fn($a)=>$a['unresolved']))return null;
   $families=match($m[1]){'ra'=>['armor_shield'],'eng'=>['energy_shield'],default=>['energy_shield','armor_shield']};
   if(!array_intersect($families,array_map('strtolower',array_column($this->r['roots'],'inv'))))return null;
   if($tag==='unv_adaptive')$slots=array_column(array_filter($this->r['aspects'],fn($a)=>($a['value']->augment->tag??null)===$tag&&strtolower($a['value']->augment->adaptresistanceattribute??'')==="attribute'shield_unv_adaptive_value'"),'part');
   if($tag==='ra_armor_segment'&&$idx==0&&count($slots)===1){
    $adds=array_values(array_filter($this->r['inputs'],fn($e)=>$e['part']===$slots[0]&&$e['operation']==='PostAdd'&&
     $e['attribute']==="attribute'shield_segments'"&&($e['explicit']->datatable??null)==="gbx_ue_data_table'Shield_Augment_Armor'"&&($e['explicit']->rowname??null)==='ArmorExtraSegment'));
    if(count($adds)===1&&$adds[0]['cookedValue']!==null)return $adds[0]['cookedValue'];
   }
  }
  $overflow=($overflow||($largeEnergy&&$this->missesPair($tag)))&&in_array($tag,['unv_capacity','unv_turtle'],true);
  foreach($slots as $part){if(str_ends_with($part,'_primary'))$p=true;if(str_ends_with($part,'_secondary'))$s=true;}
  if(!$slots||(count($slots)!==(int)$p+(int)$s&&(!$project||(!$overflow&&!($largeEnergy&&$tag==='unv_capacity'&&count(array_filter($slots,fn($s)=>str_ends_with($s,'_primary')))*2===count($slots))&&$tag!=='unv_turtle'&&$p&&$s&&count($slots)>4))))return null;
  $rows=[];
  foreach($this->r['aspects'] as $a)if(in_array($a['part'],$slots,true)){
   $addr=$a['value']->attributeeffecttemplate->modifiervalue->datatablevalue??null;
   if(strtolower($addr->datatable??'')==="gbx_ue_data_table'shield_augment_init'")$rows[$addr->rowname??'']=true;
  }
  if(count($rows)!==1)return null;
  $family=['eng'=>'Energy','unv'=>'Universal','ra'=>'Armor'][$m[1]];
  $row=array_key_first($rows);$second=$idx==1;
  if($display){
   if($tag==='ra_nova'&&$row!=='MiniNova')return null;
   if($tag==='ra_missile_swarm'){
    if($row!=='MicroMissleSwarm')return null;
    $row='MissileSwarm';$second=$idx==0;
   }
   if($tag==='unv_mag_refresh_booster'&&$row==='MagRefresh')$row='MagBooster';
   if($tag==='unv_pinpoint'){if($idx>0)$row.='_1';$second=$idx==2;}
   elseif($idx==2)$row.='_2';
  }
  $cell=$f->lookup((object)['datatable'=>"gbx_ue_data_table'Shield_Augment_".$family."'",
   'rowname'=>$row,'columnname'=>'augment_'.($p&&$s?($overflow?'secondary':'both'):($p?'primary':'secondary')).($second?'_2':'')]);
  return is_string($cell->value??null)&&is_numeric($cell->value)?(float)$cell->value:null;
 }
}
