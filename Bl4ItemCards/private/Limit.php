<?php
declare(strict_types=1);
$limitPerMinute=(int)getenv('CARD_PER_MINUTE');
if($limitPerMinute<=0)return;
try{
 $rate=new PDO('sqlite:'.__DIR__.'/limits.sqlite');
 $rate->exec('PRAGMA busy_timeout=1500');
 $rate->exec('CREATE TABLE IF NOT EXISTS limits(slot INTEGER PRIMARY KEY, minute INTEGER, n INTEGER)');
 $s=$rate->prepare('INSERT INTO limits VALUES(?,?,1) ON CONFLICT(slot) DO UPDATE SET n=CASE WHEN minute=excluded.minute THEN n+1 ELSE 1 END, minute=excluded.minute');
 $minute=intdiv(time(),60);
 $slot=1+crc32($_SERVER['REMOTE_ADDR'])%65536;
 $rate->beginTransaction();
 foreach([0=>max(1,(int)(getenv("CARD_GLOBAL_MINUTE")?:300)),$slot=>$limitPerMinute] as $key=>$limit){
  $s->execute([$key,$minute]);
  if($rate->query('SELECT n FROM limits WHERE slot='.$key)->fetchColumn()>$limit){
   $rate->rollBack();header('Retry-After: 60');http_response_code(429);exit;
  }
 }
 $rate->commit();unset($s,$rate);
}catch(Throwable $e){http_response_code(503);exit;}
