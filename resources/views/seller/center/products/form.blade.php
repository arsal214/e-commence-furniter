@extends('seller.center.layout')
@section('title', $product->exists ? 'Edit product' : 'Add product')

@section('content')
@php
  $exists = $product->exists;
  $rowsFor = function (string $type) use ($product) {
      $old = old($type === 'color' ? 'colors' : 'sizes');
      $rows = $old ?? $product->variants->where('type', $type)->map(fn ($v) => ['value' => $v->value, 'price' => $v->price, 'stock' => $v->stock, 'sku' => $v->sku])->values()->all();

      return array_pad($rows, max(3, count($rows) + 1), []);
  };
@endphp

<form method="POST" enctype="multipart/form-data" data-once class="sc-form"
      action="{{ $exists ? route('seller.products.update', $product) : route('seller.products.store') }}">
  @csrf
  @if($exists) @method('PUT') @endif

  @if($errors->any())<div class="pg-alert err" role="alert">Please fix the {{ $errors->count() }} highlighted {{ Str::plural('problem', $errors->count()) }} below.</div>@endif

  <div class="sc-edit">
  <div class="sc-edit__main">
  <section class="sc-box">
    <h2>Basics</h2>
    <x-pg.field label="Title" name="name" :value="$product->name" required />
    @php
      $catNow = old('category_id', $product->category_id);
      $catMain = $categories->first(fn ($c) => $c->id == $catNow || $c->children->contains('id', $catNow));
      // Childless top categories are their own leaf, so the second list offers the category itself.
      $leafInfo = fn ($s) => ['id' => $s->id, 'name' => $s->name, 'specifics' => \App\Support\ListingRequirements::fields($s),
          'required' => \App\Support\ListingRequirements::for($s)['specifics'], 'sizes' => \App\Support\ListingRequirements::for($s)['sizes']];
      $catTree = $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name,
          'subs' => $c->children->isEmpty() ? [$leafInfo($c)] : $c->children->map($leafInfo)->values()])->values();
      // Saved specifics by label; the ones the category does not ask for show as the seller's own rows.
      $specNow = old('specifics', collect($product->specifications ?? [])->pluck('value', 'label')->all());
      $catLeaf = collect($catTree->firstWhere('id', $catMain?->id)['subs'] ?? [])->firstWhere('id', $catNow);
      $catSpecs = $catLeaf['specifics'] ?? [];
      $customNow = old('custom_specs', collect($product->specifications ?? [])->reject(fn ($r) => in_array($r['label'] ?? '', $catSpecs, true))->values()->all());
    @endphp
    <div class="sc-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      <label class="pg-field {{ $errors->has('category_id') ? 'has-err' : '' }}">Category
        <select id="cat-main" required>
          <option value="">Choose a category…</option>
          @foreach($catTree as $c)<option value="{{ $c['id'] }}" data-search="{{ collect($c['subs'])->pluck('name')->implode(' ') }}" @selected($catMain?->id == $c['id'])>{{ $c['name'] }}</option>@endforeach
        </select>
      </label>
      <label class="pg-field {{ $errors->has('category_id') ? 'has-err' : '' }}">Subcategory
        <select name="category_id" id="cat-sub" required @disabled(! $catMain)>
          <option value="">{{ $catMain ? 'Choose a subcategory…' : 'Choose a category first' }}</option>
          @foreach($catTree->firstWhere('id', $catMain?->id)['subs'] ?? [] as $sub)
            <option value="{{ $sub['id'] }}" @selected($catNow == $sub['id'])>{{ $sub['name'] }}</option>
          @endforeach
        </select>
        @error('category_id')<span class="err">{{ $message }}</span>@enderror
      </label>
    </div>
    <label class="pg-field {{ $errors->has('condition') ? 'has-err' : '' }}">Condition
      <select name="condition" required>
        @foreach(\App\Models\Product::CONDITIONS as $k => $label)<option value="{{ $k }}" @selected(old('condition', $product->condition ?? 'new') === $k)>{{ $label }}</option>@endforeach
      </select>
      @error('condition')<span class="err">{{ $message }}</span>@enderror
    </label>
    <label class="pg-field {{ $errors->has('description') ? 'has-err' : '' }}">Description * <small class="pg-muted">(at least {{ \App\Support\ListingRequirements::MIN_DESCRIPTION }} characters)</small>
      <textarea name="description" rows="5" maxlength="5000">{{ old('description', $product->description) }}</textarea>
      @error('description')<span class="err">{{ $message }}</span>@enderror
    </label>
    <x-pg.field label="Brand (optional)" name="brand" :value="$product->brand" />
  </section>

  @php $fmt = old('listing_type', $product->listing_type ?? 'fixed'); $locked = $product->exists && $product->isAuction() && $product->bids()->exists(); @endphp
  <section class="sc-box">
    <h2>Format, price and stock</h2>
    @if($locked)<p class="pg-muted" style="font-size:13px">This auction has bids, so its price, format and end time cannot change.</p>@endif
    <div style="display:flex;gap:16px;flex-wrap:wrap;font-weight:600;font-size:14px">
      <label><input type="radio" name="listing_type" value="fixed" @checked($fmt !== 'auction') @disabled($locked)> Buy It Now (fixed price)</label>
      <label><input type="radio" name="listing_type" value="auction" @checked($fmt === 'auction') @disabled($locked)> Auction</label>
    </div>
    <div class="pg-grid two" data-fmt="fixed" @if($fmt === 'auction') hidden @endif>
      <x-pg.field label="Price (USD)" name="price" type="number" step="0.01" min="0.5" inputmode="decimal" :value="$product->price" />
      <x-pg.field label="Sale price (optional)" name="sale_price" type="number" step="0.01" min="0.5" inputmode="decimal" :value="$product->sale_price" />
      <x-pg.field label="Stock" name="stock" type="number" min="0" inputmode="numeric" :value="$product->stock ?? 0" hint="With colors or sizes, leave this: it is added up from their stock" />
    </div>
    <div class="pg-grid two" data-fmt="auction" @if($fmt !== 'auction') hidden @endif>
      <x-pg.field label="Starting bid (USD)" name="start_price" type="number" step="0.01" min="0.5" inputmode="decimal" :value="$product->start_price" />
      <x-pg.field label="Reserve price (optional, hidden)" name="reserve_price" type="number" step="0.01" min="0.5" inputmode="decimal" :value="$product->reserve_price" hint="It will not sell below this" />
      <label class="pg-field {{ $errors->has('auction_days') ? 'has-err' : '' }}">Duration
        <select name="auction_days" @disabled($locked)>@foreach(\App\Services\AuctionService::DURATIONS as $d)<option value="{{ $d }}" @selected(old('auction_days', '7') == $d)>{{ $d }} {{ Str::plural('day', (int) $d) }}</option>@endforeach</select>
        @if($product->auction_ends_at)<small class="pg-muted">Ends {{ $product->auction_ends_at->format('M j, g:i A') }}</small>@endif
        @error('auction_days')<span class="err">{{ $message }}</span>@enderror
      </label>
    </div>
    <div class="pg-grid two">
      <x-pg.field label="SKU (optional)" name="sku" :value="$product->sku" />
    </div>
    <script>
      document.querySelectorAll('input[name=listing_type]').forEach(function (r) {
        r.addEventListener('change', function () {
          document.querySelectorAll('[data-fmt]').forEach(function (b) { b.hidden = b.dataset.fmt !== r.value; });
        });
      });
    </script>
  </section>

  <section class="sc-box">
    <h2>Shipping and personalization</h2>
    <div class="pg-grid two">
      <x-pg.field label="Shipping cost (USD, empty = use shipping policy)" name="shipping_cost" type="number" step="0.01" min="0" inputmode="decimal" :value="$product->shipping_cost" />
      <x-pg.field label="Each additional item (optional)" name="shipping_cost_each" type="number" step="0.01" min="0" inputmode="decimal" :value="$product->shipping_cost_each" hint="Defaults to the same cost" />
    </div>
    <h3 style="margin:6px 0 0;font-size:14px;font-weight:800">Furniture delivery options <small class="pg-muted" style="font-weight:500">· buyers choose these in the cart</small></h3>
    <div class="pg-grid two">
      <x-pg.field label="White-glove delivery fee per item (empty = not offered)" name="white_glove_fee" type="number" step="0.01" min="0" inputmode="decimal" :value="$product->white_glove_fee" hint="Delivered to the room of choice, unpacked, packaging taken away. Added on top of shipping." />
      <x-pg.field label="Assembly fee per item (empty = not offered)" name="assembly_fee" type="number" step="0.01" min="0" inputmode="decimal" :value="$product->assembly_fee" hint="Assembled on delivery." />
    </div>
    <label style="display:flex;gap:10px;align-items:center;font-weight:600;font-size:14px">
      <input type="checkbox" name="local_pickup" value="1" @checked(old('local_pickup', $product->local_pickup))> Free local pickup @if($seller->pickup_city)<span class="pg-muted" style="font-weight:500">from {{ $seller->pickup_city }}</span>@else<span class="pg-muted" style="font-weight:500">(set your pickup city in <a href="{{ route('seller.settings') }}">Settings</a>)</span>@endif
    </label>
    <x-pg.field label="Warranty (optional)" name="warranty" :value="$product->warranty" maxlength="160" hint='E.g. "1-year manufacturer warranty". Shown on the product page.' />
    <x-pg.field label="Personalization question (optional)" name="personalization_prompt" :value="$product->personalization_prompt" hint='E.g. "Name to engrave (max 20 letters)". Buyers type their answer before adding to cart.' />
    <label style="display:flex;gap:10px;align-items:center;font-weight:600;font-size:14px">
      <input type="checkbox" name="personalization_required" value="1" @checked(old('personalization_required', $product->personalization_required)) style="width:18px;height:18px"> Buyers must answer it
    </label>
  </section>

  <section class="sc-box">
    <h2>Photos</h2>
    <x-pg.field label="Main photo" name="image" type="file" accept="image/jpeg,image/png,image/webp" :hint="\App\Rules\ImageSpec::hint('product')" />
    @if($exists && $product->image)<img class="sc-preview" src="{{ \App\Models\Product::imageUrl($product->image) }}" alt="">@endif
    <x-pg.field label="More photos (up to 8)" name="gallery[]" type="file" multiple accept="image/jpeg,image/png,image/webp" :hint="\App\Rules\ImageSpec::hint('product')" />
    @error('gallery.*')<span class="pg-err">{{ $message }}</span>@enderror
    @if($exists)
      <div class="sc-gallery">
        @foreach($product->productImages as $img)
          <label><img src="{{ \App\Models\Product::imageUrl($img->image) }}" alt=""><span><input type="checkbox" name="remove_images[]" value="{{ $img->id }}"> Remove</span></label>
        @endforeach
      </div>
    @endif
  </section>

  <section class="sc-box">
    <h2>Item specifics <small class="pg-muted">· buyers filter and compare by these</small></h2>
    <div id="specifics" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">
      @foreach($catSpecs as $label)
        <label class="pg-field {{ $errors->has('specifics.' . $label) ? 'has-err' : '' }}">{{ $label }}{{ in_array($label, $catLeaf['required'], true) ? ' *' : '' }}
          <input name="specifics[{{ $label }}]" value="{{ $specNow[$label] ?? '' }}" maxlength="120">
          @if($errors->has('specifics.' . $label))<span class="err">{{ $errors->first('specifics.' . $label) }}</span>@endif
        </label>
      @endforeach
    </div>
    <span id="specifics-empty" class="pg-muted" style="font-size:13px;{{ $catSpecs ? 'display:none' : '' }}">Choose a subcategory to see its fields.</span>
    <span class="pg-muted" style="font-size:13px">Fields marked * are needed to publish. A brand, color or size you give elsewhere on this page counts.</span>
    <b style="font-size:13px">Your own details <small class="pg-muted">(optional, e.g. Assembly required · Yes)</small></b>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
      @foreach(array_pad(array_values($customNow), max(2, count($customNow) + 1), []) as $i => $row)
        <input name="custom_specs[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" placeholder="Name" maxlength="40" aria-label="Detail name" style="height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
        <input name="custom_specs[{{ $i }}][value]" value="{{ $row['value'] ?? '' }}" placeholder="Value" maxlength="120" aria-label="Detail value" style="height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
      @endforeach
    </div>
  </section>

  <section class="sc-box">
    <h2>Best Offer &amp; policies</h2>
    <label style="display:flex;gap:10px;align-items:center;font-weight:600;font-size:14px">
      <input type="checkbox" name="accepts_offers" value="1" @checked(old('accepts_offers', $product->accepts_offers)) style="width:18px;height:18px"> Accept offers from buyers
    </label>
    <x-pg.field label="Automatically decline offers below (optional)" name="auto_decline_below" type="number" step="0.01" min="0.5" inputmode="decimal" :value="$product->auto_decline_below" hint="Offers under this price are declined for you." />
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
      @foreach(['shipping' => 'Shipping policy', 'return' => 'Return policy'] as $type => $label)
        <label class="pg-field {{ $errors->has($type . '_policy_id') ? 'has-err' : '' }}">{{ $label }}
          <select name="{{ $type }}_policy_id">
            <option value="">Use my store settings</option>
            @foreach(($policies ?? collect())->where('type', $type) as $pol)
              <option value="{{ $pol->id }}" @selected(old($type . '_policy_id', $product->{$type . '_policy_id'}) == $pol->id)>{{ $pol->name }}</option>
            @endforeach
          </select>
          @error($type . '_policy_id')<span class="err">{{ $message }}</span>@enderror
        </label>
      @endforeach
    </div>
    <a href="{{ route('seller.policies') }}" style="font-size:13px;font-weight:700">Manage shipping &amp; return policies</a>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
      <label class="pg-field {{ $errors->has('store_section_id') ? 'has-err' : '' }}">Store section
        <select name="store_section_id">
          <option value="">None</option>
          @foreach($seller->sections as $sec)<option value="{{ $sec->id }}" @selected(old('store_section_id', $product->store_section_id) == $sec->id)>{{ $sec->name }}</option>@endforeach
        </select>
        <a href="{{ route('seller.storefront') }}" style="font-size:12px;font-weight:700">Manage sections</a>
      </label>
      <label class="pg-field {{ $errors->has('starts_at') ? 'has-err' : '' }}">Start selling on (optional)
        <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $product->starts_at?->format('Y-m-d\TH:i')) }}">
        <small class="pg-muted">Leave empty to go live as soon as you publish.</small>
        @error('starts_at')<span class="err">{{ $message }}</span>@enderror
      </label>
    </div>
  </section>

  <section class="sc-box">
    <h2>Volume pricing <small class="pg-muted">· buy more, save more</small></h2>
    <span class="pg-muted" style="font-size:13px">Shoppers see "Buy 2+, save 5%" and the cart applies it. Colours and sizes of this product count together.</span>
    @php $tierRows = array_pad(array_values(old('tiers', $product->volume_tiers ?? [])), 3, []); @endphp
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;max-width:420px">
      @foreach($tierRows as $i => $t)
        <input name="tiers[{{ $i }}][qty]" value="{{ $t['qty'] ?? '' }}" type="number" min="2" placeholder="Buy at least (e.g. {{ $i + 2 }})" aria-label="Minimum quantity" style="height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
        <input name="tiers[{{ $i }}][percent]" value="{{ $t['percent'] ?? '' }}" type="number" min="1" max="80" step="0.5" placeholder="% off (e.g. {{ ($i + 1) * 5 }})" aria-label="Percent off" style="height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
      @endforeach
    </div>
    @foreach(['tiers.0.qty', 'tiers.0.percent', 'tiers.1.qty', 'tiers.1.percent', 'tiers.2.qty', 'tiers.2.percent'] as $k)@error($k)<span class="pg-err">{{ $message }}</span>@enderror @endforeach
  </section>

  @foreach(['color' => ['colors', 'Colors', 'Cognac'], 'size' => ['sizes', 'Sizes', 'Large']] as $type => [$field, $title, $ph])
    <section class="sc-box" data-repeat>
      <h2>{{ $title }} @if($type === 'size')<span data-size-req @if(! ($catLeaf['sizes'] ?? false)) hidden @endif>*</span>@endif <small class="pg-muted">· each with its own price, stock and photo</small></h2>
      @error($field)<span class="pg-err">{{ $message }}</span>@enderror
      <div class="sc-opts" data-rows>
        @foreach($rowsFor($type) as $i => $row)
          <div class="sc-opt">
            <input name="{{ $field }}[{{ $i }}][value]" value="{{ $row['value'] ?? '' }}" placeholder="{{ rtrim($title, 's') }} name, e.g. {{ $ph }}" aria-label="{{ rtrim($title, 's') }} name">
            <input name="{{ $field }}[{{ $i }}][price]" value="{{ $row['price'] ?? '' }}" placeholder="Price" type="number" step="0.01" min="0.5" inputmode="decimal" aria-label="Price">
            <input name="{{ $field }}[{{ $i }}][stock]" value="{{ $row['stock'] ?? '' }}" placeholder="Stock" type="number" min="0" inputmode="numeric" aria-label="Stock">
            <input name="{{ $field }}[{{ $i }}][sku]" value="{{ $row['sku'] ?? '' }}" placeholder="SKU" aria-label="SKU">
            <label class="sc-opt__photo"><span>Photo <small>(optional)</small></span><input name="{{ $field }}[{{ $i }}][image]" type="file" accept="image/jpeg,image/png,image/webp"></label>
            @foreach(["{$field}.{$i}.price", "{$field}.{$i}.stock", "{$field}.{$i}.image", "{$field}.{$i}.value"] as $k)@error($k)<span class="pg-err">{{ $message }}</span>@enderror @endforeach
          </div>
        @endforeach
      </div>
      <button type="button" class="pg-btn ghost sm sc-add" data-add>+ Add another {{ strtolower(rtrim($title, 's')) }}</button>
    </section>
  @endforeach

  </div>

  <aside class="sc-edit__side">
    <div class="sc-box">
      <b style="font-size:16px">Ready to submit?</b>
      @php
        $checks = [
          'Title (at least 3 characters)' => mb_strlen((string) old('name', $product->name)) >= 3,
          'Category chosen' => (bool) old('category_id', $product->category_id),
          'Main photo added' => $exists && $product->image,
          'Price and stock set' => $exists && $product->price > 0,
        ];
      @endphp
      @foreach($checks as $label => $done)
        <span class="sc-check {{ $done ? 'done' : '' }}"><b>{{ $done ? '✓' : '○' }}</b>{{ $label }}</span>
      @endforeach
      <label style="display:flex;gap:10px;align-items:center;font-weight:600;font-size:14px">
        <input type="checkbox" name="is_active" value="1" style="width:18px;height:18px" @checked(old('is_active', $product->is_active))>
        Show to shoppers once approved
      </label>
      <div style="font-size:13px;color:#4B5563;line-height:1.5;background:#F9FAFB;border-radius:12px;padding:12px">Listings go live as soon as you publish. Wording that matches our prohibited-items list waits for a quick check by our team.</div>
      <button class="pg-btn" type="submit">{{ $exists && $product->moderation_status !== 'draft' ? 'Save changes' : 'Publish' }}</button>
      <button class="pg-btn ghost" type="submit" name="draft" value="1" formnovalidate>Save as draft</button>
      <a href="{{ url('/prohibited-items') }}" style="font-size:13px;font-weight:700">Check the Prohibited Items policy</a>
    </div>
  </aside>
  </div>
