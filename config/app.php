<?php
return [
 'name' => env('APP_NAME', 'Servicing CRM'),
 'env' => env('APP_ENV', 'local'),
 'debug' => (bool) env('APP_DEBUG', false),
 'background_jobs' => filter_var(env('ENABLE_BACKGROUND_JOBS', true), FILTER_VALIDATE_BOOLEAN),
 'url' => env('APP_URL', 'http://localhost:3181'),
 'timezone' => 'UTC', 'locale' => 'en', 'fallback_locale' => 'en',
 'faker_locale' => 'en_US', 'key' => env('APP_KEY'),
 'cipher' => 'AES-256-CBC',
];
