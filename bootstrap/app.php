<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

if (class_exists('Illuminate\Foundation\Configuration\ApplicationBuilder')) {
    return Application::configure(basePath: dirname(__DIR__))
        ->withRouting(
            api: __DIR__.'/../routes/api.php',
        )
        ->withCommands(\App\Console\Kernel::COMMANDS)
        ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            // ENABLE_BACKGROUND_JOBS=false leaves the schedule empty, as in the
            // other backends, so only one backend runs the shared jobs.
            if (config('app.background_jobs')) {
                \App\Console\Kernel::defineSchedule($schedule);
            }
        })
        ->withMiddleware(function (Middleware $middleware) {
            $middleware->append(\App\Http\Middleware\AuthenticateSession::class);
        })
        ->withExceptions(function (Exceptions $exceptions) {
            //
        })->create();
}

$app = new Application(
    $_ENV['APP_BASE_PATH'] ?? dirname(__DIR__)
);

if (class_exists('App\Http\Kernel')) {
    $app->singleton(
        Illuminate\Contracts\Http\Kernel::class,
        App\Http\Kernel::class
    );
}

if (class_exists('App\Console\Kernel')) {
    $app->singleton(
        Illuminate\Contracts\Console\Kernel::class,
        App\Console\Kernel::class
    );
}

if (class_exists('App\Exceptions\Handler')) {
    $app->singleton(
        Illuminate\Contracts\Debug\ExceptionHandler::class,
        App\Exceptions\Handler::class
    );
}

return $app;
