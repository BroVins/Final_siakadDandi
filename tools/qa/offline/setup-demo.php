<?php
$app=require __DIR__.'/runtime.php';
if(!in_array('--reset',$argv,true)) {fwrite(STDERR,"Pass --reset to recreate the explicitly isolated planner_qa.sqlite database.\n");exit(2);}
\Illuminate\Support\Facades\Schema::dropAllTables();
foreach(glob(database_path('migrations/*.php')) as $migration)(require $migration)->up();
$app->make(\Database\Seeders\DemoSeeder::class)->setContainer($app)->run();
echo json_encode(['runtime'=>'QA-only SQLite FFI adapter, not native PDO','students'=>\App\Models\Mahasiswa::count(),'catalog'=>\App\Models\Kurikulum::count(),'database'=>$database],JSON_PRETTY_PRINT)."\n";
