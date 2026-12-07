<?php
// Start only with: SIAKAD_OFFLINE_QA=1 php -d ffi.enable=1 -S 127.0.0.1:8765 -t public tools/qa/offline/server.php
if(getenv('SIAKAD_OFFLINE_QA')!=='1'){http_response_code(503);exit('QA runtime is disabled.');}
$public=realpath(dirname(__DIR__,3).'/public');
$path=realpath($public.'/'.ltrim(rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??''),'/'));
if($path && str_starts_with($path,$public.DIRECTORY_SEPARATOR) && is_file($path) && pathinfo($path,PATHINFO_EXTENSION)!=='php')return false;
$app=require __DIR__.'/runtime.php';
$app->handleRequest(\Illuminate\Http\Request::capture());
