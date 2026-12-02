<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        /* Both fonts are registered by App\Reports\PdfRenderer (resources/fonts): Latin first, Ethiopic as its fallback. */
        @page { size: A4 {{ $orientation ?? 'portrait' }}; margin: 78px 36px 62px 36px; }
        * { font-family: "Noto Sans", "Noto Sans Ethiopic", sans-serif; }
        body { font-size: 9pt; color: #1a1a1a; line-height: 1.35; }
        .page-header { position: fixed; top: -64px; left: 0; right: 0; padding-bottom: 5px; border-bottom: 1px solid #999; line-height: 1.25; }
        .page-header .organization { font-size: 11pt; font-weight: bold; }
        .page-header .report { font-size: 9pt; color: #555; }
        .page-footer { position: fixed; bottom: -44px; left: 0; right: 150px; height: 24px; font-size: 8pt; color: #595959; }
        h1 { font-size: 15pt; margin: 0 0 8px; }
        h2 { font-size: 11pt; margin: 16px 0 6px; }
        p { margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; margin: 0 0 10px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        /* Never leave the column titles alone at the foot of a page: dompdf then stops repeating them. */
        thead tr { page-break-after: avoid; }
        h2 { page-break-after: avoid; }
        th, td { border-bottom: 1px solid #ccc; padding: 4px 5px; text-align: left; vertical-align: top; }
        th { background: #eee; font-weight: bold; }
        tfoot td, tr.total td { font-weight: bold; border-top: 1px solid #555; }
        .num { text-align: right; white-space: nowrap; }
        .danger { color: #b00020; }
        .muted { color: #595959; }
        .text-sm { font-size: 8pt; }
        .card { margin: 0; padding: 0; }
        dl.stats { margin: 0 0 10px; }
        dl.stats div { margin: 0; padding: 1px 0; }
        dl.stats dt { display: inline-block; width: 36%; color: #595959; }
        dl.stats dd { display: inline-block; width: 62%; margin: 0; font-weight: bold; }
        .whitespace-nowrap { white-space: nowrap; }
        .signatures { width: 100%; margin-top: 40px; page-break-inside: avoid; }
        .signatures td { border: 0; width: 50%; padding: 26px 20px 0 0; }
        .signatures .line { border-top: 1px solid #333; padding-top: 4px; }
        .screen-only { display: none; }
    </style>
</head>
<body>
    <div class="page-header">
        <div class="organization">{{ $organization->name }}</div>
        <div class="report">{{ $title }}</div>
    </div>
    <div class="page-footer">
        {{ __('Produced on :date by :name', ['date' => $producedOn, 'name' => $producedBy]) }}
    </div>

    @yield('content')
</body>
</html>
