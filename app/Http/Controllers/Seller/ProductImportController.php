<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Seller bulk listing from a CSV (Excel / Google Sheets export). Step 1 uploads the file;
 * step 2 lets the seller match their own column names to our fields; step 3 creates the listings.
 */
class ProductImportController extends Controller
{
    // shortcut: rows are imported inside the request, so the file is capped; move to a queued job if sellers need thousands.
    public const MAX_ROWS = 200;

    /** Our fields, and the column names we guess them from. */
    public const FIELDS = [
        'name' => ['Title *', ['title', 'name', 'product name', 'product title', 'item title', 'item name']],
        'price' => ['Price *', ['price', 'regular price', 'list price', 'start price', 'buy it now price', 'startprice', 'current price', 'standard price']],
        'stock' => ['Quantity *', ['quantity', 'qty', 'stock', 'inventory', 'available quantity', 'quantity available']],
        'category' => ['Category', ['category', 'subcategory', 'category name', 'product type']],
        'sale_price' => ['Sale price', ['sale price', 'discount price', 'special price']],
        'condition' => ['Condition', ['condition', 'item condition', 'conditionid', 'condition id']],
        'description' => ['Description', ['description', 'product description', 'body', 'details', 'item description']],
        'brand' => ['Brand', ['brand', 'manufacturer', 'make']],
        'sku' => ['SKU', ['sku', 'custom label', 'custom label (sku)', 'customlabel', 'seller sku', 'item number', 'product code']],
        'image' => ['Main image URL', ['image', 'image url', 'main image', 'picture url', 'picurl', 'photo', 'image src', 'main image url']],
        'gallery' => ['More image URLs', ['more images', 'additional images', 'gallery', 'other images', 'images']],
    ];

    public function index(Request $request)
    {
        return view('seller.center.products.import', ['seller' => $request->user()->seller, 'step' => 'upload']);
    }

    public function sample()
    {
        $rows = [
            ['Title', 'Price', 'Sale price', 'Quantity', 'Category', 'Condition', 'Description', 'Brand', 'SKU', 'Image URL', 'More image URLs', 'Color', 'Material'],
            ['Oak coffee table', '249.00', '', '5', 'Furniture > Tables', 'New', 'Solid oak, 120 x 60 cm.', 'Oakline', 'OAK-CT-1', 'https://example.com/oak-table.jpg', 'https://example.com/oak-2.jpg | https://example.com/oak-3.jpg', 'Natural', 'Oak'],
        ];
        $csv = implode("\n", array_map(fn ($r) => implode(',', array_map(fn ($c) => '"' . str_replace('"', '""', $c) . '"', $r)), $rows)) . "\n";

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="listings-template.csv"']);
    }

    public function upload(Request $request)
    {
        $seller = $request->user()->seller;
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,tsv', 'max:5120']], ['file.mimes' => 'Upload a .csv file, or the .txt report from Amazon. In Excel use File › Save As › CSV UTF-8.']);

        [$headers, $rows] = $this->read($request->file('file')->getRealPath());
        if (! $headers) {
            return back()->withErrors(['file' => 'That file has no header row.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Up to ' . self::MAX_ROWS . ' rows per file. Split it into smaller files.']);
        }

        $path = $request->file('file')->storeAs("imports/{$seller->id}", Str::uuid() . '.csv', 'local');
        session(['seller_import' => $path]);

        // eBay marks required columns "*Title" and Amazon writes "item-name": compare without those differences.
        $norm = array_map(fn ($h) => Str::of($h)->lower()->trim()->ltrim('*')->replace(['-', '_'], ' ')->squish()->value(), $headers);
        $guess = collect(self::FIELDS)->map(function ($f) use ($norm) {
            foreach ($f[1] as $alias) {
                if (($i = array_search($alias, $norm, true)) !== false) return $i;
            }

            return null;
        })->all();

        return view('seller.center.products.import', ['seller' => $seller, 'step' => 'map', 'headers' => $headers, 'preview' => array_slice($rows, 0, 3),
            'count' => count($rows), 'guess' => $guess, 'leaves' => $this->leaves()]);
    }

