<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChannelConnection;
use App\Models\ChannelListing;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerMember;
use App\Models\User;
use App\Services\Channels\ChannelSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChannelSyncTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;
    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Oak', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->cat = Category::create(['name' => 'Tables', 'is_active' => true]);
        config(['services.ebay' => ['client_id' => 'cid', 'client_secret' => 'sec', 'ru_name' => 'Ru-Name', 'sandbox' => false],
            'services.amazon' => ['app_id' => 'amzn1.app', 'client_id' => 'lwa', 'client_secret' => 'lwasec', 'redirect_uri' => 'https://x/cb',
                'endpoint' => 'https://sellingpartnerapi-na.amazon.com', 'marketplace_id' => 'ATVPDKIKX0DER', 'beta' => true]]);
    }

    private function upload(string $name, string $body)
    {
        return $this->actingAs($this->seller->user)->post(route('seller.products.import.upload'), ['file' => UploadedFile::fake()->createWithContent($name, $body)]);
    }

    public function test_ebay_and_amazon_report_files_are_understood(): void
    {
        $ebay = $this->upload('ebay.csv', "*Action,*Title,*Quantity,*StartPrice,CustomLabel,*ConditionID\nAdd,Oak coffee table,4,199.00,OAK-1,3000\n");
        $g = $ebay->viewData('guess');
        $this->assertSame([1, 2, 3, 4, 5], [$g['name'], $g['stock'], $g['price'], $g['sku'], $g['condition']]);
        $this->actingAs($this->seller->user)->post(route('seller.products.import.run'), ['map' => array_filter($g, fn ($v) => $v !== null), 'default_category' => $this->cat->id,
            'default_condition' => 'new', 'mode' => 'draft']);
        $this->assertSame(['used', 4, 'OAK-1'], [Product::sole()->condition, (int) Product::sole()->stock, Product::sole()->sku]);

        $amazon = $this->upload('amazon.txt', "item-name\titem-description\tseller-sku\tprice\tquantity\titem-condition\nPine \"rustic\" stool\tSolid pine\tPINE-2\t45.5\t7\t11\n");
        $g = $amazon->viewData('guess');
        $this->assertSame([0, 1, 2, 3, 4, 5], [$g['name'], $g['description'], $g['sku'], $g['price'], $g['stock'], $g['condition']]);
        $this->actingAs($this->seller->user)->post(route('seller.products.import.run'), ['map' => array_filter($g, fn ($v) => $v !== null), 'default_category' => $this->cat->id,
            'default_condition' => 'used', 'mode' => 'draft']);
        $stool = Product::where('sku', 'PINE-2')->sole();
        $this->assertSame(['Pine "rustic" stool', 'new', '45.50'], [$stool->name, $stool->condition, $stool->price]);
    }

    public function test_ebay_connect_checks_state_and_stores_tokens_encrypted(): void
    {
        Http::fake(['api.ebay.com/identity/*' => Http::response(['access_token' => 'AT', 'refresh_token' => 'RT', 'expires_in' => 7200])]);
        $go = $this->actingAs($this->seller->user)->get(route('seller.channels.connect', 'ebay'));
        $this->assertStringStartsWith('https://auth.ebay.com/oauth2/authorize?', $go->headers->get('Location'));
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);

        $this->actingAs($this->seller->user)->get(route('seller.channels.callback', ['channel' => 'ebay', 'code' => 'C', 'state' => 'wrong']))->assertSessionHas('error');
        $this->actingAs($this->seller->user)->get(route('seller.channels.connect', 'ebay'));
        $q['state'] = session('channel_oauth.state');
        $this->actingAs($this->seller->user)->get(route('seller.channels.callback', ['channel' => 'ebay', 'code' => 'C', 'state' => $q['state']]))->assertSessionHas('status');

        $c = ChannelConnection::sole();
        $this->assertSame(['ebay', 'RT'], [$c->channel, $c->refresh_token]);
        $this->assertNotSame('RT', \DB::table('channel_connections')->value('refresh_token')); // encrypted at rest
        $this->actingAs($this->seller->user)->get(route('seller.channels'))->assertSee('Connected')->assertSee('Import my listings');
    }

    public function test_ebay_import_then_two_way_stock_sync(): void
    {
        $c = ChannelConnection::create(['seller_id' => $this->seller->id, 'channel' => 'ebay', 'refresh_token' => 'RT', 'access_token' => 'AT',
            'token_expires_at' => now()->addHour(), 'default_category_id' => $this->cat->id]);
        $available = 5;
        $revised = [];
        Http::fake(function (HttpRequest $r) use (&$available, &$revised) {
            $call = $r->header('X-EBAY-API-CALL-NAME')[0] ?? '';
            $wrap = fn ($body) => Http::response('<?xml version="1.0"?><' . $call . 'Response xmlns="urn:ebay:apis:eBLBaseComponents"><Ack>Success</Ack>' . $body . '</' . $call . 'Response>');

            return match ($call) {
                'GetMyeBaySelling' => $wrap("<ActiveList><ItemArray><Item><ItemID>111</ItemID><Quantity>10</Quantity><QuantityAvailable>{$available}</QuantityAvailable></Item></ItemArray><PaginationResult><TotalNumberOfPages>1</TotalNumberOfPages></PaginationResult></ActiveList>"),
                'GetItem' => $wrap('<Item><ItemID>111</ItemID><Title>Walnut desk</Title><SKU>WD-1</SKU><Description>&lt;p&gt;Solid walnut&lt;/p&gt;</Description><Quantity>10</Quantity><ConditionID>1000</ConditionID>'
                    . '<SellingStatus><CurrentPrice currencyID="USD">350.00</CurrentPrice><QuantitySold>5</QuantitySold></SellingStatus></Item>'),
                'ReviseInventoryStatus' => (function () use ($r, &$revised, $wrap) {
                    preg_match('#<Quantity>(\d+)</Quantity>#', $r->body(), $m);
                    $revised[] = (int) $m[1];

                    return $wrap('');
                })(),
                default => Http::response('', 500),
            };
        });

        $sync = app(ChannelSync::class);
        $sync->startImport($c);
        $sync->run();
        $p = Product::sole();
        $this->assertSame(['Walnut desk', '350.00', 5, 'new', 'draft', 'Solid walnut'], [$p->name, $p->price, (int) $p->stock, $p->condition, $p->moderation_status, $p->description]);
        $this->assertNull($c->fresh()->pending_report);
        $sync->run(); // a second import pass adds nothing
        $this->assertSame(1, Product::count());

        // 2 sold on eBay, 1 sold here: eBay is set to 5 - 2 - 1 = 2.
        $available = 3;
        $p->update(['stock' => 4]);
        $sync->syncStock($c->fresh());
        $this->assertSame([2, 2], [(int) $p->fresh()->stock, ChannelListing::sole()->last_qty]);
        $this->assertSame([2], $revised);
    }

    public function test_amazon_report_import_and_stock_push(): void
    {
        $c = ChannelConnection::create(['seller_id' => $this->seller->id, 'channel' => 'amazon', 'refresh_token' => 'RT', 'access_token' => 'AT', 'account_ref' => 'A1SELLER',
            'token_expires_at' => now()->addHour(), 'default_category_id' => $this->cat->id]);
        $report = "item-name\titem-description\tseller-sku\tprice\tquantity\titem-condition\tfulfillment-channel\tstatus\n"
            . "Teak bench\tOutdoor teak\tTB-1\t120\t6\t11\tDEFAULT\tActive\nFBA lamp\t\tFL-1\t30\t9\t11\tAMAZON_NA\tActive\n";
        $patched = [];
        Http::fake([
            '*/reports/2021-06-30/reports' => Http::response(['reportId' => 'R1']),
            '*/reports/2021-06-30/reports/R1' => Http::response(['processingStatus' => 'DONE', 'reportDocumentId' => 'D1']),
            '*/reports/2021-06-30/documents/D1' => Http::response(['url' => 'https://files.example/r.txt.gz', 'compressionAlgorithm' => 'GZIP']),
            'files.example/*' => Http::response(gzencode($report)),
            '*/listings/2021-08-01/items/*' => function (HttpRequest $r) use (&$patched) {
                if ($r->method() === 'PATCH') {
                    $patched[] = $r->data()['patches'][0]['value'][0]['quantity'];

                    return Http::response(['status' => 'ACCEPTED']);
                }

                return Http::response(['fulfillmentAvailability' => [['fulfillmentChannelCode' => 'DEFAULT', 'quantity' => 4]]]);
            },
        ]);

        $this->actingAs($this->seller->user)->post(route('seller.channels.import', $c))->assertSessionHas('status');
        $this->assertSame('R1', $c->fresh()->pending_report);
        app(ChannelSync::class)->run();
        $bench = Product::sole(); // the FBA listing is skipped
        $this->assertSame(['Teak bench', 'new'], [$bench->name, $bench->condition]);
        // run() also synced: Amazon shows 4 of the 6 we imported, so 2 sold there; our 6 becomes 4 and Amazon already says 4.
        $this->assertSame([4, []], [(int) $bench->fresh()->stock, $patched]);

        $bench->update(['stock' => 1]); // sold 3 here
        app(ChannelSync::class)->syncStock($c->fresh());
        $this->assertSame([1], $patched);
    }

    public function test_list_a_product_on_ebay_then_end_it(): void
    {
        $this->seller->update(['zip' => '73301', 'city' => 'Austin', 'state' => 'TX', 'handling_days' => 2]);
        $c = ChannelConnection::create(['seller_id' => $this->seller->id, 'channel' => 'ebay', 'refresh_token' => 'RT', 'access_token' => 'AT', 'token_expires_at' => now()->addHour()]);
        $p = Product::create(['name' => 'Oak table', 'slug' => 'oak-table', 'category_id' => $this->cat->id, 'seller_id' => $this->seller->id, 'price' => 200, 'stock' => 3,
            'is_active' => true, 'moderation_status' => 'approved', 'condition' => 'used', 'brand' => 'Oakline', 'image' => 'products/oak.jpg',
            'description' => "Solid oak <b>top</b>", 'specifications' => [['label' => 'Material', 'value' => 'Oak']]]);
        $sent = [];
        Http::fake(function (HttpRequest $r) use (&$sent) {
            $call = $r->header('X-EBAY-API-CALL-NAME')[0] ?? '';
            $sent[$call] = $r->body();
            $wrap = fn ($body, $ack = 'Success') => Http::response('<?xml version="1.0"?><' . $call . 'Response xmlns="urn:ebay:apis:eBLBaseComponents"><Ack>' . $ack . '</Ack>' . $body . '</' . $call . 'Response>');

            return match ($call) {
                'GetSuggestedCategories' => $wrap('<SuggestedCategoryArray><SuggestedCategory><Category><CategoryID>38204</CategoryID><CategoryName>Tables</CategoryName><CategoryParentName>Home &amp; Garden</CategoryParentName></Category></SuggestedCategory></SuggestedCategoryArray>'),
                'GetUserPreferences' => $wrap('<SellerProfilePreferences><SupportedSellerProfiles>'
                    . '<SupportedSellerProfile><ProfileID>11</ProfileID><ProfileType>PAYMENT</ProfileType><ProfileName>eBay payments</ProfileName></SupportedSellerProfile>'
                    . '<SupportedSellerProfile><ProfileID>22</ProfileID><ProfileType>RETURN_POLICY</ProfileType><ProfileName>30 days</ProfileName></SupportedSellerProfile>'
                    . '<SupportedSellerProfile><ProfileID>33</ProfileID><ProfileType>SHIPPING</ProfileType><ProfileName>Freight</ProfileName></SupportedSellerProfile>'
                    . '</SupportedSellerProfiles></SellerProfilePreferences>'),
                'AddFixedPriceItem' => str_contains($r->body(), '<StartPrice currencyID="USD">1.00</StartPrice>')
                    ? $wrap('<Errors><ShortMessage>Minor</ShortMessage><SeverityCode>Warning</SeverityCode></Errors><Errors><LongMessage>Price too low for this category.</LongMessage><SeverityCode>Error</SeverityCode></Errors>', 'Failure')
                    : $wrap('<ItemID>9988</ItemID>', 'Warning'),
                'EndFixedPriceItem' => $wrap(''),
                default => Http::response('', 500),
            };
        });

        $this->actingAs($this->seller->user)->get(route('seller.products.index'))->assertSee('List on eBay');
        $this->actingAs($this->seller->user)->get(route('seller.ebay.list', $p))->assertOk()->assertSee('Home &amp; Garden › Tables', false)->assertSee('Freight');
        $form = ['title' => 'Oak table', 'category_id' => '38204', 'price' => '1.00', 'payment_policy' => '11', 'return_policy' => '22', 'shipping_policy' => '33'];
        $this->actingAs($this->seller->user)->post(route('seller.ebay.list.store', $p), $form)->assertSessionHas('error', 'eBay: Price too low for this category.');

        $this->actingAs($this->seller->user)->post(route('seller.ebay.list.store', $p), ['price' => '249.00'] + $form)->assertSessionHas('status');
        $xml = $sent['AddFixedPriceItem'];
        foreach (['<ConditionID>3000</ConditionID>', '<Quantity>3</Quantity>', '<PostalCode>73301</PostalCode>', '<DispatchTimeMax>2</DispatchTimeMax>', '<Name>Brand</Name><Value>Oakline</Value>',
            '<Name>Material</Name><Value>Oak</Value>', '<ShippingProfileID>33</ShippingProfileID>', 'Solid oak &lt;b&gt;top&lt;/b&gt;', '/storage/products/oak.jpg</PictureURL>'] as $needle) {
            $this->assertStringContainsString($needle, $xml);
        }
        $this->assertSame(['9988', 3], [ChannelListing::sole()->external_id, ChannelListing::sole()->last_qty]);
        $this->actingAs($this->seller->user)->get(route('seller.products.index'))->assertSee('On eBay')->assertSee('itm/9988');
        $this->actingAs($this->seller->user)->get(route('seller.ebay.list', $p))->assertSee('already on eBay');

        $this->actingAs($this->seller->user)->post(route('seller.ebay.end', $p))->assertSessionHas('status');
        $this->assertStringContainsString('<ItemID>9988</ItemID>', $sent['EndFixedPriceItem']);
        $this->assertSame(0, ChannelListing::count());
    }

    public function test_list_a_product_on_amazon_then_remove_it(): void
    {
        $c = ChannelConnection::create(['seller_id' => $this->seller->id, 'channel' => 'amazon', 'refresh_token' => 'RT', 'access_token' => 'AT', 'account_ref' => 'A1SELLER', 'token_expires_at' => now()->addHour()]);
        $p = Product::create(['name' => 'Lodge skillet 10 inch', 'slug' => 'skillet', 'category_id' => $this->cat->id, 'seller_id' => $this->seller->id, 'price' => 30, 'stock' => 4,
            'is_active' => true, 'moderation_status' => 'approved', 'condition' => 'new']);
        $item = ['asin' => 'B00006JSUA', 'summaries' => [['itemName' => 'Lodge Cast Iron Skillet', 'brand' => 'Lodge']], 'productTypes' => [['productType' => 'SKILLET']], 'images' => []];
        $restricted = true;
        $put = null;
        $deleted = false;
        Http::fake(function (HttpRequest $r) use ($item, &$restricted, &$put, &$deleted) {
            $u = $r->url();

            return match (true) {
                str_contains($u, '/catalog/2022-04-01/items?') => Http::response(['items' => [$item]]),
                str_contains($u, '/catalog/2022-04-01/items/B00006JSUA') => Http::response($item),
                str_contains($u, '/listings/2021-08-01/restrictions') => Http::response(['restrictions' => $restricted ? [['reasons' => [['message' => 'You need approval to list in this brand.']]]] : []]),
                $r->method() === 'PUT' => (function () use ($r, &$put) {
                    $put = ['url' => $r->url(), 'body' => $r->data()];

                    return Http::response(['status' => 'ACCEPTED', 'issues' => []]);
                })(),
                $r->method() === 'DELETE' => (function () use (&$deleted) {
                    $deleted = true;

                    return Http::response(['status' => 'ACCEPTED']);
                })(),
                default => Http::response([], 500),
            };
        });

        $this->actingAs($this->seller->user)->get(route('seller.products.index'))->assertSee('List on Amazon');
        $this->actingAs($this->seller->user)->get(route('seller.amazon.list', $p))->assertOk()->assertSee('Lodge Cast Iron Skillet')->assertSee('B00006JSUA');
        $form = ['asin' => 'B00006JSUA', 'price' => '34.99', 'confirm' => 1];
        $this->actingAs($this->seller->user)->post(route('seller.amazon.list.store', $p), $form)->assertSessionHas('error', 'Amazon needs approval before you can sell this: You need approval to list in this brand.');
        $this->assertNull($put);

        $restricted = false;
        $this->actingAs($this->seller->user)->post(route('seller.amazon.list.store', $p), $form)->assertSessionHas('status');
        $attrs = $put['body']['attributes'];
        $this->assertSame(['SKILLET', 'LISTING_OFFER_ONLY'], [$put['body']['productType'], $put['body']['requirements']]);
        $this->assertSame(['B00006JSUA', 'new_new', 34.99, 4], [$attrs['merchant_suggested_asin'][0]['value'], $attrs['condition_type'][0]['value'],
            $attrs['purchasable_offer'][0]['our_price'][0]['schedule'][0]['value_with_tax'], $attrs['fulfillment_availability'][0]['quantity']]);
        $link = ChannelListing::sole();
        $this->assertTrue($link->exported);
        $this->assertStringStartsWith('PG-', $link->external_id);
        $this->assertStringContainsString('/items/A1SELLER/' . $link->external_id, $put['url']);

        // Deleting the product here takes the Amazon offer down too.
        $this->actingAs($this->seller->user)->delete(route('seller.products.destroy', $p));
        $this->assertTrue($deleted);
        $this->assertSame(0, ChannelListing::count());
    }

    public function test_channels_are_owner_only(): void
    {
        $staff = User::factory()->create();
        SellerMember::create(['seller_id' => $this->seller->id, 'user_id' => $staff->id, 'role' => 'manager']);
        $this->actingAs($staff)->get(route('seller.channels'))->assertForbidden();
        $other = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'X', 'slug' => 'x', 'owner_name' => 'X', 'onboarding_step' => 'done', 'status' => 'approved']);
        $c = ChannelConnection::create(['seller_id' => $other->id, 'channel' => 'ebay', 'refresh_token' => 'RT']);
        $this->actingAs($this->seller->user)->delete(route('seller.channels.destroy', $c))->assertNotFound();
    }
}
