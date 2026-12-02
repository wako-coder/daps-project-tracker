<?php

/*
 * The plans an organization can be on, and what each allows.
 *
 * A limit of null means "no limit". Prices are per organization per month, in
 * santim, and come from the environment so they can be changed without a release
 * (defaults: Team 1,500 ETB, Business 4,500 ETB); 0 means the plan cannot be
 * bought online.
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
            // Phase 6 and 7 features (see FEATURES below for their names).
            'templates' => false,
            'recurring' => false,
            'workload' => false,
            'documents' => false,
            'intake_forms' => false,
            'guests' => false,
            'connections' => false,
            'goals' => false,
            'baselines' => false,
            'sso' => false,
        ],
        'team' => [
            'name' => 'Team',
            'price_santim' => (int) env('PLAN_TEAM_PRICE_SANTIM', 1_500_00),
            'members' => 15,
            'active_projects' => null,
            'storage_mb' => 5 * 1024,
            'exports' => true,
            'viewers' => true,
            'audit_export' => false,
            'api' => false,
            'templates' => true,
            'recurring' => true,
            'workload' => true,
            'documents' => true,
            'intake_forms' => true,
            'guests' => true,
            'connections' => true,
            'goals' => false,
            'baselines' => false,
            'sso' => false,
        ],
        'business' => [
            'name' => 'Business',
            'price_santim' => (int) env('PLAN_BUSINESS_PRICE_SANTIM', 4_500_00),
            'members' => null,
            'active_projects' => null,
            'storage_mb' => 50 * 1024,
            'exports' => true,
            'viewers' => true,
            'audit_export' => true,
            'api' => true,
            'templates' => true,
            'recurring' => true,
            'workload' => true,
            'documents' => true,
            'intake_forms' => true,
            'guests' => true,
            'connections' => true,
            'goals' => true,
            'baselines' => true,
            'sso' => true,
        ],
    ],

    // Shown to an owner who asks to pay by bank transfer.
    'bank_transfer' => [
        'account_name' => env('BILLING_BANK_ACCOUNT_NAME'),
        'bank' => env('BILLING_BANK_NAME'),
        'account_number' => env('BILLING_BANK_ACCOUNT_NUMBER'),
    ],

];
