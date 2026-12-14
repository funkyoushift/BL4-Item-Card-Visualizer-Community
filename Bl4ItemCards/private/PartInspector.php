<?php
declare(strict_types=1);
final class PartInspector {
 private static function address(?object $value):?array{
  return $value?array_intersect_key((array)$value,array_flip(['datatable','rowname','columnname'])):null;
 }
 static function project(array $r,array $trace):array{
  $m=$r['model'];$parts=$m['parts'];$inherited=[];
  $parents=[...$m['inventory']['chain'],...$m['composition']['parents']];
  foreach($parents as $origin=>$p)$inherited[]=['origin'=>$origin,'candidates'=>[$p],'block'=>null,'kind'=>$origin<count($r['roots'])?'Inventory':'Composition'];
  $next=count($parents);
  foreach($parts as &$part)$part['origin']=count($part['candidates'])===1?$next++:null;
  unset($part);
  for($j=$next-count($parents);$j<count($r['parts']);$j++){
   $def=(array)$r['parts'][$j];
   $inherited[]=['origin'=>$next++,'block'=>null,'candidates'=>[['key'=>reset($def),'layer'=>null]],'kind'=>'Implicit'];
  }
  $modifierInputs=$aspects=[];
  foreach($r['inputs'] as $i=>$row){
   $input=array_intersect_key($row,array_flip(['origin','part','attribute','operation','sourceAttribute','postScale','useModeMask','cookedValue','tableCell','templateChanged']));
   $input['proposed']=self::address($row['proposed']);
   if($row['templateChanged'])$input['explicit']=self::address($row['explicit']);
   if($row['baseCandidate']!==null)$input['baseFormula']=['candidate'=>$row['baseCandidate']];
   $input['reasons']=array_map(fn($key)=>'Unresolved inheritance · '.$key,$row['unresolvedParents']);
   if(isset($trace[$i]))$input['operationEvidence']=$trace[$i];
   $modifierInputs[]=$input;
  }
  foreach($r['aspects'] as $a){
   $v=$a['value'];$data=[];
   foreach($v->statmodifiers??[] as $point){
    $p=$point->modifiervalue??null;
    $data['statmodifiers'][]=['stattagname'=>$point->stattagname??null,'modifiervalue'=>[
     'constant'=>$p->constant??null,'datatablevalue'=>self::address($p->datatablevalue??null)]];
   }
   if(isset($v->behavior->structtype)){
    $data['behavior']=['structtype'=>$v->behavior->structtype];
    $data['usemodetag']=$v->usemodetag??null;
   }
   if($data||$a['unresolved'])$aspects[]=['origin'=>$a['origin'],'part'=>$a['part'],'value'=>(object)$data,'unresolved'=>$a['unresolved']];
  }
  return compact('parts','inherited','modifierInputs','aspects');
 }
}
