@extends('layouts.admin')

@section('title', 'Video reviews')

@section('content')
<div class="adm-toolbar">
    <span style="display:flex;gap:10px;align-items:center">
        <a href="{{ route('admin.customer-reviews.index') }}" class="btn-sm ghost">&larr; Text reviews</a>
        <a href="{{ route('page.reviews') }}" target="_blank" class="btn-sm ghost">View public page</a>
    </span>
</div>
<p style="color:var(--moss);font-size:13.5px;margin:0 0 16px">Upload the video to YouTube first, then paste its link here. The video stays on YouTube; the website only shows it on the public Customer Reviews page, and it loads when a visitor presses play.</p>

<form class="adm-form" method="POST" action="{{ route('admin.video-reviews.store') }}">
    @csrf
    <div class="adm-panel">
        <h2>Add a video review</h2>
        <div class="form-grid">
            <div class="field full">
                <label for="link">YouTube link</label>
                <input id="link" type="text" name="link" value="{{ old('link') }}" placeholder="https://youtube.com/shorts/xxxxxxxxxxx" required>
                @error('link')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field">
                <label for="title">Title</label>
                <input id="title" type="text" name="title" value="{{ old('title') }}" maxlength="160" placeholder="Customer review" required>
                @error('title')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field">
                <label for="customer_name">Customer name (optional)</label>
                <input id="customer_name" type="text" name="customer_name" value="{{ old('customer_name') }}" maxlength="120">
            </div>
            <div class="field full">
                <label for="caption">Short note (optional)</label>
                <textarea id="caption" name="caption" rows="2" maxlength="600">{{ old('caption') }}</textarea>
            </div>
            <div class="field">
                <label for="sort_order">Display order (lowest first)</label>
                <input id="sort_order" type="number" min="0" name="sort_order" value="{{ old('sort_order', 0) }}">
            </div>
        </div>
        <label class="switch-row"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', true))> Published (shown on the public Customer Reviews page)</label>
    </div>
    <div style="display:flex;gap:12px"><button type="submit" class="btn-sm">Add video</button></div>
</form>

<div class="adm-table-wrap" style="margin-top:24px">
    <table class="adm-table">
        <thead><tr><th>Order</th><th>Video</th><th>Customer</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead>
        <tbody>
            @forelse ($videos as $video)
                <tr>
                    <td class="muted">{{ $video->sort_order }}</td>
                    <td>
                        <a class="row-link" href="{{ $video->watch_url }}" target="_blank" rel="noopener noreferrer">{{ $video->title }}</a>
                        <div class="muted" style="font-size:12px">{{ $video->youtube_id }}{{ $video->published_on ? ' · '.$video->published_on->format('M j, Y') : '' }}</div>
                    </td>
                    <td class="muted">{{ $video->customer_name ?: '—' }}</td>
                    <td><span class="badge {{ $video->is_published ? 'b-verified' : 'b-cancelled' }}">{{ $video->is_published ? 'Published' : 'Hidden' }}</span></td>
                    <td>
                        <div class="actions">
                            <form method="POST" action="{{ route('admin.video-reviews.toggle', $video) }}">@csrf<button type="submit" class="btn-sm ghost">{{ $video->is_published ? 'Unpublish' : 'Publish' }}</button></form>
                            <form method="POST" action="{{ route('admin.video-reviews.destroy', $video) }}" onsubmit="return confirm('Remove this video from the website? It stays on YouTube.')">@csrf @method('DELETE')<button type="submit" class="btn-sm danger">Remove</button></form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="adm-empty"><span class="gem">✦</span>No video reviews yet.</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
