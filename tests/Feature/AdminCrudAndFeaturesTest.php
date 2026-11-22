<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\GalleryCategory;
use App\Models\GalleryPhoto;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminCrudAndFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create();
    }

    public function test_article_full_crud_image_upload_toggle_feature_and_pagination(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $cat = ArticleCategory::create(['name' => 'Santunan', 'color' => '#2563eb', 'sort_order' => 1]);

        // Create with image upload
        $this->actingAs($admin)
            ->post('/admin/berita', [
                'title' => 'Penyaluran Santunan Uji Coba',
                'slug' => 'penyaluran-santunan-uji-coba',
                'excerpt' => 'Ringkasan berita pengujian.',
                'content' => '<p>Isi berita lengkap untuk pengujian fitur CRUD artikel.</p>',
                'status' => 'published',
                'is_featured' => true,
                'article_category_id' => $cat->id,
                'image' => UploadedFile::fake()->image('cover.png', 1200, 800),
            ])
            ->assertRedirect(route('admin.berita.index'))
            ->assertSessionHas('success');

        $article = Article::where('slug', 'penyaluran-santunan-uji-coba')->firstOrFail();
        $firstImage = $article->image_path;
        $this->assertNotNull($firstImage);
        Storage::disk('public')->assertExists($firstImage);

        // Duplicate slug rejected with validation error (not 500)
        $this->actingAs($admin)
            ->post('/admin/berita', [
                'title' => 'Artikel Lain',
                'slug' => 'penyaluran-santunan-uji-coba',
                'content' => '<p>Isi berita lain dengan slug duplikat untuk pengujian.</p>',
                'status' => 'published',
            ])
            ->assertSessionHasErrors('slug');

        // Edit page loads real article
        $this->actingAs($admin)
            ->get("/admin/berita/{$article->id}/edit")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/ArticleForm')
                ->where('title', 'Ubah Berita')
                ->where('article.id', $article->id)
            );

        // Update with POST + _method=put and new image replaces & deletes old image
        $this->actingAs($admin)
            ->post("/admin/berita/{$article->id}", [
                '_method' => 'put',
                'title' => 'Penyaluran Santunan Diperbarui',
                'slug' => 'penyaluran-santunan-uji-coba',
                'content' => '<p>Isi berita yang telah diperbarui dengan lengkap.</p>',
                'status' => 'published',
                'article_category_id' => $cat->id,
                'image' => UploadedFile::fake()->image('cover-new.jpg', 900, 600),
            ])
            ->assertRedirect(route('admin.berita.index'));

        $article->refresh();
        $secondImage = $article->image_path;
        $this->assertNotSame($firstImage, $secondImage);
        Storage::disk('public')->assertMissing($firstImage);
        Storage::disk('public')->assertExists($secondImage);

        // Remove image via hapus_gambar
        $this->actingAs($admin)
            ->post("/admin/berita/{$article->id}", [
                '_method' => 'put',
                'title' => 'Penyaluran Santunan Diperbarui',
                'slug' => 'penyaluran-santunan-uji-coba',
                'content' => '<p>Isi berita yang telah diperbarui dengan lengkap.</p>',
                'status' => 'published',
                'hapus_gambar' => true,
            ])
            ->assertRedirect(route('admin.berita.index'));

        $article->refresh();
        $this->assertNull($article->image_path);
        Storage::disk('public')->assertMissing($secondImage);

        // Toggle draft/published
        $this->actingAs($admin)->patch("/admin/berita/{$article->id}/toggle")->assertRedirect();
        $this->assertSame('draft', $article->fresh()->status);

        $this->actingAs($admin)->patch("/admin/berita/{$article->id}/toggle")->assertRedirect();
        $this->assertSame('published', $article->fresh()->status);

        // Feature toggle unsets previous featured
        $other = Article::create([
            'title' => 'Berita Sorotan Baru',
            'content' => '<p>Isi berita sorotan kedua untuk pengujian.</p>',
            'status' => 'published',
            'is_featured' => false,
            'published_at' => now()->toDateString(),
        ]);

        $this->actingAs($admin)->patch("/admin/berita/{$other->id}/feature")->assertRedirect();
        $this->assertTrue($other->fresh()->is_featured);
        $this->assertFalse($article->fresh()->is_featured);

        // Public pagination (10 published articles -> page 2 has 1 item)
        for ($i = 1; $i <= 8; $i++) {
            Article::create([
                'title' => "Berita Paginasi {$i}",
                'content' => '<p>Isi berita paginasi lengkap untuk pengujian halaman dua.</p>',
                'status' => 'published',
                'published_at' => now()->subDays($i)->toDateString(),
            ]);
        }

        $this->get('/berita?page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('public/ArticleIndex')
                ->where('articles.current_page', 2)
                ->where('articles.last_page', 2)
                ->has('articles.data', 1)
            );

        // Delete article
        $this->actingAs($admin)->delete("/admin/berita/{$article->id}")->assertRedirect();
        $this->assertDatabaseMissing('articles', ['id' => $article->id]);
    }

    public function test_article_and_gallery_category_crud_handles_duplicates_and_defaults(): void
    {
        $admin = $this->admin();

        // Article categories
        $this->actingAs($admin)
            ->post('/admin/kategori-berita', ['name' => 'Sosialisasi', 'color' => '', 'sort_order' => ''])
            ->assertRedirect()
            ->assertSessionHas('success');

        $artCat = ArticleCategory::where('name', 'Sosialisasi')->firstOrFail();
        $this->assertSame('#2563eb', $artCat->color);
        $this->assertSame(0, $artCat->sort_order);

        // Duplicate name rejected (validation error, not 500)
        $this->actingAs($admin)
            ->post('/admin/kategori-berita', ['name' => 'Sosialisasi'])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)
            ->put("/admin/kategori-berita/{$artCat->id}", ['name' => 'Sosialisasi Baru', 'color' => '#10b981', 'sort_order' => 2])
            ->assertRedirect();
        $this->assertSame('Sosialisasi Baru', $artCat->fresh()->name);

        $this->actingAs($admin)->delete("/admin/kategori-berita/{$artCat->id}")->assertRedirect();
        $this->assertDatabaseMissing('article_categories', ['id' => $artCat->id]);

        // Gallery categories
        $this->actingAs($admin)
            ->post('/admin/kategori-galeri', ['name' => 'Kegiatan', 'sort_order' => ''])
            ->assertRedirect()
            ->assertSessionHas('success');

        $galCat = GalleryCategory::where('name', 'Kegiatan')->firstOrFail();
        $this->actingAs($admin)
            ->post('/admin/kategori-galeri', ['name' => 'Kegiatan'])
            ->assertSessionHasErrors('name');

        $this->actingAs($admin)
            ->put("/admin/kategori-galeri/{$galCat->id}", ['name' => 'Kegiatan Kantor', 'sort_order' => 3])
            ->assertRedirect();
        $this->assertSame('Kegiatan Kantor', $galCat->fresh()->name);

        $this->actingAs($admin)->delete("/admin/kategori-galeri/{$galCat->id}")->assertRedirect();
        $this->assertDatabaseMissing('gallery_categories', ['id' => $galCat->id]);
    }

    public function test_gallery_photo_full_crud_draft_visibility_and_route_model_binding(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $cat = GalleryCategory::create(['name' => 'Lapangan', 'sort_order' => 1]);

        // Upload published photo
        $this->actingAs($admin)
            ->post('/admin/galeri', [
                'title' => 'Foto Publik',
                'caption' => 'Kegiatan publik.',
                'gallery_category_id' => $cat->id,
                'is_published' => true,
                'image' => UploadedFile::fake()->image('pub.png', 800, 600),
            ])
            ->assertRedirect(route('admin.galeri.index'));

        // Upload draft photo (must persist as is_published = false!)
        $this->actingAs($admin)
            ->post('/admin/galeri', [
                'title' => 'Foto Draft',
                'caption' => 'Hanya internal.',
                'gallery_category_id' => $cat->id,
                'is_published' => false,
                'image' => UploadedFile::fake()->image('draft.png', 800, 600),
            ])
            ->assertRedirect(route('admin.galeri.index'));

        $pub = GalleryPhoto::where('title', 'Foto Publik')->firstOrFail();
        $draft = GalleryPhoto::where('title', 'Foto Draft')->firstOrFail();

        $this->assertTrue($pub->is_published);
        $this->assertFalse($draft->is_published);
        Storage::disk('public')->assertExists($pub->image_path);

        // Public gallery only shows published
        $this->get('/galeri')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('public/GalleryIndex')
                ->has('photos.data', 1)
                ->where('photos.data.0.id', $pub->id)
            );

        // Edit binds REAL photo (previously broken due to {galeri} vs $photo mismatch)
        $this->actingAs($admin)
            ->get("/admin/galeri/{$pub->id}/edit")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/GalleryForm')
                ->where('photo.id', $pub->id)
                ->where('photo.title', 'Foto Publik')
            );

        $oldPath = $pub->image_path;

        // Update photo & replace image via POST + _method=put
        $this->actingAs($admin)
            ->post("/admin/galeri/{$pub->id}", [
                '_method' => 'put',
                'title' => 'Foto Publik Diperbarui',
                'caption' => 'Caption baru.',
                'gallery_category_id' => $cat->id,
                'is_published' => true,
                'image' => UploadedFile::fake()->image('pub-v2.jpg', 900, 700),
            ])
            ->assertRedirect(route('admin.galeri.index'));

        $pub->refresh();
        $this->assertSame('Foto Publik Diperbarui', $pub->title);
        $this->assertNotSame($oldPath, $pub->image_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($pub->image_path);

        // Delete photo removes DB row AND image file
        $currentPath = $pub->image_path;
        $this->actingAs($admin)
            ->delete("/admin/galeri/{$pub->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('gallery_photos', ['id' => $pub->id]);
        Storage::disk('public')->assertMissing($currentPath);
    }

    public function test_asset_and_asset_category_full_crud_route_binding_and_exports(): void
    {
        $admin = $this->admin();

        // Create asset category
        $this->actingAs($admin)
            ->post('/admin/kategori-aset', [
                'name' => 'Elektronik',
                'code' => 'ELK',
                'description' => 'Perangkat elektronik',
                'sort_order' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cat = AssetCategory::where('code', 'ELK')->firstOrFail();

        // Create asset with auto-generated code
        $this->actingAs($admin)
            ->post('/admin/inventaris', [
                'asset_category_id' => $cat->id,
                'name' => '=SUM(1+1) Proyektor Epson',
                'brand_spec' => '+Epson EB-X500',
                'location' => 'Ruang Rapat',
                'acquisition_date' => now()->subYears(6)->toDateString(),
                'acquisition_value' => 7500000,
                'condition_status' => 'baik',
                'notes' => '@catatan uji formula',
            ])
            ->assertRedirect(route('admin.inventaris.index'));

        $asset = Asset::firstOrFail();
        $this->assertStringStartsWith('JR-TSK-ELK-', $asset->asset_code);

        // Duplicate asset_code rejected with validation error (not 500)
        $this->actingAs($admin)
            ->post('/admin/inventaris', [
                'asset_code' => strtolower($asset->asset_code),
                'asset_category_id' => $cat->id,
                'name' => 'Duplikat',
                'location' => 'Gudang',
                'condition_status' => 'baik',
            ])
            ->assertSessionHasErrors('asset_code');

        // Edit binds REAL asset (previously broken due to {inventari} vs $asset mismatch)
        $this->actingAs($admin)
            ->get("/admin/inventaris/{$asset->id}/edit")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/AssetForm')
                ->where('asset.id', $asset->id)
                ->where('asset.asset_code', $asset->asset_code)
            );

        // Update persists changes
        $this->actingAs($admin)
            ->put("/admin/inventaris/{$asset->id}", [
                'asset_code' => $asset->asset_code,
                'asset_category_id' => $cat->id,
                'name' => '=SUM(1+1) Proyektor Updated',
                'brand_spec' => '+Epson EB-X500',
                'location' => 'Ruang Pelayanan',
                'acquisition_date' => now()->subYears(6)->toDateString(),
                'acquisition_value' => 8000000,
                'condition_status' => 'servis',
                'notes' => '@catatan uji formula',
            ])
            ->assertRedirect(route('admin.inventaris.index'));

        $asset->refresh();
        $this->assertSame('Ruang Pelayanan', $asset->location);
        $this->assertSame('servis', $asset->condition_status);

        // Cannot delete category while it still has assets
        $this->actingAs($admin)
            ->delete("/admin/kategori-aset/{$cat->id}")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('asset_categories', ['id' => $cat->id]);

        // Export CSV: valid UTF-8 BOM + formula neutralized
        $csvResponse = $this->actingAs($admin)->get('/admin/inventaris/ekspor/csv');
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
        $this->assertStringContainsString("'=SUM(1+1) Proyektor Updated", $csvContent);
        $this->assertStringContainsString("'+Epson EB-X500", $csvContent);
        $this->assertStringContainsString("'@catatan uji formula", $csvContent);

        // Export CSV with invalid filter fails BEFORE streaming (302 validation error)
        $this->actingAs($admin)
            ->get('/admin/inventaris/ekspor/csv?status=invalid')
            ->assertStatus(302)
            ->assertSessionHasErrors('status');

        // Export Excel: valid XLSX ZIP binary (PK header)
        $excelResponse = $this->actingAs($admin)->get('/admin/inventaris/ekspor/excel');
        $excelResponse->assertOk();
        $xlsxBytes = file_get_contents($excelResponse->getFile()->getPathname());
        $this->assertStringStartsWith('PK', (string) $xlsxBytes);

        // Export PDF: valid PDF binary (%PDF header)
        $pdfResponse = $this->actingAs($admin)->get('/admin/inventaris/ekspor/pdf');
        $pdfResponse->assertOk();
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());

        // Delete asset actually removes row from DB
        $this->actingAs($admin)->delete("/admin/inventaris/{$asset->id}")->assertRedirect();
        $this->assertDatabaseMissing('assets', ['id' => $asset->id]);

        // Now category deletion succeeds
        $this->actingAs($admin)->delete("/admin/kategori-aset/{$cat->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('asset_categories', ['id' => $cat->id]);
    }

    public function test_settings_update_all_fields_and_image_uploads(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/pengaturan', [
                '_method' => 'put',
                'nama_instansi' => 'PT Jasa Raharja',
                'hero_cta_utama_label' => 'Alur Klaim Baru',
                'hero_cta_utama_url' => '#alur-santunan',
                'maklumat_judul' => 'Maklumat Terbaru',
                'maklumat_waktu' => 'Senin-Jumat 08.00-16.00',
                'sosial_instagram' => 'https://instagram.com/jasaraharja',
                'tampilkan_statistik' => '1',
                'tampilkan_ringkasan_aset' => '0',
                'hero_gambar' => UploadedFile::fake()->image('hero.png', 1400, 700),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $heroPath = Setting::text('hero_gambar');
        $this->assertNotEmpty($heroPath);
        Storage::disk('public')->assertExists($heroPath);
        $this->assertSame('Alur Klaim Baru', Setting::text('hero_cta_utama_label'));
        $this->assertSame('Maklumat Terbaru', Setting::text('maklumat_judul'));
        $this->assertSame('https://instagram.com/jasaraharja', Setting::text('sosial_instagram'));
        $this->assertTrue(Setting::bool('tampilkan_statistik'));
        $this->assertFalse(Setting::bool('tampilkan_ringkasan_aset'));

        // Replacing hero_gambar deletes old file
        $this->actingAs($admin)
            ->post('/admin/pengaturan', [
                '_method' => 'put',
                'hero_gambar' => UploadedFile::fake()->image('hero2.jpg', 1200, 600),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $newHeroPath = Setting::text('hero_gambar');
        $this->assertNotSame($heroPath, $newHeroPath);
        Storage::disk('public')->assertMissing($heroPath);
        Storage::disk('public')->assertExists($newHeroPath);
    }

    public function test_visitor_clear_all_and_admin_page_titles_and_removed_show_routes(): void
    {
        $admin = $this->admin();

        VisitorLog::create([
            'ip_address' => '10.0.0.1',
            'url' => '/',
            'method' => 'GET',
            'device_type' => 'desktop',
            'platform' => 'Windows',
            'browser' => 'Chrome',
            'country' => 'ID',
        ]);

        $this->actingAs($admin)
            ->post('/admin/pengunjung/clear')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, VisitorLog::count());

        // Verify adminShell passes non-empty title & pageTitle on admin pages
        foreach ([
            '/admin' => 'Ringkasan Dashboard',
            '/admin/berita' => 'Kelola Berita',
            '/admin/galeri' => 'Kelola Galeri Foto',
            '/admin/inventaris' => 'Inventaris Aset Tetap',
            '/admin/pengunjung' => 'Data Pengunjung Web',
            '/admin/pengaturan' => 'Pengaturan Situs',
        ] as $url => $expectedTitle) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('title', $expectedTitle)
                    ->where('pageTitle', $expectedTitle)
                );
        }

        // Unimplemented show routes must not throw 500
        $this->actingAs($admin)->get('/admin/berita/1')->assertStatus(405);
        $this->actingAs($admin)->get('/admin/galeri/1')->assertStatus(405);
        $this->actingAs($admin)->get('/admin/inventaris/1')->assertStatus(405);
    }
}
