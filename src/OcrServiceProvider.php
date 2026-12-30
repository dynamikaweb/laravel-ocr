<?php

namespace DynamikaSolucoesWeb\Ocr;

use Illuminate\Support\ServiceProvider;

class OcrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ocr.php', 'ocr');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/ocr.php' => config_path('ocr.php')], 'ocr-config');
        }
    }
}