    public function run(Request $request)
    {
        $seller = $request->user()->seller;
        $path = session('seller_import');
        abort_unless($path && str_starts_with($path, "imports/{$seller->id}/") && Storage::disk('local')->exists($path), 404, 'Upload the file again.');

        [$headers, $rows] = $this->read(Storage::disk('local')->path($path));
        $cols = count($headers);
        $data = $request->validate([
            'map' => ['required', 'array'],
            'map.*' => ['nullable', 'integer', 'min:0', 'max:' . ($cols - 1)],
            'specific_cols' => ['nullable', 'array'],
            'specific_cols.*' => ['integer', 'min:0', 'max:' . ($cols - 1)],
            'default_category' => ['nullable', 'integer'],
            'default_condition' => ['required', 'in:' . implode(',', array_keys(Product::CONDITIONS))],
            'mode' => ['required', 'in:review,draft'],
        ]);
        $map = $data['map'];
        foreach (['name', 'price', 'stock'] as $req) {
            if (! isset($map[$req])) {
                return back()->withErrors(['map' => 'Match a column to ' . trim(self::FIELDS[$req][0], ' *') . '.']);
            }
        }

        $leaves = $this->leaves();
        // Lookup by "sub" (may match several) and by "parent > sub" (exact).
        $byKey = $leaves->toBase()->groupBy(fn ($c) => Str::lower($c->name))
            ->merge($leaves->toBase()->mapWithKeys(fn ($c) => [Str::lower(($c->parent ? $c->parent->name . ' > ' : '') . $c->name) => collect([$c])]));
        $default = $leaves->firstWhere('id', (int) ($data['default_category'] ?? 0));
        $products = app(ProductController::class);
        $made = ['review' => 0, 'draft' => 0];
        $errors = [];

        foreach ($rows as $n => $row) {
            $line = $n + 2; // header is line 1
            $cell = fn (string $f) => isset($map[$f]) ? trim((string) ($row[$map[$f]] ?? '')) : '';
            $money = fn (string $v) => $v === '' ? null : str_replace([',', '$', ' '], '', $v);

            $catText = Str::lower(str_replace(['›', '/'], '>', $cell('category')));
            $catText = preg_replace('/\s*>\s*/', ' > ', $catText);
            $found = $catText !== '' ? ($byKey[$catText] ?? collect()) : collect();
            $category = $found->count() === 1 ? $found->first() : ($catText === '' ? $default : null);
            $condition = $this->condition($cell('condition')) ?? $data['default_condition'];

            $v = Validator::make([
                'name' => $cell('name'), 'price' => $money($cell('price')), 'sale_price' => $money($cell('sale_price')), 'stock' => $cell('stock'),
                'description' => $cell('description') ?: null, 'brand' => $cell('brand') ?: null, 'sku' => $cell('sku') ?: null,
            ], [
                'name' => ['required', 'string', 'min:3', 'max:150'], 'price' => ['required', 'numeric', 'min:0.5', 'max:100000'],
                'sale_price' => ['nullable', 'numeric', 'min:0.5', 'lt:price'], 'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
                'description' => ['nullable', 'string', 'max:5000'], 'brand' => ['nullable', 'string', 'max:100'], 'sku' => ['nullable', 'string', 'max:60'],
            ]);
            if ($v->fails() || ! $category) {
                $why = $v->fails() ? $v->errors()->first() : ($found->count() > 1 ? "Category \"{$cell('category')}\" exists in more than one place: write it as Parent > Sub." : 'Category "' . ($cell('category') ?: '(empty)') . '" was not found. Pick a default category or fix the name.');
                $errors[] = "Row {$line}: {$why}";
                continue;
            }
            $attrs = $v->validated();

            $specs = collect($data['specific_cols'] ?? [])->mapWithKeys(fn ($i) => [trim($headers[$i]) => trim((string) ($row[$i] ?? ''))])->all();
            $pics = preg_split('/\s*\|\s*/', $cell('image'), -1, PREG_SPLIT_NO_EMPTY);
            [$image, $imgError] = $this->fetchImage($pics[0] ?? '');
            $missing = \App\Support\ListingRequirements::missing($category, ProductController::specifications(['specifics' => $specs]), $attrs['description'], $attrs['brand']);
            $draft = $data['mode'] === 'draft' || ! $image || $missing;
            if ($missing && $data['mode'] === 'review') {
                $errors[] = "Row {$line}: saved as a draft. " . implode(' ', $missing);
            }
            if (! $image && $data['mode'] === 'review') {
                $errors[] = "Row {$line}: saved as a draft, " . ($imgError ? "main image not added ({$imgError})." : 'no image URL. Add a photo to submit it.');
            }

            DB::transaction(function () use ($attrs, $category, $condition, $specs, $image, $draft, $seller, $products, $cell, $pics, $line, &$made, &$errors) {
                $product = Product::create([
                    'name' => $attrs['name'], 'category_id' => $category->id, 'description' => $attrs['description'], 'brand' => $attrs['brand'],
                    'price' => $attrs['price'], 'sale_price' => $attrs['sale_price'], 'stock' => (int) $attrs['stock'], 'sku' => $attrs['sku'],
                    'condition' => $condition, 'specifications' => ProductController::specifications(['specifics' => $specs]) ?: null,
                    'seller_id' => $seller->id, 'slug' => $products->uniqueSlug($attrs['name']), 'image' => $image,
                ] + ($draft ? ['is_active' => false, 'moderation_status' => 'draft'] : ['is_active' => true] + $products->reviewState($attrs + ['category_id' => $category->id])));

                if (str_starts_with((string) $product->moderation_note, 'Category check:')) {
                    $errors[] = "Row {$line}: waiting for our team. {$product->moderation_note}";
                }

                $more = array_merge(array_slice($pics, 1), preg_split('/[\s|,;]+/', $cell('gallery'), -1, PREG_SPLIT_NO_EMPTY));
                foreach (array_slice($more, 0, ProductController::MAX_GALLERY) as $i => $url) {
                    if ($path = $this->fetchImage($url)[0]) {
                        ProductImage::create(['product_id' => $product->id, 'image' => $path, 'type' => 'image', 'sort_order' => $i]);
                    }
                }
                $made[$draft ? 'draft' : 'review']++;
            });
        }

        Storage::disk('local')->delete($path);
        session()->forget('seller_import');

        return view('seller.center.products.import', ['seller' => $seller, 'step' => 'done', 'made' => $made, 'rowErrors' => $errors]);
    }

