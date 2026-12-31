<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\VideoReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Video reviews on the Customer Reviews page: hosted on YouTube, shown behind a poster, managed in Admin. */
class VideoReviewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushCache();
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'a@test.com', 'password' => 'password', 'role' => 'admin']);
    }

    protected function video(array $attributes = []): VideoReview
    {
        return VideoReview::create($attributes + ['youtube_id' => 'ZGAr-Ne9U3U', 'title' => 'Customer review', 'poster' => '/media/reviews/video-review-1.jpg', 'published_on' => '2026-12-31', 'is_published' => true, 'sort_order' => 0]);
    }

    public function test_a_published_video_shows_as_a_poster_and_loads_youtube_only_on_play(): void
    {
        $this->video();

        $html = $this->get('/customer-reviews')->assertOk()->getContent();
        $this->assertStringContainsString('Video reviews', $html);
        $this->assertStringContainsString('data-yt="ZGAr-Ne9U3U"', $html);
        $this->assertStringContainsString('/media/reviews/video-review-1.jpg', $html);
        // nothing from YouTube is loaded until someone presses play (the iframe is created by the script on click)
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('youtube-nocookie.com/embed/', $html);
        $this->assertStringContainsString('"@type":"VideoObject"', $html);
    }

    public function test_a_hidden_video_and_an_empty_list_show_no_video_section(): void
    {
        $this->get('/customer-reviews')->assertOk()->assertDontSee('Video reviews');

        $this->video(['is_published' => false]);
        $this->get('/customer-reviews')->assertOk()->assertDontSee('Video reviews')->assertDontSee('ZGAr-Ne9U3U');
    }

    public function test_it_reads_the_video_id_from_any_youtube_link(): void
    {
        foreach ([
            'https://youtube.com/shorts/ZGAr-Ne9U3U?feature=share',
            'https://www.youtube.com/watch?v=ZGAr-Ne9U3U',
            'https://www.youtube.com/watch?feature=share&v=ZGAr-Ne9U3U&t=3',
            'https://youtu.be/ZGAr-Ne9U3U',
            'https://www.youtube.com/embed/ZGAr-Ne9U3U',
            'ZGAr-Ne9U3U',
        ] as $link) {
            $this->assertSame('ZGAr-Ne9U3U', VideoReview::extractYoutubeId($link), $link);
        }
        foreach (['', 'https://example.com/video', 'not a link', 'https://youtube.com/watch?v=short'] as $bad) {
            $this->assertNull(VideoReview::extractYoutubeId($bad), $bad);
        }
    }

    public function test_the_owner_can_add_hide_and_remove_a_video(): void
    {
        $this->assertTrue(in_array($this->get('/admin/video-reviews')->status(), [302, 403], true), 'guests must not reach the admin page');
        $this->actingAs($this->admin());

        $this->get('/admin/video-reviews')->assertOk()->assertSee('Add a video review');

        $this->post('/admin/video-reviews', ['link' => 'https://youtube.com/shorts/ZGAr-Ne9U3U?feature=share', 'title' => 'Customer review', 'customer_name' => 'Ali', 'is_published' => '1'])->assertRedirect(route('admin.video-reviews.index'));
        $video = VideoReview::firstOrFail();
        $this->assertSame('ZGAr-Ne9U3U', $video->youtube_id);
        $this->assertTrue($video->is_published);

        // a bad link and a repeat are refused
        $this->post('/admin/video-reviews', ['link' => 'https://example.com/x', 'title' => 'x'])->assertSessionHasErrors('link');
        $this->post('/admin/video-reviews', ['link' => 'ZGAr-Ne9U3U', 'title' => 'again'])->assertSessionHasErrors('link');
        $this->assertSame(1, VideoReview::count());

        $this->post("/admin/video-reviews/{$video->id}/toggle")->assertRedirect();
        $this->assertFalse($video->fresh()->is_published);
        $this->get('/customer-reviews')->assertDontSee('ZGAr-Ne9U3U');

        $this->delete("/admin/video-reviews/{$video->id}")->assertRedirect(route('admin.video-reviews.index'));
        $this->assertSame(0, VideoReview::count());
    }
}
