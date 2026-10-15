<?php
return ['driver' => 'file', 'files' => storage_path('framework/sessions'),
 'lifetime' => 120, 'cookie' => 'servicing_crm_session', 'path' => '/',
 'http_only' => true, 'same_site' => 'lax', 'secure' => env('SESSION_SECURE_COOKIE', false)];
