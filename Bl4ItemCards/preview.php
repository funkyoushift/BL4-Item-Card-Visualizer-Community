<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/private/Limit.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='POST'||($_SERVER['CONTENT_TYPE']??'')!=='application/json'){
 http_response_code(400);exit('{"error":"Expected JSON POST"}');
}
try{
 require_once __DIR__.'/private/Investigations.php';
 $body=file_get_contents('php://input',false,null,0,32769);
 if(strlen($body)>32768)throw new InvalidArgumentException();
 $s=json_decode($body,true,4,JSON_THROW_ON_ERROR)['serial']??null;
 if(!is_string($s))throw new InvalidArgumentException();

 echo json_encode(Investigations::evaluate($s),JSON_THROW_ON_ERROR);
}catch(Throwable $e){
 http_response_code(422);echo '{"error":"Invalid or unsupported serial"}';
}
