<?php
/** QA only. Never load from public/index.php or a production service provider. */
$root=dirname(__DIR__,3);
if(getenv('SIAKAD_OFFLINE_QA')!=='1' || is_file($root.'/bootstrap/cache/config.php')){
    fwrite(STDERR,"QA runtime requires SIAKAD_OFFLINE_QA=1 and no config cache.\n");exit(2);
}
$out=getenv('SIAKAD_QA_DIR')?:sys_get_temp_dir().'/siakad-planner-qa';
if(!str_starts_with($out,DIRECTORY_SEPARATOR))$out=$root.'/'.$out;
if(!is_dir($out))mkdir($out,0700,true);
$database=$out.'/planner_qa.sqlite';
foreach(['APP_ENV'=>'local','APP_DEBUG'=>'false','APP_KEY'=>'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=',
    'APP_URL'=>getenv('SIAKAD_BASE_URL')?:'http://127.0.0.1:8765','DB_CONNECTION'=>'sqlite','DB_DATABASE'=>$database,
    'SESSION_DRIVER'=>'file','SESSION_SECURE_COOKIE'=>'false','CACHE_STORE'=>'file','MAIL_MAILER'=>'array','BCRYPT_ROUNDS'=>'4'] as $key=>$value){putenv("$key=$value");$_ENV[$key]=$value;$_SERVER[$key]=$value;}
chdir($root);require_once $root.'/vendor/autoload.php';require_once __DIR__.'/SqlitePdo.php';
if(!function_exists('mb_split')){function mb_split($pattern,$string,$limit=-1){return preg_split('~'.str_replace('~','\\~',$pattern).'~u',$string,$limit);}}
$app=require $root.'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app['db']->extend('sqlite',function($config,$name){$config['name']=$name;return new \Illuminate\Database\SQLiteConnection(new OfflineSqlitePdo($config['database']),$config['database'],$config['prefix']??'',$config);});
foreach(['sessions','cache','views'] as $dir)if(!is_dir($out.'/'.$dir))mkdir($out.'/'.$dir,0700,true);
$app['config']->set('session.files',$out.'/sessions');$app['config']->set('cache.stores.file.path',$out.'/cache');$app['config']->set('view.compiled',$out.'/views');
$app['config']->set('logging.channels.single.path',$out.'/laravel.log');
return $app;
