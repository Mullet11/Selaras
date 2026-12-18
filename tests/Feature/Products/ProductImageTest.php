<?php

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** PNG asli buatan sendiri (tanpa ekstensi GD). $padding menambah byte di akhir agar ukuran file besar. */
function fotoPng(int $width = 2, int $height = 2, int $padding = 0, string $name = 'foto produk.png'): UploadedFile
{
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $raw = str_repeat("\x00".str_repeat("\xff\x00\x00", min($width, 4)), min($height, 4));
    $png = "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        .$chunk('IDAT', gzcompress($raw))
        .$chunk('IEND', '')
        .str_repeat("\x00", $padding);

    return UploadedFile::fake()->createWithContent($name, $png);
}

function dataProdukFoto(array $override = []): array
{
    return array_merge([
        'sku' => 'HJB-901',
        'name' => 'Pashmina Uji Foto',
        'category' => 'Hijab',
        'price' => 45000,
        'min_stock' => 5,
        'initial_stock' => 10,
        'marketplaces' => tokoSimulasi()->pluck('id')->all(),
    ], $override);
}

function ubahProdukFoto(Product $product, array $override = []): array
{
    return array_merge([
        '_method' => 'put',
        'sku' => $product->sku,
        'name' => $product->name,
        'category' => $product->category,
        'price' => $product->price,
        'min_stock' => $product->min_stock,
    ], $override);
}

beforeEach(fn () => Storage::fake('public'));

test('foto valid disimpan di disk public dengan nama acak, browser hanya menerima image_url', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();

    $this->actingAs($admin)
        ->post(route('products.store'), dataProdukFoto(['image' => fotoPng()]))
        ->assertRedirect(route('products.index'))
        ->assertSessionHasNoErrors();

    $product = Product::where('sku', 'HJB-901')->firstOrFail();
    expect($product->image_path)->toStartWith('products/')
        ->and($product->image_path)->not->toContain('foto produk')
        ->and($product->image_path)->toEndWith('.png');
    Storage::disk('public')->assertExists($product->image_path);

    $this->actingAs($admin)
        ->get(route('products.index'))
        ->assertInertia(fn ($page) => $page
            ->where('products.data.0.image_url', Storage::disk('public')->url($product->image_path))
            ->missing('products.data.0.image_path'));
});

test('produk tanpa foto tetap bisa disimpan dan image_url bernilai null', function () {
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($owner)->post(route('products.store'), dataProdukFoto())->assertSessionHasNoErrors();

    expect(Product::where('sku', 'HJB-901')->value('image_path'))->toBeNull();
    $this->actingAs($owner)
        ->get(route('products.index'))
        ->assertInertia(fn ($page) => $page->where('products.data.0.image_url', null));
});

test('foto ditolak bila SVG, GIF, bukan gambar, lebih dari 2 MB, atau lebih dari 4000 px', function (UploadedFile $file) {
    $admin = User::factory()->role(Role::AdminGudang)->create();

    $this->actingAs($admin)
        ->post(route('products.store'), dataProdukFoto(['image' => $file]))
        ->assertSessionHasErrors('image');

    expect(Product::where('sku', 'HJB-901')->exists())->toBeFalse();
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'SVG' => fn () => UploadedFile::fake()->createWithContent('foto.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'GIF' => fn () => UploadedFile::fake()->createWithContent('foto.gif', "GIF89a\x01\x00\x01\x00\x00\x00\x00;"),
    'teks berekstensi jpg' => fn () => UploadedFile::fake()->createWithContent('foto.jpg', 'bukan gambar'),
    'lebih dari 2 MB' => fn () => fotoPng(padding: 2100 * 1024),
    'lebih dari 4000 px' => fn () => fotoPng(width: 5000, height: 10),
]);

test('mengganti foto menghapus file lama', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();
    $product = produkDenganStok(10);

    $this->actingAs($admin)->post(route('products.update', $product), ubahProdukFoto($product, ['image' => fotoPng()]))->assertSessionHasNoErrors();
    $old = $product->fresh()->image_path;
    Storage::disk('public')->assertExists($old);

    $this->actingAs($admin)->post(route('products.update', $product), ubahProdukFoto($product, ['image' => fotoPng(3, 3)]))->assertSessionHasNoErrors();
    $new = $product->fresh()->image_path;

    expect($new)->not->toBe($old);
    Storage::disk('public')->assertExists($new);
    Storage::disk('public')->assertMissing($old);
});

