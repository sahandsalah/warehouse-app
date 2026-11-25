<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase 6: installable app, production security, error pages, daily backup. */
class GoLiveTest extends TestCase
{
    // ------------------------------------------------------------ PWA (install only)

    public function test_manifest_is_valid_and_its_icons_exist(): void
    {
        $manifest = json_decode(File::get(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        $sizes = array_column($manifest['icons'], 'sizes');
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
            [$w, $h] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
        }
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));
    }

    public function test_service_worker_is_install_only_and_caches_nothing(): void
    {
        $sw = File::get(public_path('sw.js'));
        $this->assertStringNotContainsString("addEventListener('fetch'", $sw);
        $this->assertStringNotContainsString('caches.open', $sw);
    }

    public function test_every_page_links_the_manifest_and_home_screen_icon(): void
    {
        $this->get(route('login'))
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('apple-touch-icon', false);
    }

    // ------------------------------------------------------------ security

    public function test_security_headers_are_sent(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
            ->assertHeaderMissing('Strict-Transport-Security');   // only over HTTPS

        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_production_generates_https_links_only(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', route('login'));
    }

    // ------------------------------------------------------------ error pages

    public function test_friendly_error_pages_in_both_languages(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee(__('errors.not_found_title'));

        $user = $this->controller(['language' => 'ckb']);
        $this->actingAs($user)->get('/transactions/999999')->assertNotFound()->assertSee('پەڕەکە نەدۆزرایەوە');

        $this->assertStringContainsString('Something went wrong', view('errors.500')->render());
        $this->assertStringContainsString('هەڵەیەک ڕوویدا', view('errors.500')->render());
        $this->assertStringContainsString(__('errors.expired_title'), view('errors.419')->render());
    }

    // ------------------------------------------------------------ backup

    public function test_backup_dumps_the_database_and_mirrors_new_photos_only(): void
    {
        $mysqldump = config('backup.mysqldump');
        if (! is_file($mysqldump) && ! $this->onPath($mysqldump)) {
            $this->markTestSkipped("mysqldump not found at '$mysqldump' (set MYSQLDUMP_PATH).");
        }

        $dir = storage_path('framework/testing/backup-'.uniqid());
        config(['backup.path' => $dir, 'backup.keep_days' => 2]);
        Storage::fake('local');
        Storage::disk('local')->put('receipts/2026/11/a.jpg', 'photo-a');

        $this->artisan('warehouse:backup')->assertSuccessful();
        Storage::disk('local')->put('receipts/2026/11/b.jpg', 'photo-b');
        $this->travel(1)->seconds();
        $this->artisan('warehouse:backup')->assertSuccessful();
        $this->travel(1)->seconds();
        $this->artisan('warehouse:backup')->assertSuccessful();

        $dumps = File::glob("$dir/database/warehouse-*.sql.gz");
        $this->assertCount(2, $dumps);                                       // keep_days = 2: the oldest was removed
        $sql = gzdecode(File::get(end($dumps)));
        $this->assertStringContainsString('CREATE TABLE `transactions`', $sql);
        $this->assertFileExists("$dir/receipts/2026/11/a.jpg");
        $this->assertSame('photo-b', File::get("$dir/receipts/2026/11/b.jpg"));
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup_made']);

        File::deleteDirectory($dir);
    }

    public function test_backup_reports_failure_clearly(): void
    {
        config(['backup.path' => storage_path('framework/testing/backup-fail'), 'backup.mysqldump' => 'C:/nope/mysqldump.exe']);

        $this->artisan('warehouse:backup')->assertFailed();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'backup_made']);
        File::deleteDirectory(storage_path('framework/testing/backup-fail'));
    }

    public function test_backup_is_scheduled_daily_at_2am_baghdad(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'warehouse:backup'));

        $this->assertNotNull($event);
        $this->assertSame('0 2 * * *', $event->expression);
        $this->assertSame('Asia/Baghdad', $event->timezone);
    }

    private function onPath(string $program): bool
    {
        $finder = PHP_OS_FAMILY === 'Windows' ? 'where' : 'which';
        exec($finder.' '.escapeshellarg($program).' 2>&1', $out, $code);

        return $code === 0;
    }
}
