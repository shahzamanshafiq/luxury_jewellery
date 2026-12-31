<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VideoReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Video reviews shown on the public Customer Reviews page. The owner pastes a YouTube link; the video stays on YouTube. */
class VideoReviewController extends Controller
{
    public function index(): View
    {
        return view('admin.video-reviews.index', ['videos' => VideoReview::query()->ordered()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'link' => ['required', 'string', 'max:300'],
            'title' => ['required', 'string', 'max:160'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'caption' => ['nullable', 'string', 'max:600'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $id = VideoReview::extractYoutubeId($data['link']);
        if (! $id) {
            throw ValidationException::withMessages(['link' => 'That is not a YouTube link. Paste the video link, for example https://youtube.com/shorts/xxxxxxxxxxx']);
        }
        if (VideoReview::where('youtube_id', $id)->exists()) {
            throw ValidationException::withMessages(['link' => 'This video is already in the list.']);
        }

        VideoReview::create([
            'youtube_id' => $id,
            'title' => trim($data['title']),
            'customer_name' => trim((string) ($data['customer_name'] ?? '')) ?: null,
            'caption' => trim((string) ($data['caption'] ?? '')) ?: null,
            'published_on' => now()->toDateString(),
            'is_published' => $request->boolean('is_published'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return redirect()->route('admin.video-reviews.index')->with('success', 'Video review added.');
    }

    public function toggle(VideoReview $video_review): RedirectResponse
    {
        $video_review->update(['is_published' => ! $video_review->is_published]);

        return back()->with('success', $video_review->is_published ? 'Video published.' : 'Video hidden.');
    }

    public function destroy(VideoReview $video_review): RedirectResponse
    {
        $video_review->delete();

        return redirect()->route('admin.video-reviews.index')->with('success', 'Video removed from the website (it stays on YouTube).');
    }
}