test('remove_image menghapus foto dan filenya', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();
    $product = produkDenganStok(10);
    $this->actingAs($admin)->post(route('products.update', $product), ubahProdukFoto($product, ['image' => fotoPng()]));
    $path = $product->fresh()->image_path;

    $this->actingAs($admin)
        ->post(route('products.update', $product), ubahProdukFoto($product, ['remove_image' => '1']))
        ->assertSessionHasNoErrors();

    expect($product->fresh()->image_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('mengubah produk tanpa mengirim foto tidak menyentuh foto yang ada', function () {
    $admin = User::factory()->role(Role::AdminGudang)->create();
    $product = produkDenganStok(10);
    $this->actingAs($admin)->post(route('products.update', $product), ubahProdukFoto($product, ['image' => fotoPng()]));
    $path = $product->fresh()->image_path;

    $this->actingAs($admin)->post(route('products.update', $product), ubahProdukFoto($product, ['name' => 'Nama Baru']))->assertSessionHasNoErrors();

    expect($product->fresh()->image_path)->toBe($path);
    Storage::disk('public')->assertExists($path);
});

test('staf tidak bisa mengunggah foto produk', function () {
    $staf = User::factory()->role(Role::Staf)->create();
    $product = produkDenganStok(10);

    $this->actingAs($staf)
        ->post(route('products.update', $product), ubahProdukFoto($product, ['image' => fotoPng()]))
        ->assertForbidden();

    $this->actingAs($staf)
        ->post(route('products.store'), dataProdukFoto(['image' => fotoPng()]))
        ->assertForbidden();

    expect($product->fresh()->image_path)->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('filter foto=belum dan jumlah pengingat hanya untuk peran yang boleh mengubah produk', function () {
    $tanpaFoto = produkDenganStok(5, attributes: ['name' => 'A Tanpa Foto']);
    $berFoto = produkDenganStok(5, attributes: ['name' => 'B Ada Foto']);
    $berFoto->forceFill(['image_path' => 'products/contoh.png'])->save();

    $this->actingAs(User::factory()->role(Role::AdminGudang)->create())
        ->get(route('products.index', ['foto' => 'belum']))
        ->assertInertia(fn ($page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.id', $tanpaFoto->id)
            ->where('filters.foto', 'belum')
            ->where('missingPhotoCount', 1));

    $this->actingAs(User::factory()->role(Role::Staf)->create())
        ->get(route('products.index'))
        ->assertInertia(fn ($page) => $page->has('products.data', 2)->where('missingPhotoCount', 0));

    $this->actingAs(User::factory()->role(Role::Owner)->create())
        ->get(route('products.index', ['foto' => 'semua']))
        ->assertSessionHasErrors('foto');
});

test('thumbnail ikut terkirim di Stok Pusat, Simulasi, Marketplace, dan Dasbor tanpa path mentah', function () {
    $owner = User::factory()->role(Role::Owner)->create();
    $product = produkDenganStok(2, attributes: ['category' => 'Makeup', 'min_stock' => 5]);
    $product->forceFill(['image_path' => 'products/lip.png'])->save();
    $url = Storage::disk('public')->url('products/lip.png');

    $this->actingAs($owner)->get(route('stock.index'))
        ->assertInertia(fn ($page) => $page->where('rows.data.0.image_url', $url)->where('rows.data.0.category', 'Makeup')->missing('rows.data.0.image_path'));

    $this->actingAs($owner)->get(route('simulation.index'))
        ->assertInertia(fn ($page) => $page->where('products.0.image_url', $url)->missing('products.0.image_path'));

    $this->actingAs($owner)->get(route('marketplaces.index'))
        ->assertInertia(fn ($page) => $page->where('listings.0.image_url', $url)->missing('listings.0.image_path'));

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('lowStock.items.0.image_url', $url)->missing('lowStock.items.0.image_path'));
});
