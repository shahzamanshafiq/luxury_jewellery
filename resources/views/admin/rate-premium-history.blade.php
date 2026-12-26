@extends('layouts.admin')

@section('title', 'Rate premium history')

@section('content')
@php $tz = 'Asia/Karachi'; $money = fn ($n) => $n === null ? '–' : 'Rs '.number_format($n); @endphp
<div class="adm-toolbar">
    <span style="color:var(--moss);font-size:13.5px;line-height:1.6">Every premium change, newest first: who made it, from which screen, what it was before and after, and the rates that resulted. Times are Pakistan time.</span>
    <span style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('admin.rate-premium.index') }}" class="btn-sm ghost">Rate premium</a>
        <a href="{{ route('admin.rate-staff.index') }}" class="btn-sm ghost">Rate staff</a>
    </span>
</div>

<div class="adm-panel" style="max-width:none">
    @if ($changes->isEmpty())
        <p class="muted">No premium has been changed since this history started.</p>
    @else
        <div class="adm-table-wrap" style="border:none;overflow-x:auto">
            <table class="adm-table" style="min-width:900px">
                <thead><tr><th>When</th><th>Who</th><th>Line</th><th>Buy premium</th><th class="num">Buy rate</th><th>Sell premium</th><th class="num">Sell rate</th><th>From</th></tr></thead>
                <tbody>
                    @foreach ($changes as $c)
                        <tr>
                            <td>{{ $c->created_at->timezone($tz)->format('j M Y, g:i A') }}</td>
                            <td>{{ $c->user?->name ?? 'Removed account' }}</td>
                            <th scope="row" style="font-weight:500">{{ $c->lineName() }}</th>
                            <td>@if ($c->buyChanged()){{ $c->describe('buy', true) }} &rarr; <b style="font-weight:500">{{ $c->describe('buy') }}</b>@else<span class="muted">{{ $c->describe('buy') }}</span>@endif</td>
                            <td class="num">{{ $money($c->final_buy) }}</td>
                            <td>@if ($c->sellChanged()){{ $c->describe('sell', true) }} &rarr; <b style="font-weight:500">{{ $c->describe('sell') }}</b>@else<span class="muted">{{ $c->describe('sell') }}</span>@endif</td>
                            <td class="num">{{ $money($c->final_sell) }}</td>
                            <td class="muted">{{ $c->via === 'phone' ? 'Phone page' : 'Admin page' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:14px">{{ $changes->links() }}</div>
    @endif
</div>
@endsection
