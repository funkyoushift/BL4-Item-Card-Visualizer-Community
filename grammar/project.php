<?php
// Keep raw source separate from the local, card-only projection.
function projectSerial(string $text):array{
 static $names=null,$reverse=[];
 if($names===null){
  $names=json_decode(file_get_contents(__DIR__.'/names.json'),true,512,JSON_THROW_ON_ERROR);
  foreach($names as $id=>$name){
   $key=str_contains((string)$id,':')?explode(':',$id)[0].':'.$name:$name;
   $reverse[$key]=array_key_exists($key,$reverse)?null:(string)$id;
  }
 }
 $lookup=static fn($key)=>$reverse[strtolower($key)]??throw new InvalidArgumentException('unknown or ambiguous '.$key);
 if(strlen($text)>16384||!preg_match('/^[-A-Za-z0-9_".,{}\[\]: |\t\r\n]+$/D',$text))throw new InvalidArgumentException('syntax');
 $chunks=preg_split('/\|\s*\|/',trim($text));
 if(count($chunks)!==2||!str_ends_with($chunks[1],'|'))throw new InvalidArgumentException('boundary');
 [$h,$p]=$chunks;
 if(!preg_match('/^("\w+"|\d+),\s*0(?:,\s*(.+))?$/D',$h,$start))throw new InvalidArgumentException('header');
 $root=$start[1][0]==='"'?$lookup(trim($start[1],'"')):$start[1];
 $fields=$seen=$parts=[];$level=1;
 foreach(isset($start[2])?preg_split('/\|\s*/',$start[2]):[] as $field){
  if(!preg_match('/^("\w+"|\d+),\s*(\d+)$/D',$field,$m)||(int)$m[2]>2147483647)throw new InvalidArgumentException('field');
  $k=strtolower(trim($m[1],'"'));
  $code=['gs'=>1,'ws'=>2,'wb'=>3,'at'=>4,'ts'=>5,'dc'=>6,'lk'=>7,'id'=>8,'ft'=>9,'bb'=>10][$k]??(ctype_digit($k)?(int)$k:0);
  if($code<1||$code>10||(isset($seen[$code])&&!in_array($code,[1,2,3],true)))throw new InvalidArgumentException('unknown or duplicate key');
  $seen[$code]=true;$fields[]=[$m[1],$m[2]];
  if($code===1)$level=(int)$m[2];
 }
 $omitted=[];$symbolic=$start[1][0]==='"';
 $payload=substr($p,0,-1);
 $inline=preg_match('/^((?:\s*"[\w.]+")+)\s+("\w+\.",.*)$/D',$payload,$m);
 if($inline)$payload=$m[1].'|'.$m[2];
 if(preg_match('/^((?:\s*"\.\w+")+),(\s*"[\w.]+".*)$/D',$payload,$m)){$omitted[]=$m[2];$payload=$m[1];}
 $segments=preg_split('/\||(?<=\})\s*(?="\w+\.",)/',$payload);
 foreach($segments as $i=>$seg){
  $seg=trim($seg);$scope=null;
  if(preg_match('/^"(\w+)\.",\s*/',$seg,$d)){$scope=$lookup($d[1]);$seg=substr($seg,strlen($d[0]));}
  if(!$seg)throw new InvalidArgumentException('empty');
  preg_match_all('/"[\w.]*"|\{[^{}]*\}|\d+|\S/',$seg,$tokens);
  foreach($tokens[0] as $pos=>$t){
   if(preg_match('/^\{\d+(?::(?:\d+|\[\d+(?: \d+)*\]))?\}$/D',$t)){
    if($symbolic&&preg_match('/^\{\d+\}$/D',$t)){$omitted[]=$t;continue;}
    $parts[]=$t;continue;
   }
   if($scope===$root&&ctype_digit($t)&&(int)$t<=65535){$omitted[]=$t;continue;}
   if(!preg_match('/^"[\w.]+"$/D',$t))throw new InvalidArgumentException('part');
   $pair=explode('.',trim($t,'"'));$ns=$scope;
   if(count($pair)===2&&(!$scope||($pair[0]===''&&$scope===$root))){
    if($pair[0]===''&&!$symbolic){$omitted[]=$t;continue;}
    $owner=array_shift($pair);$ns=$owner===''?$root:$lookup($owner);
   }
   if(!$ns||count($pair)!==1||$pair[0]==='')throw new InvalidArgumentException('scope');
   $id=$lookup($ns.':'.$pair[0]);
   if(str_starts_with(strtolower($pair[0]),'comp_')&&count($parts)>1&&$pos===count($tokens[0])-1&&$t===$tokens[0][0]&&!preg_grep('/^"\w+\.\w+"$/D',$tokens[0],PREG_GREP_INVERT)){$omitted[]=$t;continue;}
   $parts[]='{'.($ns===$root?explode(':',$id)[1]:$id).'}';
  }
  if(!$scope&&!($inline&&$i===0)&&$i+1<count($segments)){
   if(!$parts)throw new InvalidArgumentException('empty');
   foreach($tokens[0] as $token)if(!preg_match('/^"[\w.]+"$|^\{\d+\}$/D',$token))throw new InvalidArgumentException('uncertain termination');
   array_push($omitted,...array_slice($segments,$i+1));break;
  }
 }
 if(!$parts||($symbolic&&preg_match('/^\s*\{[^}]+:\[/',$p)&&str_contains($p,'".')))throw new InvalidArgumentException('unverified composition');
 if(in_array($root,['28','230','462'],true)||!$fields||count($parts)>1024||!isset($names[$root]))throw new InvalidArgumentException('bounds');
 return ['source'=>$text,'fields'=>$fields,'parts'=>$parts,'omitted'=>$omitted,'projection'=>$root.', 0, 1, '.$level.'|| '.implode(' ',$parts).'|'];
}

