<?php
declare(strict_types=1);
class GdSurface {
 protected const ROOT=__DIR__.'/';
 protected const ART='item_card/assets/ui_art_assets/';
 protected GdImage $im;
 protected array $assets=[],$spec;
 protected int $s;
 protected function start(int $height,int $scale,bool $webp=false):void{
  if(!in_array($scale,[1,2],true)||$height<1||$height>6000||$height*850*$scale*$scale>14000000)throw new LengthException();
  // Truecolor canvas plus GD's PNG working copy, scanlines, assets and output buffers.
  $raw=trim(ini_get('memory_limit'));
  if($raw!=='-1'){
   if(!preg_match('/^([0-9]+)\s*([KMG]?)$/iD',$raw,$m))throw new LengthException();
   $limit=(int)$m[1]*match(strtoupper($m[2])){'K'=>1024,'M'=>1048576,'G'=>1073741824,default=>1};
   $pixels=850*$height*$scale*$scale;
   if(memory_get_usage(true)+($webp?32:9)*$pixels+18*1048576>$limit)throw new LengthException();
  }
  $this->s=$scale;$this->im=imagecreatetruecolor(850*$scale,$height*$scale);
  imagefilledrectangle($this->im,0,0,850*$scale,$height*$scale,0x142530);
 }
 protected function xy($n):int{return (int)round($this->s*$n);}
 protected function box($x,$y,$w,$h,$color):void{
  imagefilledrectangle($this->im,$this->xy($x),$this->xy($y),$this->xy($x+$w)-1,$this->xy($y+$h)-1,$color);
 }
 protected function asset(?string $file,?int $tint=null, float $opacity=1):?GdImage{
  if(!$file||!preg_match('~^[a-z0-9_/-]+\.png$~iD',$file))return null;
  $file=strtolower($file);$id="$file|$tint|$opacity";
  if(isset($this->assets[$id]))return $this->assets[$id];
  static $art=null,$get=null;
  if(!$art){
   $art=new PDO('sqlite:'.__DIR__.'/art.sqlite',null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
   $get=$art->prepare('SELECT bytes FROM art WHERE name=?');
  }
  $get->execute([$file]);$bytes=$get->fetchColumn();$get->closeCursor();
  if($bytes===false)return null;
  $im=imagecreatefromstring($bytes);
  if(!$im)return null;
  $tile=preg_match('~/item_card_(primary_stat_background|secondary_stat_background|dps_backing)\.png$~',$file,$match);
  if($tile||$tint!==null||$opacity<1){
   imagepalettetotruecolor($im);imagealphablending($im,false);
   $tint??=0xffffff;
   $red=($tint>>16)&255;$green=($tint>>8)&255;$blue=$tint&255;
   for($y=0;$y<imagesy($im);$y++)for($x=0;$x<imagesx($im);$x++){
    $c=imagecolorat($im,$x,$y);
    if($tile&&($c>>24)<127){
     $alpha=127/ (127-($c>>24));
     $c=($c&0x7f000000)|($match[1]==='primary_stat_background'?0x147088:
       (min(255,(int)round((($c>>16)&255)*$alpha))<<16)|(min(255,(int)round((($c>>8)&255)*$alpha))<<8)|min(255,(int)round(($c&255)*$alpha)));
    }
    $a=127-(int)round((127-($c>>24))*$opacity);
    imagesetpixel($im,$x,$y,($a<<24)|(intdiv((($c>>16)&255)*$red,255)<<16)|(intdiv((($c>>8)&255)*$green,255)<<8)|intdiv(($c&255)*$blue,255));
   }
  }
  if(count($this->assets)>=64)array_shift($this->assets);
  return $this->assets[$id]=$im;
 }
 protected function sprite(?string $file,$x,$y,$w,$h,bool $fit=false,?int $tint=null,float $alpha=1,bool $grey=false):bool{
  $im=$this->asset($file,$tint,$alpha);if(!$im)return false;
  if($grey){$im=imagecrop($im,['x'=>0,'y'=>0,'width'=>imagesx($im),'height'=>imagesy($im)]);imagefilter($im,IMG_FILTER_GRAYSCALE);}
  $iw=imagesx($im);$ih=imagesy($im);
  if($fit){$ratio=min($w/$iw,$h/$ih);$x+=($w-$iw*$ratio)/2;$y+=($h-$ih*$ratio)/2;$w=$iw*$ratio;$h=$ih*$ratio;}
  return imagecopyresampled($this->im,$im,$this->xy($x),$this->xy($y),0,0,$this->xy($w),$this->xy($h),$iw,$ih);
 }
 protected function slice(string $file,$x,$y,$w,$h,$ex,$ey,?int $tint=null,$sy=.49,$right=null,$opacity=1,bool $grey=false):void{
  $im=$this->asset($file,$tint,$opacity);if(!$im)return;
  if($grey){
   // Preserve the cached color source for the other rows.
   $im=imagecrop($im,['x'=>0,'y'=>0,'width'=>imagesx($im),'height'=>imagesy($im)]);
   imagefilter($im,IMG_FILTER_GRAYSCALE);
  }
  $iw=imagesx($im);$ih=imagesy($im);$a=(int)($iw*.49);$b=(int)($ih*$sy);
  $sx=[0,$a,$iw-$a,$iw];$sy=[0,$b,$ih-$b,$ih];
  $dx=array_map($this->xy(...),[$x,$x+$ex,$x+$w-($right??$ex),$x+$w]);
  $dy=array_map($this->xy(...),[$y,$y+$ey,$y+$h-$ey,$y+$h]);
  for($i=0;$i<3;$i++)for($j=0;$j<3;$j++){
   $dw=$dx[$i+1]-$dx[$i];$dh=$dy[$j+1]-$dy[$j];
   if($dw>0&&$dh>0)imagecopyresampled($this->im,$im,$dx[$i],$dy[$j],$sx[$i],$sy[$j],$dw,$dh,$sx[$i+1]-$sx[$i],$sy[$j+1]-$sy[$j]);
  }
 }
 protected static function font($style):string{return self::ROOT.'industry-'.$style.'.ttf';}
 protected static function advance(string $text,int $size,string $style='medium'):float{
  static $metrics=null;
  $metrics??=json_decode(file_get_contents(__DIR__.'/font-advances.json'),true,512,JSON_THROW_ON_ERROR);
  $font=$metrics[$style];$prev='';$sum=0;
  foreach(preg_split('//u',$text,-1,PREG_SPLIT_NO_EMPTY) as $c){
   if(!isset($font['single'][$c]))return self::width($text,$size,$style);
   $sum+=$font['single'][$c]+($prev!==''?($font['pairs'][$prev.$c]??0):0);
   $prev=$c;
  }
  return $sum*$size;
 }
 protected static function width(string $t,$size,$style='medium'):int{
  if($t==='')return 0;
  $b=imagettfbbox($size*.75,0,self::font($style),$t);return $b[2]-$b[0];
 }
 protected function text($t,$x,$y,$size,$color,$style='medium',$align='left',$limit=820):void{
  $w=self::width($t,$size,$style);
  if($w>$limit){$size*=$limit/$w;$w=$limit;}
  $x-=match($align){'center'=>$w/2,'right'=>$w,default=>0};
  imagettftext($this->im,$size*.75*$this->s,0,$this->xy($x),$this->xy($y),$color,self::font($style),$t);
 }
 protected function signature(int $y,string $brand,bool $pearl):void{
  $this->spec['letters']+=[
   'F'=>'M0 0H20L18 5H6V9H17L16 14H6V22H0Z',
   'U'=>'M0 0H6V17H14V0H20V18L16 22H4L0 18Z',
   'N'=>'M0 0H6L14 12V0H20V22H14L6 10V22H0Z',
   'G'=>'M3 0H20L18 5H6V17H14V14H10V9H20V22H3L0 19V3Z',
   'Z'=>'M0 0H20V5L8 17H20L18 22H0V17L12 5H0Z',
   'X'=>'M0 0H7L10 6L13 0H20L14 11L20 22H13L10 16L7 22H0L6 11Z',
   'W'=>'M0 0H5L6 13L9 5H11L14 13L15 0H20L18 22H13L10 15L7 22H2Z',
   'C'=>'M3 0H20L18 5H6V17H20L18 22H3L0 19V3Z',
   'K'=>'M0 0H6V8L13 0H20L11 10L20 22H13L6 13V22H0Z',
   'L'=>'M0 0H6V17H20L18 22H0Z',
   'E'=>'M0 0H20L18 5H6V9H17L16 13H6V17H20L18 22H0Z',
   'O'=>'M3 0H17L20 3V19L17 22H3L0 19V3ZM6 5V17H14V5Z'
  ];
  $collab=$brand!=='MATTMAB';
  $pitch=$collab?17.5:21.5*.93;
  $x=675-($collab?(strlen($brand)-2)*$pitch+18-7*21.5*.93:0);
  foreach(str_split($brand) as $index=>$letter){
   if($letter===' '){$x+=9;continue;}
   $ink=$collab&&$index===8?0x69c7ce:0xb4cdd3;
   preg_match_all('/([MLHVZ])(\d+)?(?: (\d+))?/',$this->spec['letters'][$letter],$ops,PREG_SET_ORDER);
   $cut=false;$polygon=[];
   foreach($ops as $op){
    if($op[1]==='Z'){
     imagefilledpolygon($this->im,$polygon,$cut?($collab&&$pearl?0x123441:0x244456):$ink);$cut=true;$polygon=[];continue;
    }
    if($op[1]!=='V')$a=(int)$op[2];
    if($op[1]!=='H')$b=(int)($op[3]??$op[2]);
    $polygon[]=$this->xy($x+$a*($collab?.78:.93)-$b*.18);$polygon[]=$this->xy($y+$b);
   }
   $x+=$pitch;
  }
  $this->text('ITEM CARD VISUALIZER',672,$y+35,11,0xa6bec9,'demi','left',144);
 }
}