</form>

@if($exists)
<form method="POST" action="{{ route('seller.products.destroy', $product) }}" onsubmit="return confirm('Delete this product?')" style="margin-top:12px">
  @csrf @method('DELETE')
  <button class="pg-btn ghost" type="submit" style="color:var(--pg-bad);border-color:var(--pg-bad)">Delete product</button>
</form>
@endif

<script>
  // Category → subcategory: the second list only shows the chosen category's subcategories.
  (function () {
    var tree = @json($catTree), main = document.getElementById('cat-main'), sub = document.getElementById('cat-sub');
    function fill(mainId, subId) {
      var cat = tree.find(function (c) { return c.id == mainId; });
      sub.innerHTML = '';
      sub.add(new Option(cat ? 'Choose a subcategory…' : 'Choose a category first', ''));
      (cat ? cat.subs : []).forEach(function (s) { sub.add(new Option(s.name, s.id, false, s.id == subId)); });
      if (cat && cat.subs.length === 1) sub.value = cat.subs[0].id; // childless category: it is its own pick
      sub.disabled = !cat;
      sub.dispatchEvent(new Event('pg:options'));
    }
    var specBox = document.getElementById('specifics'), specEmpty = document.getElementById('specifics-empty');
    function specs() {
      var cat = tree.find(function (c) { return c.id == main.value; }), s = cat && cat.subs.find(function (x) { return x.id == sub.value; });
      var kept = {}; specBox.querySelectorAll('input').forEach(function (i) { kept[i.name] = i.value; });
      specBox.innerHTML = '';
      (s ? s.specifics : []).forEach(function (label) {
        var l = document.createElement('label'), i = document.createElement('input');
        l.className = 'pg-field'; l.textContent = label + (s.required.indexOf(label) > -1 ? ' *' : '');
        i.name = 'specifics[' + label + ']'; i.maxLength = 120; i.value = kept[i.name] || '';
        l.appendChild(i); specBox.appendChild(l);
      });
      specEmpty.style.display = s ? 'none' : '';
      document.querySelectorAll('[data-size-req]').forEach(function (m) { m.hidden = !(s && s.sizes); });
    }
    sub.addEventListener('change', specs);
    // Both lists search inside their own panel. Searching "headphones" finds Electronics, and picking it also picks the Headphones subcategory.
    pgDropdown(main, { search: true, placeholder: 'Search, e.g. sofa, headphones, dog…' });
    pgDropdown(sub, { search: true, placeholder: 'Search subcategories…' });
    var mainSearch = main.parentNode.querySelector('.pg-dd__search');
    main.addEventListener('change', function () {
      var q = mainSearch.value.trim().toLowerCase(), cat = tree.find(function (c) { return c.id == main.value; });
      var hit = q && cat && cat.subs.find(function (x) { return x.name.toLowerCase().indexOf(q) > -1; });
      fill(main.value, hit ? hit.id : null); specs();
    });
  })();

  // Adds one more blank row; the page also works without JavaScript using the spare rows already shown.
  document.querySelectorAll('[data-repeat]').forEach(function (box) {
    box.querySelector('[data-add]').addEventListener('click', function () {
      var rows = box.querySelector('[data-rows]'), last = rows.lastElementChild, n = rows.children.length;
      if (n >= {{ \App\Http\Controllers\Seller\ProductController::MAX_OPTIONS }}) return;
      var copy = last.cloneNode(true);
      copy.querySelectorAll('input').forEach(function (el) { el.name = el.name.replace(/\[\d+\]/, '[' + n + ']'); if (el.type !== 'file') el.value = ''; });
      copy.querySelectorAll('.pg-err').forEach(function (e) { e.remove(); });
      rows.appendChild(copy);
    });
  });
</script>
@endsection
