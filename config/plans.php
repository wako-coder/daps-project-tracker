<?php

/*
 * The plans an organization can be on, and what each allows.
 *
 * A limit of null means "no limit". Prices are per organization per month, in
 * santim, and come from the environment so they can be set without a release;
 * 0 means the price has not been set yet and the plan cannot be bought online.
 */
return [

    'trial_days' => 14,

    // After a paid period ends, the plan keeps working for this many days before it lapses to Free.
    'grace_days' => 7,

    // What a new organization tries first.
    'trial_plan' => 'team',

    'plans' => [
        'free' => [
            'name' => 'Free',
            'price_santim' => 0,
            'members' => 3,
            'active_projects' => 2,
            'storage_mb' => 100,
            'exports' => false,
            'viewers' => false,
            'audit_export' => false,
            'api' => false,
        ],
        'team' => [
            'name' => 'Team',
            'price_santim' => (int) env('PLAN_TEAM_PRICE_SANTIM', 0),
            'members' => 15,
            'active_projects' => null,
            'storage_mb' => 5 * 1024,
            'exports' => true,
            'viewers' => true,
            'audit_export' => false,
            'api' => false,
        ],
        'business' => [
            'name' => 'Business',
            'price_santim' => (int) env('PLAN_BUSINESS_PRICE_SANTIM', 0),
            'members' => null,
            'active_projects' => null,
            'storage_mb' => 50 * 1024,
            'exports' => true,
            'viewers' => true,
            'audit_export' => true,
            'api' => true,
        ],
    ],

    // Shown to an owner who asks to pay by bank transfer.
    'bank_transfer' => [
        'account_name' => env('BILLING_BANK_ACCOUNT_NAME'),
        'bank' => env('BILLING_BANK_NAME'),
        'account_number' => env('BILLING_BANK_ACCOUNT_NUMBER'),
    ],

];
