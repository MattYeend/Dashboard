<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | Sent on every help centre response. It is off by default in the local
    | environment because the Vite dev server needs its own origin and a
    | websocket.
    |
    */

    'csp_enabled' => env('HELP_CENTRE_CSP_ENABLED', env('APP_ENV') !== 'local'),

    /*
    |--------------------------------------------------------------------------
    | Inline styles
    |--------------------------------------------------------------------------
    |
    | The layout has an inline <style> block and @fonts may add more, so inline
    | styles are allowed by default. Scripts stay locked to the request nonce
    | either way. Set this to false once every inline <style> carries the
    | nonce, and inline styles will be blocked too.
    |
    */

    'csp_style_unsafe_inline' => env('HELP_CENTRE_CSP_STYLE_UNSAFE_INLINE', true),

    'csp_style_sources' => [],

    'csp_font_sources' => [],

];
