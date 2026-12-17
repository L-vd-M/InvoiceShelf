<?php

use Illuminate\Support\Facades\Facade;

return [

    // When true, generated URLs always use APP_URL instead of the request Host header (set in production).
    'pin_host_to_url' => (bool) env('APP_PIN_HOST_TO_URL', false),

    /*
    |--------------------------------------------------------------------------
    | Class Aliases
    |--------------------------------------------------------------------------
    |
    | This array of class aliases will be registered when this application
    | is started. You may add any additional class aliases which should
    | be loaded to the array. For speed, all aliases are lazy loaded.
    |
    */

    'aliases' => Facade::defaultAliases()->merge([
        'Menu' => Lavary\Menu\Facade::class,
    ])->toArray(),

];
