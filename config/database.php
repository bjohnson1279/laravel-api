<?php
return [
 'default' => env('DB_CONNECTION', 'pgsql'),
 'connections' => [
  'authentication' => ['driver'=>'pgsql','url'=>env('AUTH_DATABASE_URL'),'charset'=>'utf8','prefix'=>'','search_path'=>'public','sslmode'=>'prefer'],
  'worker' => ['driver'=>'pgsql','url'=>env('WORKER_DATABASE_URL'),'charset'=>'utf8','prefix'=>'','search_path'=>'public','sslmode'=>'prefer'],
  'pgsql' => [
   'driver' => 'pgsql', 'url' => env('DATABASE_URL'), 'host' => env('DB_HOST', 'postgres'),
   'port' => env('DB_PORT', '5432'), 'database' => env('DB_DATABASE'),
   'username' => env('DB_USERNAME'), 'password' => env('DB_PASSWORD'),
   'charset' => 'utf8', 'prefix' => '', 'prefix_indexes' => true,
   'search_path' => 'public', 'sslmode' => 'prefer',
  ],
 ],
];
