<?php

/*
 * Where the app reads its content, and with which credential. The variables are the same
 * in every Coho SDK, so one deployment's serve an app in any language.
 *
 * Set a preview token to read dev or a branch, live through Coho; or a delivery URL, with
 * its key, to read released content. Not both: they read different content.
 */

return [

    // Always. The ref is a tag or an environment such as prod; with a preview token, a
    // branch, or an environment pointing at one such as dev.
    'project' => env('COHO_PROJECT'),
    'ref' => env('COHO_REF'),

    // The locale to read in, unless a read names its own.
    'locale' => env('COHO_LOCALE'),

    // Released content, from delivery. The key may be left out for a public environment.
    'delivery_url' => env('COHO_DELIVERY_URL'),
    'delivery_key' => env('COHO_DELIVERY_KEY'),

    // Unreleased content, live through Coho: a project token, Coho's URL, and the project's account.
    'preview_token' => env('COHO_PREVIEW_TOKEN'),
    'url' => env('COHO_URL'),
    'account' => env('COHO_ACCOUNT'),

    // The generated client to bind, so a controller can ask for it by type. Generated into
    // app/Content by default; change this if your coho.config.json names another namespace.
    'client' => 'App\\Content\\Coho',

    // The cache store that keeps delivery's answers between requests, by its name in
    // config/cache.php. Null is the app's default store; false keeps none. Delivery says how
    // long each answer may be kept, and a preview is never cached.
    'cache_store' => env('COHO_CACHE_STORE'),

];
