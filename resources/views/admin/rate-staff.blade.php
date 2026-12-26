@extends('layouts.admin')

@section('title', 'Rate staff')

@section('content')
@php $tz = 'Asia/Karachi'; @endphp
<div class="adm-toolbar">
    <span style="color:var(--moss);font-size:13.5px;line-height:1.6">
        The people who update the daily rate premiums from their phones. Each has their own sign-in. It opens <b>only the phone page</b>, never the rest of the admin,
        and every change they make is recorded under their name.
    </span>
    <span style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('admin.rate-premium.history') }}" class="btn-sm ghost">Change history</a>
        <a href="{{ route('admin.quick-rates') }}" class="btn-sm ghost">Open the phone page</a>
    </span>
</div>

@if ($errors->any())
    <div class="reject-note" style="margin-bottom:16px">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>
@endif

<div class="adm-panel" style="max-width:none">
    <h2>Add a person</h2>
    <form class="adm-form" method="POST" action="{{ route('admin.rate-staff.store') }}" style="max-width:none">
        @csrf
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;align-items:end" class="rs-fields">
            <style>.rs-fields label{display:flex;flex-direction:column;gap:6px;font-size:13px}.rs-fields input{width:100%}</style>
            <label>Name<input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="off"></label>
            <label>Email (their sign-in)<input type="email" name="email" value="{{ old('email') }}" required maxlength="190" autocomplete="off"></label>
            <label>Phone (optional)<input name="phone" value="{{ old('phone') }}" maxlength="40" autocomplete="off"></label>
            <label>Password (at least 8)<input type="text" name="password" required minlength="8" maxlength="100" autocomplete="off"></label>
            <button class="btn-sm" type="submit">Add person</button>
        </div>
    </form>
    <p class="muted" style="font-size:12.5px;line-height:1.7;margin:14px 0 0">
        They sign in at <b>{{ url('/login') }}</b>, tick <b>Keep me signed in</b> and are taken straight to the phone page. A rate-updater can move a rate at most
        {{ \App\Http\Controllers\Admin\RatePremiumController::STAFF_LIMIT_PERCENT }}% from the live rate; you have no limit. Use a different password for each person.
    </p>
</div>

<div class="adm-panel" style="max-width:none">
    <h2>Rate staff ({{ $staff->count() }})</h2>
    @if ($staff->isEmpty())
        <p class="muted">No one yet. Add the people who will update the rates above.</p>
    @else
        <div class="adm-table-wrap" style="border:none;overflow-x:auto">
            <table class="adm-table" style="min-width:820px">
                <thead><tr><th>Name</th><th>Sign-in</th><th>Last change</th><th class="num">Lines changed</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($staff as $u)
                        @php $l = $lastAt[$u->id] ?? null; @endphp
                        <tr>
                            <th scope="row" style="font-weight:500">{{ $u->name }}@if ($u->phone)<div class="muted" style="font-size:12px;font-weight:400">{{ $u->phone }}</div>@endif</th>
                            <td>{{ $u->email }}</td>
                            <td>@if ($l){{ $l->created_at->timezone($tz)->format('j M, g:i A') }}<div class="muted" style="font-size:12px">{{ $l->lineName() }}</div>@else<span class="muted">none yet</span>@endif</td>
                            <td class="num">{{ $last[$u->id]->lines ?? 0 }}</td>
                            <td>@if ($u->is_blocked)<span class="muted">Paused</span>@else Active @endif</td>
                            <td>
                                <span style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                                    <form method="POST" action="{{ route('admin.rate-staff.toggle', $u) }}">@csrf<button class="btn-sm ghost" type="submit">{{ $u->is_blocked ? 'Allow again' : 'Pause' }}</button></form>
                                    <form method="POST" action="{{ route('admin.rate-staff.password', $u) }}" style="display:flex;gap:6px">@csrf
                                        <input type="text" name="password" placeholder="New password" minlength="8" required style="width:140px" autocomplete="off" aria-label="New password for {{ $u->name }}">
                                        <button class="btn-sm ghost" type="submit">Set</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.rate-staff.destroy', $u) }}" onsubmit="return confirm('Remove {{ addslashes($u->name) }}? Their past changes stay in the history.')">@csrf @method('DELETE')<button class="btn-sm ghost" type="submit" style="color:#a33">Remove</button></form>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
