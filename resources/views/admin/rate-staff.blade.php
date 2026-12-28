@extends('layouts.admin')

@section('title', 'Rate staff')

@section('content')
@php $tz = 'Asia/Karachi'; @endphp
<div class="adm-toolbar">
    <span style="color:var(--moss);font-size:13.5px;line-height:1.6">
        The people who update the daily rates from their phones. Each has their own sign-in. It opens <b>only Live Rates &amp; Bar Pricing</b>, never the rest of the admin,
        and every change they make is recorded under their name. <b>You decide what each person may change</b>: nobody gets full access automatically.
    </span>
    <span style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('admin.rate-center', ['tab' => 'history']) }}" class="btn-sm ghost">Change history</a>
        <a href="{{ route('admin.rate-center') }}" class="btn-sm ghost">Open Live Rates &amp; Bar Pricing</a>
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
        </div>
        <fieldset style="border:1px solid var(--line,#e4dccb);border-radius:10px;padding:10px 14px;margin:14px 0 0">
            <legend style="font-size:13px;padding:0 6px">What can this person change? (they can always see the rates)</legend>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:6px 18px">
                @foreach (\App\Models\User::RATE_PERMISSIONS as $perm => $label)
                    @continue($perm === 'view')
                    <label style="display:flex;gap:8px;font-size:13.5px"><input type="checkbox" name="permissions[]" value="{{ $perm }}" @checked(in_array($perm, old('permissions', []), true))> {{ $label }}</label>
                @endforeach
            </div>
        </fieldset>    </form>
    <p class="muted" style="font-size:12.5px;line-height:1.7;margin:14px 0 0">
        They sign in at <b>{{ url('/login') }}</b>, tick <b>Keep me signed in</b> and are taken straight to Live Rates &amp; Bar Pricing. Staff can move a raw rate at most {{ \App\Http\Controllers\Admin\RateCenterController::STAFF_RATE_LIMIT_PERCENT }}% at once; you have no limit. Large changes always ask for a confirmation tick. Use a different password for each person.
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
                            <td>@if ($l){{ $l->created_at->timezone($tz)->format('j M, g:i A') }}<div class="muted" style="font-size:12px">{{ $l->label }}</div>@else<span class="muted">none yet</span>@endif</td>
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
                        <tr>
                            <td colspan="6" style="background:#faf6ec">
                                <form method="POST" action="{{ route('admin.rate-staff.permissions', $u) }}" style="display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center">@csrf
                                    <b style="font-size:13px">Can change:</b>
                                    @foreach (\App\Models\User::RATE_PERMISSIONS as $perm => $label)
                                        @continue($perm === 'view')
                                        <label style="display:flex;gap:6px;font-size:13px"><input type="checkbox" name="permissions[]" value="{{ $perm }}" @checked($u->canRate($perm))> {{ $label }}</label>
                                    @endforeach
                                    <button class="btn-sm ghost" type="submit">Save permissions</button>
                                </form>
                            </td>
                        </tr>                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