    /** @return array{0: array, 1: array} header row and data rows, as UTF-8, blank lines dropped */
    protected function read(string $file): array
    {
        $h = fopen($file, 'r');
        $utf8 = fn (array $r) => array_map(fn ($c) => \App\Support\Mojibake::fix(mb_check_encoding((string) $c, 'UTF-8') ? (string) $c : mb_convert_encoding((string) $c, 'UTF-8', 'Windows-1252')), $r);
        // Amazon's listing reports are tab-separated; everything else is comma-separated.
        $first = (string) fgets($h);
        $sep = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',';
        rewind($h);
        $headers = fgetcsv($h, null, $sep, $sep === "\t" ? "\0" : '"') ?: [];
        if ($headers) {
            $headers[0] = ltrim($headers[0], "\xEF\xBB\xBF"); // Excel's BOM
            $headers = $utf8($headers);
        }
        $rows = [];
        while (($r = fgetcsv($h, null, $sep, $sep === "\t" ? "\0" : '"')) !== false) {
            if (array_filter($r, fn ($c) => trim((string) $c) !== '')) {
                $rows[] = $utf8($r);
            }
        }
        fclose($h);

        return [$headers, $rows];
    }

    /** Categories a listing can sit in: subcategories, and top categories without any. */
    public function leaves()
    {
        return Category::where('is_active', true)->with('parent')
            ->whereDoesntHave('children', fn ($c) => $c->where('is_active', true))
            ->get()->sortBy(fn ($c) => ($c->parent?->name ?? $c->name) . ' ' . $c->name)->values();
    }

    public static function condition(string $text): ?string
    {
        $t = Str::of($text)->lower()->replace(['-', '_'], ' ')->squish()->value();
        if (ctype_digit($t)) {
            $n = (int) $t;

            return $n >= 1000
                // eBay ConditionID
                ? match (true) { $n === 1000 => 'new', $n < 2000 => 'open_box', $n < 3000 => 'refurbished', $n < 7000 => 'used', default => 'for_parts' }
                // Amazon item-condition: 11 New, 10 Refurbished, 1-4 Used, 5-8 Collectible
                : match (true) { $n === 11 => 'new', $n === 10 => 'refurbished', $n >= 1 && $n <= 8 => 'used', default => null };
        }
        foreach (Product::CONDITIONS as $key => $label) {
            if ($t === Str::lower($label) || $t === str_replace('_', ' ', $key)) return $key;
        }

        return match (true) {
            $t === '' => null,
            str_contains($t, 'refurb') => 'refurbished',
            str_contains($t, 'open') => 'open_box',
            str_contains($t, 'part') => 'for_parts',
            str_contains($t, 'used') || str_contains($t, 'pre owned') => 'used',
            str_contains($t, 'new') => 'new',
            default => null,
        };
    }

    /**
     * Downloads a seller-given image URL into storage. Only public http(s) hosts are fetched and redirects
     * are not followed, so a URL cannot make the server read its own network.
     * @return array{0: ?string, 1: ?string} stored path, or why it was skipped
     */
    public static function fetchImage(string $url): array
    {
        if ($url === '') return [null, null];
        $host = parse_url($url, PHP_URL_HOST);
        if (! preg_match('#^https?://#i', $url) || ! $host) return [null, 'not a web address'];
        $ips = gethostbynamel($host) ?: [];
        if (! $ips || collect($ips)->contains(fn ($ip) => ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
            return [null, 'address not reachable'];
        }

        try {
            $res = Http::timeout(8)->withoutRedirecting()->withOptions(['stream' => false])->get($url);
        } catch (\Throwable) {
            return [null, 'could not download'];
        }
        $body = $res->successful() ? $res->body() : '';
        if ($body === '' || strlen($body) > 4 * 1024 * 1024) return [null, $body === '' ? 'could not download' : 'larger than 4 MB'];

        $info = @getimagesizefromstring($body);
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        $min = config('images.slots.product.min');
        if (! $ext) return [null, 'not a JPG, PNG or WebP image'];
        if ($info[0] < $min[0] || $info[1] < $min[1]) return [null, "smaller than {$min[0]}×{$min[1]} px"];

        $path = 'products/' . Str::random(40) . '.' . $ext;
        Storage::disk('public')->put($path, $body);

        return [$path, null];
    }
}
