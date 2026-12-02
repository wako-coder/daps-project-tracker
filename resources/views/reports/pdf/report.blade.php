@extends('reports.pdf.layout')

@section('content')
    <h1>{{ $title }}</h1>

    @include('reports.partials.'.$type, ['report' => $report])

    @if ($type === 'budget')
        <table class="signatures">
            <tr>
                <td><div class="line">{{ __('Prepared by') }}</div></td>
                <td><div class="line">{{ __('Approved by') }}</div></td>
            </tr>
        </table>
    @endif
@endsection
