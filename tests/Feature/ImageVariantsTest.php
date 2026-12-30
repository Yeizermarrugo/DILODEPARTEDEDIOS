<?php

namespace Tests\Feature;

use App\Models\Devocional;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImageVariantsTest extends TestCase
{
    use RefreshDatabase;

    private const CDN = 'https://cdn.example.com';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3', ['url' => self::CDN]);
        config(['filesystems.disks.s3.url' => self::CDN]);
    }

    private function webp(int $width = 1600, int $height = 900): string
    {
        ob_start();
        imagewebp(imagecreatetruecolor($width, $height));

        return ob_get_clean();
    }

    /** @return array<string, int> file suffix => width */
    private function storedWidths(string $folder): array
    {
        return collect(Storage::disk('s3')->allFiles($folder))
            ->mapWithKeys(fn (string $path) => [
                preg_replace('/^[^_.]+/', '', basename($path)) => getimagesizefromstring(Storage::disk('s3')->get($path))[0],
            ])
            ->sortKeys()
            ->all();
    }

    /** @return array<string, array{string, string}> */
    public static function coverUploads(): array
    {
        return ['editor' => ['/upload-image', 'file'], 'bulk' => ['/api/bulk-upload', 'files']];
    }

    #[DataProvider('coverUploads')]
    public function test_cover_uploads_store_a_thumbnail_and_a_medium_version(string $url, string $field): void
    {
        $image = UploadedFile::fake()->image('portada.jpg', 1600, 900);

        $this->actingAs(User::factory()->admin()->create())
            ->post($url, [$field => $field === 'files' ? [$image] : $image])
            ->assertOk();

        $this->assertSame(['.webp' => 1600, '_medium.webp' => 960, '_thumb.webp' => 640], $this->storedWidths('imagenes'));
    }

    public function test_social_images_store_only_a_thumbnail(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post('/upload-post-image', ['file' => UploadedFile::fake()->image('post.jpg', 1080, 1080)])
            ->assertOk();

        $this->assertSame(['.webp' => 1080, '_thumb.webp' => 640], $this->storedWidths('postCard'));
    }

    public function test_cleanup_does_not_offer_versions_of_images_in_use(): void
    {
        $folder = 'imagenes/dev';
        $this->app['env'] = 'local';
        Devocional::factory()->create(['imagen' => self::CDN."/{$folder}/usada.webp"]);
        foreach (['usada.webp', 'usada_thumb.webp', 'usada_medium.webp', 'suelta_medium.webp'] as $name) {
            Storage::disk('s3')->put("{$folder}/{$name}", 'x');
        }

        $orphans = $this->actingAs(User::factory()->admin()->create())->getJson('/storage-cleanup/orphaned')->assertOk()->json();

        $this->assertSame(["{$folder}/suelta_medium.webp"], array_column($orphans, 'path'));
    }

    public function test_variants_only_backfill_adds_files_without_changing_originals(): void
    {
        $webp = Devocional::factory()->create(['imagen' => self::CDN.'/imagenes/a.webp']);
        $png = Devocional::factory()->create(['imagen' => self::CDN.'/imagenes/b.png']);
        $original = $this->webp();
        Storage::disk('s3')->put('imagenes/a.webp', $original);
        Storage::disk('s3')->put('imagenes/b.png', 'png');

        $this->artisan('images:optimize-backfill', ['--variants-only' => true, '--dry-run' => true])->assertSuccessful();
        Storage::disk('s3')->assertMissing('imagenes/a_medium.webp');

        $this->artisan('images:optimize-backfill', ['--variants-only' => true])->assertSuccessful();

        Storage::disk('s3')->assertExists(['imagenes/a_medium.webp', 'imagenes/a_thumb.webp', 'imagenes/b.png']);
        $this->assertSame($original, Storage::disk('s3')->get('imagenes/a.webp'));
        $this->assertCount(4, Storage::disk('s3')->allFiles());
        $this->assertSame(self::CDN.'/imagenes/a.webp', $webp->fresh()->imagen);
        $this->assertSame(self::CDN.'/imagenes/b.png', $png->fresh()->imagen);
    }

    public function test_content_page_preloads_the_medium_cover_only_on_phones(): void
    {
        $content = Devocional::factory()->create(['is_devocional' => 1, 'imagen' => self::CDN.'/imagenes/a.webp']);

        $this->get("/devocional/{$content->id}")
            ->assertOk()
            ->assertSee('href="'.self::CDN.'/imagenes/a_medium.webp" media="(max-width: 480px)"', false)
            ->assertSee('href="'.self::CDN.'/imagenes/a.webp" media="not all and (max-width: 480px)"', false);
    }
}
