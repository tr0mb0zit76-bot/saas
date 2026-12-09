<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public showcase mode
    |--------------------------------------------------------------------------
    |
    | legacy     — Avtoaliyans full-screen scroll site (PublicSiteShell)
    | traklo_pro — Traklo Pro SaaS product landing
    |
    */

    'mode' => env('SHOWCASE_MODE', 'legacy'),

    /*
    |--------------------------------------------------------------------------
    | Closed gate on Traklo Pro marketing landing
    |--------------------------------------------------------------------------
    |
    | When true, apex витрина is Public/TrakloComingSoon only (brand + copy +
    | mailto + login). No feature galleries, plan matrix, or product mocks.
    | Default false → Public/TrakloLanding with ShowcaseFeatureShot rail.
    | Flip true to re-close. Does not affect platform.* or tenant CRM hosts.
    |
    */

    'coming_soon' => filter_var(env('SHOWCASE_COMING_SOON', false), FILTER_VALIDATE_BOOL),

];
