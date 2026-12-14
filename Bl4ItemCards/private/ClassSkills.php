<?php
declare(strict_types=1);
final class ClassSkills {
 private PDOStatement $node,$strategy;
 function __construct(PDO $db){
  $this->node=$db->prepare('SELECT node,presentation FROM skill_nodes WHERE identity=?');
  $this->strategy=$db->prepare("SELECT typed FROM definitions WHERE namespace='inv_name_strategy' AND name=? COLLATE NOCASE AND layer=4 LIMIT 2");
 }
 function collect(array $r):array{
  $bonuses=$unresolved=[];
  foreach($r['aspects'] as $a){
   $v=$a['value'];$part=$a['part'];
   if(strtolower($v->structtype??'')!=="asset'/script/oakgame.classmodpassivesaspect'")continue;
   $n=$v->points??null;
   if($a['unresolved']||count($v->passives??[])!==1||!is_numeric($n)||floor((float)$n)!=(float)$n||abs((float)$n)>9007199254740991){
    $unresolved[]=['part'=>$part,'reason'=>'Passive point value or target selection unresolved'];continue;
   }
   $target=$v->passives[0];
   if(!preg_match("/^progress_graph'([^']+)'$/i",$target->progressgraph??'',$match)||empty($target->nodename)){
    $unresolved[]=['part'=>$part,'reason'=>'Passive progress graph or node missing'];continue;
   }
   $graph=$match[1];$node=$target->nodename;$key=strtolower($graph.','.$node);
   if(!isset($bonuses[$key])){
    $this->node->execute([$key]);$data=$this->node->fetch(PDO::FETCH_NUM);
    $bonuses[$key]=compact('key','graph','node')+['points'=>0,'skillNode'=>json_decode($data[0]??'null'),
     'presentation'=>json_decode($data[1]??'null'),'sourceParts'=>[]];
   }
   $bonuses[$key]['points']+=(int)$n;$bonuses[$key]['sourceParts'][]=$part;
  }
  return ['bonuses'=>array_values($bonuses),'unresolved'=>$unresolved];
 }
 private static function choose(array $b,array $indices,array $parts):?int{
  $complete=count($b)===count($indices)&&count(array_unique($indices))===count($b);
  $points=array_column($b,'points');$max=max($points);$first=array_search($max,$points,true);
  $nodes=array_map('strtolower',array_column($b,'node'));$freq=array_count_values($nodes);
  $cap=fn($i)=>$b[$i]['skillNode']->maxProgressPoints??null;
  $one=array_values(array_filter($indices,fn($i)=>$cap($i)===1&&$points[$i]===1));
  $three=array_values(array_filter($indices,fn($i)=>$cap($i)===3&&$points[$i]===3));
  $body=false;$ok=$complete;$rolls=[];
  foreach($b as $i=>$bonus){
   $source=$bonus['sourceParts'];$rolled=array_values(preg_grep('/^passive_/i',$source));
   $body=$body||count(preg_grep('/^leg_body_/i',$source))>0;
   if(!$rolled||$cap($i)!==5||$points[$i]!==count($source)||preg_grep('/^(passive_|leg_body_)/i',$source,PREG_GREP_INVERT))$ok=false;
   if($rolled)$rolls[]=[-count($rolled),array_search($rolled[0],$parts,true),$i];
  }
  if($body&&$ok){sort($rolls);return $rolls[0][2];}
  if($complete&&!$one&&!$three&&str_starts_with($b[$first]['node'],'Trunk -')&&$cap($first)===5){
   $branch=array_values(array_filter($indices,fn($i)=>(str_starts_with($b[$i]['node'],'Branch -')||($max===2&&$points[$i]===$max&&!strcasecmp($b[$i]['graph'],$b[$first]['graph'])))&&$cap($i)===3&&$points[$i]<3&&$points[$i]*5>$max*3));
   if(count($branch)===1)return $branch[0];
  }
  if($one)return count($one)===1?$one[0]:null;
  if($complete&&$max===3&&count($three)>1){
   $distinct=array_values(array_filter($three,fn($i)=>$freq[$nodes[$i]]===1));
   if(count($distinct)===1)return $distinct[0];
   if(count($freq)===count($b)&&in_array($first,$three,true))return $first;
  }
  if(count($three)===1&&$max<=4&&($complete||$three[0]===$first))return $three[0];
  if(!$complete&&$max===3&&count($three)===1)return $first;
  return $three?null:$first;
 }
 function prefix(array $r,string $strategy,array $skills,bool $mixed=false,bool &$estimated=false,bool $coordinates=false,bool $override=false,?bool &$outside=null):?string{
  $b=$skills['bonuses'];
  if(!$b||$skills['unresolved']||!preg_match("/^inv_name_strategy'([^']+)'$/",$strategy,$match))return null;
  $bodies=[];
  foreach($r['aspects'] as $a){
   $v=$a['value'];
   if(!$a['unresolved']&&!empty($v->titlepartlist)&&!empty($v->datatablerowname))$bodies[]=strtolower($v->datatablerowname);
  }
  if(count($bodies)!==1)return null;
  $this->strategy->execute([$match[1]]);$rows=$this->strategy->fetchAll(PDO::FETCH_COLUMN);
  if(count($rows)!==1)return null;
  $s=json_decode($rows[0])->namingstrategy;
  $matches=[];
  foreach($s->bodyandpassivescombinationdata->pairs??[] as $pair)
   if(strtolower($pair->key??$pair->value->bodyname??'')===$bodies[0])$matches[]=$pair->value;
  if(count($matches)!==1)return null;
  $columns=$matches[0]->passives??[];$indices=[];$keys=array_column($b,'key');
  foreach($columns as $column=>$entry){
   $p=$entry->passive??null;
   if(!preg_match("/^progress_graph'([^']+)'$/i",$p->progressgraph??'',$m)||empty($p->nodename))continue;
   $index=array_search(strtolower($m[1].','.$p->nodename),$keys,true);
   if($index!==false)$indices[$column]=$index;
  }
  $i=self::choose($b,array_values($indices),array_column($r['aspects'],'part'));
  $incomplete=count(array_unique($indices))!==count($b)||count($indices)!==count($b);
  $outside=!$indices && count($columns)>0;
  $stack=$indices && count($indices)===count($columns) && count($b)-count($indices)>=2 &&
   !array_filter($indices,fn($idx)=>$b[$idx]['points']>5);
  if($override&&!$stack)return null;
  if($coordinates||$override){
   if(!$incomplete)return null;
   $best=0;$first=PHP_INT_MAX;$seen=[];$result=null;
   foreach($columns as $entry){
    $p=$entry->passive??null;
    if(empty($p->nodename)||!preg_match("/^progress_graph'([^']+)'$/i",$p->progressgraph??'',$m))continue;
    $node=strtolower($p->nodename);if(isset($seen[$node]))continue;$seen[$node]=true;
    $this->node->execute([strtolower($m[1].','.$p->nodename)]);
    $cap=json_decode($this->node->fetchColumn()?:'null')->maxProgressPoints??null;
    if(!($cap>0))continue;
    foreach($b as $order=>$bonus)if(!strcasecmp($p->nodename,$bonus['node'])&&
      ($bonus['points']/$cap>$best||($bonus['points']/$cap===$best&&$order<$first))){
     $first=$order;
     $best=$bonus['points']/$cap;$result=$entry->displayname??null;
    }
   }
   $estimated=$coordinates;return $result;
  }
  if($mixed&&count($indices)===1){
   $single=$b[reset($indices)];
   if($single['points']>($single['skillNode']->maxProgressPoints??INF))return null;
  }
  if(($mixed&&count($indices)>1)||($i===null&&$incomplete&&max(array_column($b,'points'))>=5)){
   $low=[];$one=false;
   foreach($indices as $col=>$idx){
    $cap=$b[$idx]['skillNode']->maxProgressPoints??null;
    if($cap===1&&($mixed||$b[$idx]['points']===1))$one=true;
    if($cap===3&&($mixed?$b[$idx]['points']>=3:$b[$idx]['points']===3))$low[]=$col;
   }
   if(!$one&&count($low)===1){$estimated=true;return $columns[$low[0]]->displayname??null;}
  }
  if($i===null)return null;
  $unit=count($indices)===count($b)&&count(array_unique($indices))===count($b);
  $order=[];
  foreach($b as $n=>$bonus){
   $parts=$bonus['sourceParts'];$rolled=preg_grep('/^passive_/i',$parts);
   if(count($rolled)!==1||count($parts)!==$bonus['points']||preg_grep('/^(passive_|leg_body_)/i',$parts,PREG_GREP_INVERT)){$unit=false;break;}
   $order[$n]=array_search(reset($rolled),array_column($r['aspects'],'part'),true);
  }
  $pool=$b;
  if($unit){asort($order);$pool=array_map(fn($n)=>$b[$n],array_keys($order));}
  if(!$unit)foreach($columns as $entry)if(!strcasecmp($entry->passive->nodename??'',$b[$i]['node']))return $entry->displayname??null;
  // Off-table leader or complete single-point rolls. First matching coordinate supplies the target skill cap.
  if($indices){
   $best=null;$text=null;
   foreach($pool as $bonus)foreach($columns as $entry){
    $p=$entry->passive??null;
    if(strcasecmp($p->nodename??'',$bonus['node']))continue;
    if(!preg_match("/^progress_graph'([^']+)'$/i",$p->progressgraph??'',$m)){$text=null;break 2;}
    $this->node->execute([strtolower($m[1].','.$p->nodename)]);
    $cap=json_decode($this->node->fetchColumn()?:'null')->maxProgressPoints??null;
    if(!($cap>0)){$text=null;break 2;}
    if($best===null||$cap<$best){$best=$cap;$text=$entry->displayname??null;}
    break;
   }
   if($text!==null)return $text;
  }
  return count($indices)===1?($columns[array_key_first($indices)]->displayname??null):null;
 }
}
