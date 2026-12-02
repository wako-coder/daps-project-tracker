<?php

return [

    // The secret a scheduled GitHub Actions workflow sends to run the recurring
    // jobs on a host without a scheduler process. Empty: the trigger URL is off.
    'schedule_trigger_token' => env('SCHEDULE_TRIGGER_TOKEN', ''),

    // The git commit this build was made from. Render sets RENDER_GIT_COMMIT
    // on every deploy; GET /version reports it.
    'commit' => env('RENDER_GIT_COMMIT'),

    // The shared demo behind "Try the demo" (App\Support\Demo\DemoAccount). Off unless set.
    'demo' => (bool) env('DEMO_ENABLED', false),

    // Interface languages, in the order the switch shows them. Each needs a
    // lang/{code}.json file (English is the text in the code itself).
    'locales' => [
        'en' => 'English',
        'am' => 'አማርኛ',
        'om' => 'Afaan Oromoo',
    ],

    // Organization pages require a verified email address. Switch off only for
    // an installation that cannot send email (a demo).
    'require_email_verification' => (bool) env('REQUIRE_EMAIL_VERIFICATION', true),

    // Where uploaded files (receipts, attachments) are kept: a disk from
    // config/filesystems.php. "local" is the private storage/app/private folder;
    // production uses "s3" (any S3-compatible bucket, set through the AWS_* variables).
    'attachments_disk' => env('ATTACHMENTS_DISK', 'local'),

    // Passwords for the two seeded demo accounts. Supplied by the environment
    // so that no credential is ever committed. See database/seeders/DemoSeeder.php.
    'demo' => [
        'admin_password' => env('DEMO_ADMIN_PASSWORD'),
        'member_password' => env('DEMO_MEMBER_PASSWORD'),
    ],

];
