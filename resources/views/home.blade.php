@extends('layouts.marketing')

@section('title', __('Project budgets you can trust'))
@section('description', __('Plan the work, set the budget by category, record expenses with receipts, and approve them. See spent against budget at any moment.'))

{{--
    The public page. The pictures in public/images/landing are real screens of
    the showcase project (database/seeders/ShowcaseSeeder.php), taken with
    bin/landing-pictures.mjs; take them again when the screens change. The
    walk-through below uses the same people and amounts as that project.
--}}
@section('content')
    @php($money = \App\Support\Money::class)
    @php($trialDays = config('plans.trial_days'))
    @php($shot = fn (string $name) => asset("images/landing/{$name}.jpg"))

    <section class="mx-auto grid max-w-6xl items-center gap-10 px-4 pb-16 pt-12 lg:grid-cols-[5fr_6fr] lg:pt-20">
        <div>
            <h1 class="hero-title">{{ __('Know where every birr of a project has gone') }}</h1>
            <p class="max-w-xl text-lg text-muted">{{ __('Plan the work, set the budget by category, record expenses with receipts, and approve them. See spent against budget at any moment.') }}</p>
            <p class="mt-6 flex flex-wrap gap-3">
                <a class="button button-large" href="{{ route('register') }}">{{ __('Start a free trial') }}</a>
                @if (\App\Support\Demo\DemoAccount::enabled())
                    <form method="POST" action="{{ route('demo.login') }}" class="contents">
                        @csrf
                        <button type="submit" class="button button-quiet button-large">{{ __('Try the demo') }}</button>
                    </form>
                @else
                    <a class="button button-quiet button-large" href="#pricing">{{ __('See the plans') }}</a>
                @endif
            </p>
            <p class="muted mt-4 text-sm">{{ __(':days days free. No card needed.', ['days' => $trialDays]) }} {{ __('Paid in birr through Chapa.') }}</p>
        </div>
        <figure class="browser-frame m-0">
            <div class="browser-bar" aria-hidden="true"><span></span><span></span><span></span></div>
            <img src="{{ $shot('overview') }}" width="1280" height="800" alt="{{ __('A project in Hojiko: budget, spending and forecast at the top, then milestones and tasks.') }}" fetchpriority="high">
        </figure>
    </section>

    <section class="border-y border-line bg-surface">
        <ul class="mx-auto grid max-w-6xl list-none gap-6 px-4 py-8 sm:grid-cols-2 lg:grid-cols-4">
            <li class="local-point"><strong>{{ __('Ethiopian calendar') }}</strong><span>{{ __('Each person sees dates in the Ethiopian or the Gregorian calendar.') }}</span></li>
            <li class="local-point"><strong>{{ __('Amharic and Afaan Oromo') }}</strong><span>{{ __('The whole interface, and English too. Each person picks a language.') }}</span></li>
            <li class="local-point"><strong>{{ __('Paid in birr') }}</strong><span>{{ __('Telebirr, CBE Birr or a card, through Chapa, with an invoice for each payment.') }}</span></li>
            <li class="local-point"><strong>{{ __('Telegram') }}</strong><span>{{ __('Approvals, assignments and due dates arrive in Telegram as well as by email.') }}</span></li>
        </ul>
    </section>

    {{-- One expense, start to finish. --}}
    <section id="features" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-16">
        <h2 class="section-title">{{ __('One expense, from the site to the report') }}</h2>
        <ol class="steps">
            <li>{{ __('Chaltu, the site foreman, pays ETB 54,000 for a steel delivery. She enters it against the foundation task and attaches a photo of the receipt.') }}</li>
            <li>{{ __('Dawit, the project manager, gets a Telegram message. He approves it, or sends it back with a reason. Nobody can approve an expense they entered themselves.') }}</li>
            <li>{{ __('Spent, remaining and the forecast for the project change at once. When the forecast passes the budget, it turns red.') }}</li>
            <li>{{ __('At the end of the month the budget report goes to the client as a PDF or an Excel file.') }}</li>
        </ol>
    </section>

    <section class="bg-surface py-16">
        <div class="mx-auto flex max-w-6xl flex-col gap-20 px-4">
            @foreach ([
                ['budget', __('The budget'), [
                    __('Split it into labour, materials, transport or your own headings. Each change is kept as a numbered revision, with who made it and why.'),
                    __('Spent counts approved expenses only; those waiting for approval are shown beside it.'),
                    __('The forecast adds the cost of unfinished tasks to what is spent, so an overrun shows before it happens.'),
                ], __('The budget of a project by category, with spent, waiting and remaining.')],
                ['timeline', __('The schedule'), [
                    __('Tasks on a board, a calendar or a timeline. A task can wait for another, and the timeline marks the chain that decides the end date.'),
                    __('Save a baseline, and later see how far each task has moved from it.'),
                    __('People are reminded by email or Telegram before a task is due.'),
                ], __('The timeline of a project, with tasks as bars linked by their dependencies.')],
                ['expenses', __('The expenses'), [
                    __('Each expense has a date, a category, a vendor and, above an amount you set, a receipt.'),
                    __('Export the list to CSV, or send the budget report as PDF or Excel.'),
                    __('A client or donor can follow the tasks of one project as a guest, without seeing its money.'),
                ], __('The expenses of a project, each with its status, vendor and amount.')],
            ] as $i => [$picture, $title, $points, $alt])
                <div class="grid items-center gap-10 lg:grid-cols-2">
                    <div @class(['lg:order-2' => $i % 2 === 1])>
                        <h2 class="section-title">{{ $title }}</h2>
                        @foreach ($points as $point)
                            <p>{{ $point }}</p>
                        @endforeach
                    </div>
                    <figure class="browser-frame m-0">
                        <div class="browser-bar" aria-hidden="true"><span></span><span></span><span></span></div>
                        <img src="{{ $shot($picture) }}" width="1280" height="800" alt="{{ $alt }}" loading="lazy">
                    </figure>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16">
        <h2 class="section-title">{{ __('Also in Hojiko') }}</h2>
        <dl class="also-list">
            @foreach ([
                [__('Time'), __('Log hours on tasks and see what each project cost in staff time.')],
                [__('Documents'), __('Meeting notes and decisions kept with the project, with every version.')],
                [__('Risks and issues'), __('A register of what could go wrong, who owns it and what is being done.')],
                [__('Forms'), __('A public form whose answers become tasks.')],
                [__('Automations'), __('Rules that assign, move or label tasks when something happens.')],
                [__('Goals and portfolio'), __('Every project of the organization at a glance, tied to its goals.')],
                [__('On a phone'), __('Install it like an app. Your tasks stay readable without a connection.')],
                [__('API'), __('Read projects, tasks and budgets, and create or update tasks, from your own systems.')],
            ] as [$title, $text])
                <div><dt>{{ $title }}</dt><dd>{{ $text }}</dd></div>
            @endforeach
        </dl>
    </section>

    <section class="bg-surface py-16">
        <div class="mx-auto max-w-6xl px-4">
            <h2 class="section-title">{{ __('Who uses it') }}</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div class="audience"><h3>{{ __('Construction') }}</h3><p>{{ __('From permits to handover, with the budget split into labour, materials and transport, and a template to start from.') }}</p></div>
                <div class="audience"><h3>{{ __('NGOs') }}</h3><p>{{ __('Programmes with donor budgets, approvals nobody can bypass, and quarterly reports ready to send.') }}</p></div>
                <div class="audience"><h3>{{ __('Consultancies') }}</h3><p>{{ __('Time on each client project, priced at the hourly rate of each person, next to the expenses.') }}</p></div>
            </div>
        </div>
    </section>

    <section id="pricing" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-16">
        <h2 class="section-title">{{ __('Plans') }}</h2>
        <p class="muted max-w-2xl">{{ __('Every new organization starts with :days days of the Team plan. Prices are per organization per month, in birr.', ['days' => $trialDays]) }}</p>

        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            @foreach (config('plans.plans') as $key => $plan)
                @php($features = collect(\App\Support\Billing\PlanLimits::FEATURES)->filter(fn ($feature) => $plan[$feature] ?? false))
                <div @class(['plan-card', 'plan-card-featured' => $key === 'team'])>
                    <h3 class="mt-0">{{ __($plan['name']) }}</h3>
                    <p class="plan-price">
                        @if ($key === 'free' || $plan['price_santim'] > 0)
                            {{ $money::format($key === 'free' ? 0 : $plan['price_santim']) }} <span class="text-base font-normal text-muted">{{ __('per month') }}</span>
                        @else
                            {{ __('On request') }}
                        @endif
                    </p>
                    <ul class="plain-list text-sm">
                        <li>{{ $plan['members'] ? trans_choice(':count member|:count members', $plan['members']) : __('Any number of members') }}</li>
                        <li>{{ $plan['active_projects'] ? trans_choice(':count active project|:count active projects', $plan['active_projects']) : __('Any number of projects') }}</li>
                        <li>{{ __(':size of files', ['size' => \App\Support\Collaboration\AttachmentStore::readableSize($plan['storage_mb'] * 1024 * 1024)]) }}</li>
                        @if ($key === 'free')
                            <li>{{ __('Budgets, expenses, approvals and tasks') }}</li>
                        @endif
                        @foreach ($features as $feature)
                            <li>{{ \App\Support\Billing\PlanLimits::featureName($feature) }}</li>
                        @endforeach
                    </ul>
                    <a @class(['button mt-auto', 'button-quiet' => $key !== 'team']) href="{{ route('register') }}">{{ $key === 'free' ? __('Start free') : __('Start a free trial') }}</a>
                </div>
            @endforeach
        </div>
    </section>

    <section id="faq" class="scroll-mt-20 bg-surface py-16">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="section-title">{{ __('Questions') }}</h2>
            @foreach ([
                [__('Do I need a card to try it?'), __('No. A new organization gets :days days of the Team plan. After that it carries on with the Free plan unless you choose to pay; nothing is deleted.', ['days' => $trialDays])],
                [__('How do we pay?'), __('In birr, through Chapa: Telebirr, CBE Birr or a card. An invoice is issued for every payment.')],
                [__('Can we use the Ethiopian calendar?'), __('Yes. Each person chooses the Ethiopian or the Gregorian calendar on their profile, and every date follows.')],
                [__('Is our data safe?'), __('Each organization is kept apart from every other, every change is logged, and you can download everything whenever you like.')],
                [__('Does it work on phones?'), __('Yes. It works in any phone browser and can be installed like an app. Your tasks stay readable without a connection.')],
                [__('Can a client or donor see the project?'), __('Yes. Invite them as a guest to one project: they see its tasks, milestones and files, but never its money, and they do not join your organization.')],
            ] as [$question, $answer])
                <details class="faq">
                    <summary>{{ $question }}</summary>
                    <p>{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section class="cta-band">
        <div class="mx-auto flex max-w-6xl flex-col items-start gap-4 px-4 py-14 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 class="section-title mb-1">{{ __('Try it on your next project') }}</h2>
                <p class="m-0 opacity-90">{{ __(':days days free. No card needed.', ['days' => $trialDays]) }}</p>
            </div>
            <a class="button button-large button-light" href="{{ route('register') }}">{{ __('Start a free trial') }}</a>
        </div>
    </section>
@endsection
