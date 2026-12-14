<?php
declare(strict_types=1);
final class MagazineTile {
 static function resolve(array $r,PrimaryMode $mode,?array $values=null):array{
  $a=$values??$mode->values($r);$m=$r['model'];
  $heat=$a['usesHeatMagazine']??false;
  $x=$a[$heat?"attribute'weapon_shots_to_overheat'":"attribute'weapon_max_loaded_ammo'"]??null;
  $label=$heat?'Shots to overheat':'Magazine';
  if($m['inventory']['unresolved']||$m['composition']['unresolved']||
    array_filter($m['parts'],fn($p)=>count($p['candidates'])!==1)||
    array_filter($r['aspects'],fn($p)=>$p['unresolved'])||
    (!$heat&&in_array('weapon_ai_custombase',array_map('strtolower',array_column($m['inventory']['chain'],'key')),true))||
    $x===null||!is_finite($x)||$x<0)return [$label,null,'Unresolved'];
  if($heat&&($a['heatTile']??0)>0&&ceil($x)!==ceil($a['heatTile']))$x=$a['heatTile'];
  $display=number_format(ceil($x));
  if(!$heat&&$x>=100000)$display=$x>=10000000?number_format($x/1000000).'M':number_format($x/1000).'k';
  return [$label,$x,$display];
 }
}
