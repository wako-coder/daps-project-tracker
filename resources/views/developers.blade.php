@extends('layouts.app')

@section('title', __('API documentation'))

@section('content')
    <article class="card">
        <h1>{{ __('API documentation') }}</h1>
        <p>{{ __('Connect another system, such as an accounting package, to an organization\'s projects, tasks and expenses.') }}</p>

        <h2>{{ __('Access') }}</h2>
        <p>{{ __('An owner or admin creates an access token under Settings, Integrations. Send it with every request:') }}</p>
        <pre class="overflow-x-auto rounded bg-page p-3 text-sm"><code>Authorization: Bearer pt_…</code></pre>
        <p>{{ __('A token belongs to one organization and reaches only that organization. A read-only token can only use GET. Up to 120 requests a minute per token.') }}</p>
        <p>{{ __('Amounts are whole santim (100 santim = 1 birr). Dates are YYYY-MM-DD; times are ISO 8601 in UTC.') }}</p>

        <h2>{{ __('Endpoints') }}</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Request') }}</th><th>{{ __('What it does') }}</th></tr></thead>
                <tbody>
                    <tr><td><code>GET /api/v1/organization</code></td><td class="wrap">{{ __('The organization the token belongs to.') }}</td></tr>
                    <tr><td><code>GET /api/v1/projects</code></td><td class="wrap">{{ __('Projects with budget, spent, waiting and planned amounts. 50 a page; add ?page=2.') }}</td></tr>
                    <tr><td><code>GET /api/v1/projects/{id}</code></td><td class="wrap">{{ __('One project.') }}</td></tr>
                    <tr><td><code>GET /api/v1/projects/{id}/budget</code></td><td class="wrap">{{ __('The budget by category with spent, waiting and remaining.') }}</td></tr>
                    <tr><td><code>GET /api/v1/projects/{id}/tasks</code></td><td class="wrap">{{ __('Tasks; filter with ?status=todo|in_progress|done.') }}</td></tr>
                    <tr><td><code>POST /api/v1/projects/{id}/tasks</code></td><td class="wrap">{{ __('Create a task: title and estimated_cost_santim required; description, status, priority, start_date, due_date and assignee_id optional.') }}</td></tr>
                    <tr><td><code>PATCH /api/v1/projects/{id}/tasks/{taskId}</code></td><td class="wrap">{{ __('Change any of the same fields.') }}</td></tr>
                    <tr><td><code>"fields": {"Floor": "3"}</code></td><td class="wrap">{{ __('The task fields set up on the project, read and written by name. Every task in a response has them.') }}</td></tr>
                    <tr><td><code>GET /api/v1/expenses</code></td><td class="wrap">{{ __('Expenses; filter with ?status, ?project_id, ?from and ?to (dates spent).') }}</td></tr>
                </tbody>
            </table>
        </div>
        <p>{{ __('Errors come back as JSON with a "message", and for invalid input an "errors" list per field: 401 bad token, 403 not allowed, 404 not found, 422 invalid input, 429 too many requests.') }}</p>

        <h2>{{ __('Webhooks') }}</h2>
        <p>{{ __('We POST a JSON message to your https address for each event you chose. Answer with any 2xx status within 10 seconds; otherwise we try again after 1 minute, 5 minutes and 30 minutes.') }}</p>
        <pre class="overflow-x-auto rounded bg-page p-3 text-sm"><code>{
  "id": "6f1c…",
  "event": "expense.approved",
  "occurred_at": "2026-12-06T09:15:02+00:00",
  "organization_id": 12,
  "data": { "subject_type": "expense", "subject_id": 341, "label": "Addis Cement #341",
            "project_id": 27, "changes": { "amount_santim": 75050 } }
}</code></pre>
        <p>{{ __('Check that a message came from us: the X-Tracker-Signature header looks like t=TIMESTAMP,v1=SIGNATURE. Compute HMAC-SHA256 of TIMESTAMP + "." + the raw body with your webhook\'s signing secret, and compare it with SIGNATURE. Reject messages whose timestamp is more than 5 minutes old. The same "id" may arrive twice; ignore repeats.') }}</p>
    </article>
@endsection
