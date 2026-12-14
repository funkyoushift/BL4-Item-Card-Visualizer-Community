<?php
declare(strict_types=1);
final class Expression {
 private array $t=[],$vars=[];
 private int $i=0;
 private bool $bad=false;
 private function __construct(private Closure $attr,private Closure $table,private bool $single){}
 static function run(mixed $input,Closure $attr,Closure $table,bool $single=false):?float {
  $f=is_string($input)?$input:($input->formula??null);
  if(!is_string($f)||strlen($f)>1024)return null;
  $p=new self($attr,$table,$single);
  foreach($input->variables->variablevalues->pairs??$input->variablevalues->pairs??[] as $v)
   $p->vars[strtolower($v->key)]=$v->value->value??null;
  preg_match_all('~\d+(?:\.\d*)?(?:[eE][+-]?\d+)?|\.\d+|[a-z_]\w*|&&|\|\||==|!=|<=|>=|[!<>()+*/-]|\S~i',$f,$m);
  $p->t=$m[0];if(count($p->t)>160)return null;
  $v=$p->parse(1);
  return !$p->bad&&$p->i===count($p->t)&&is_finite($v)?$v:null;
 }
 private function primary():float{
  $x=$this->t[$this->i++]??'';
  if($x==='+'||$x==='-')return ($x==='-'?-1:1)*$this->primary();
  if($x==='!'){$v=$this->primary();return is_finite($v)?(float)($v==0):NAN;}
  if($x==='('){$v=$this->parse(1);if(($this->t[$this->i++]??'')!==')')$this->bad=true;return $v;}
  if(is_numeric($x))return (float)$x;
  if(strtolower($x)==='attr'&&($this->t[$this->i]??'')==='('){
   $this->i++;$name=$this->t[$this->i++]??'';
   if(preg_match('/^[a-z_]\w*$/i',$name)&&($this->t[$this->i++]??'')===')')return ($this->attr)("attribute'".$name."'")??NAN;
   $this->bad=true;return NAN;
  }
  $b=$this->vars[strtolower($x)]??null;
  if(($b->type??null)==='Int'&&!is_bool($b->value)&&is_scalar($b->value)&&preg_match('/^-?\d+$/',(string)$b->value)&&abs((float)$b->value)<=9007199254740991)return (float)$b->value;
  if(($b->type??null)==='Attribute')return is_string($b->value??null)?(($this->attr)($b->value)??NAN):NAN;
  if(($b->type??null)==='DataTable')return is_object($b->value??null)?(($this->table)($b->value)??NAN):NAN;
  $this->bad=true;return NAN;
 }
 private const PREC=['||'=>1,'&&'=>2,'=='=>3,'!='=>3,'<'=>3,'>'=>3,'<='=>3,'>='=>3,'+'=>4,'-'=>4,'*'=>5,'/'=>5];
 private function parse(int $min):float{
  $x=$this->primary();if($this->single)$x=f32($x);$compared=false;
  while(($prec=self::PREC[$op=$this->t[$this->i]??'']??0)>=$min){
   if($prec===3){if($compared)$this->bad=true;$compared=true;}
   if($prec<3)$compared=false;
   $this->i++;$y=$this->parse($prec+1);
   if($prec<=2){
    $decisive=$op==='||';
    $x=(is_finite($x)&&($x!=0)===$decisive)||(is_finite($y)&&($y!=0)===$decisive)?(float)$decisive:
       (is_finite($x)&&is_finite($y)?(float)!$decisive:NAN);
   }elseif($prec===3&&(!is_finite($x)||!is_finite($y)))$x=NAN;
   else $x=(float)match($op){'+'=>$x+$y,'-'=>$x-$y,'*'=>$x*$y,'/'=>fdiv($x,$y),'=='=>$x==$y,'!='=>$x!=$y,'>'=>$x>$y,'<'=>$x<$y,'<='=>$x<=$y,'>='=>$x>=$y};
   if($this->single)$x=f32($x);
  }
  return $x;
 }
}

