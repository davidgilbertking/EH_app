<?php

namespace Tests\Feature;

use App\Models\SoundFolder;
use App\Models\SoundTrack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AudioExclusionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_drops_renamed_original_but_keeps_same_size_clean_file(): void
    {
        $disk = Storage::fake('local');
        $folder = $this->actionFolder();
        $disk->put('audio/action/renamed.mp3', 'bad');
        $disk->put('audio/action/clean.mp3', 'new');
        $old = SoundTrack::create(['sound_folder_id' => $folder->id, 'file_path' => 'action/renamed.mp3']);

        $this->artisan('audio:scan --folder=action --skip-loudness')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertDatabaseHas('sound_tracks', ['file_path' => 'action/clean.mp3']);
    }

    public function test_restored_original_cannot_stream_even_before_rescan(): void
    {
        $disk = Storage::fake('local');
        $folder = $this->actionFolder();
        $disk->put('audio/action/old.mp3', 'bad');
        $track = SoundTrack::create(['sound_folder_id' => $folder->id, 'file_path' => 'action/old.mp3']);
        config()->set('eh.audio_accel_enabled', true);

        $this->actingAs(User::factory()->create())->get($track->streamUrl())->assertNotFound();

        $disk->put('audio/action/clean.mp3', 'new');
        SoundTrack::create(['sound_folder_id' => $folder->id, 'file_path' => 'action/clean.mp3']);
        $this->get($track->streamUrl())->assertOk()
            ->assertHeader('X-Accel-Redirect', '/_protected-audio/audio/action/clean.mp3');
    }

    public function test_pick_versions_relative_stream_url_after_duration_changes(): void
    {
        $folder = $this->actionFolder();
        $track = SoundTrack::create(['sound_folder_id' => $folder->id, 'file_path' => 'action/mix.m4a', 'duration_seconds' => 1800]);
        $this->actingAs(User::factory()->create());
        $pick = fn () => $this->getJson('/audio/folder/action/random')->assertOk()->json('streamUrl');
        $url = $pick();
        $this->assertStringStartsWith("/audio/track/{$track->id}/stream?v=", $url);
        $this->assertSame($url, $pick());

        $this->travel(1)->minute();
        $track->update(['duration_seconds' => 1734]);
        $this->assertNotSame($url, $pick());
    }

    private function actionFolder(): SoundFolder
    {
        config()->set('excluded_audio', [3 => [hash('sha256', 'bad')]]);

        return SoundFolder::create(['slug' => 'action', 'name' => 'Action', 'mode' => SoundFolder::MODE_RANDOM_POS_FADE]);
    }
}
