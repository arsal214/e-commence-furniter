<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Seller;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Amazon Selling Partner API. Sign-in through Seller Central (website authorization), then:
 * the "All Listings" report to import (it is prepared in the background), and the Listings Items API to read and set stock.
 */
class AmazonChannel
{
    public const REPORT = 'GET_MERCHANT_LISTINGS_ALL_DATA';

    public static function enabled(): bool
    {
        return filled(config('services.amazon.app_id')) && filled(config('services.amazon.client_id')) && filled(config('services.amazon.client_secret'));
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://sellercentral.amazon.com/apps/authorize/consent?' . http_build_query(['application_id' => config('services.amazon.app_id'), 'state' => $state]
            + (config('services.amazon.beta') ? ['version' => 'beta'] : []));
    }

    public function connect(Seller $seller, array $query): ChannelConnection
    {
        $t = $this->token(['grant_type' => 'authorization_code', 'code' => (string) ($query['spapi_oauth_code'] ?? ''), 'redirect_uri' => config('services.amazon.redirect_uri')]);
        $partner = (string) ($query['selling_partner_id'] ?? '');
        if (! preg_match('/^[A-Z0-9]{8,20}$/', $partner)) {
            throw new RuntimeException('Amazon did not say which seller account was connected.');
        }

        return ChannelConnection::updateOrCreate(['seller_id' => $seller->id, 'channel' => 'amazon'], [
            'access_token' => $t['access_token'], 'refresh_token' => $t['refresh_token'], 'token_expires_at' => now()->addSeconds((int) $t['expires_in'] - 60),
            'account_ref' => $partner, 'last_error' => null]);
    }

    protected function token(array $form): array
    {
        $res = Http::asForm()->timeout(20)->post('https://api.amazon.com/auth/o2/token',
            $form + ['client_id' => config('services.amazon.client_id'), 'client_secret' => config('services.amazon.client_secret')]);
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('Amazon did not accept the sign-in: ' . ($res->json('error_description') ?: $res->status()));
        }

        return $res->json();
    }

    protected function api(ChannelConnection $c)
    {
        if (! $c->access_token || ! $c->token_expires_at || $c->token_expires_at->isPast()) {
            $t = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $c->refresh_token]);
            $c->update(['access_token' => $t['access_token'], 'token_expires_at' => now()->addSeconds((int) $t['expires_in'] - 60)]);
        }

        return Http::baseUrl(config('services.amazon.endpoint'))->withHeaders(['x-amz-access-token' => $c->access_token])->acceptJson()->timeout(30)
            ->retry(3, 1500, fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException && $e->response->status() === 429, false); // rate limits are tight
    }

    protected function ok($res, string $what)
    {
        if (! $res->successful()) {
            throw new RuntimeException("Amazon {$what} failed: " . ($res->json('errors.0.message') ?: 'HTTP ' . $res->status()));
        }

        return $res;
    }

    /** Asks Amazon to prepare the listings report; poll with importRows(). */
    public function requestImport(ChannelConnection $c): void
    {
        $id = $this->ok($this->api($c)->post('/reports/2021-06-30/reports', ['reportType' => self::REPORT, 'marketplaceIds' => [config('services.amazon.marketplace_id')]]), 'report request')->json('reportId');
        $c->update(['pending_report' => (string) $id]);
    }

    /** @return array<int, array>|null normalized rows once the report is ready; null while Amazon is still preparing it */
    public function importRows(ChannelConnection $c): ?array
    {
        $report = $this->ok($this->api($c)->get('/reports/2021-06-30/reports/' . urlencode($c->pending_report)), 'report status')->json();
        if (in_array($report['processingStatus'] ?? '', ['CANCELLED', 'FATAL'], true)) {
            $c->update(['pending_report' => null]);
            throw new RuntimeException('Amazon could not prepare the listings report. Try the import again later.');
        }
        if (($report['processingStatus'] ?? '') !== 'DONE') {
            return null;
        }
        $doc = $this->ok($this->api($c)->get('/reports/2021-06-30/documents/' . urlencode($report['reportDocumentId'])), 'report document')->json();
        $body = Http::timeout(60)->get($doc['url'])->body();
        if (($doc['compressionAlgorithm'] ?? '') === 'GZIP') {
            $body = (string) gzdecode($body);
        }
        $c->update(['pending_report' => null]);

        $lines = preg_split('/\r?\n/', mb_check_encoding($body, 'UTF-8') ? $body : mb_convert_encoding($body, 'UTF-8', 'Windows-1252'));
        $head = str_getcsv(array_shift($lines), "\t", "\0");
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $r = array_combine($head, array_pad(str_getcsv($line, "\t", "\0"), count($head), ''));
            if (strcasecmp($r['status'] ?? 'Active', 'Active') !== 0 || ($r['fulfillment-channel'] ?? 'DEFAULT') !== 'DEFAULT') {
                continue; // inactive, or stocked by Amazon (FBA): nothing we can ship
            }
            $rows[] = ['external_id' => $r['seller-sku'], 'sku' => $r['seller-sku'], 'name' => $r['item-name'] ?? '', 'description' => $r['item-description'] ?? '',
                'price' => (float) ($r['price'] ?? 0), 'qty' => (int) ($r['quantity'] ?? 0), 'images' => array_filter([$r['image-url'] ?? '']), 'condition_id' => (string) ($r['item-condition'] ?? '')];
        }

        return $rows;
    }

    // --- Export: our product as the seller's offer on an existing Amazon product (ASIN).

    /** Our conditions as Amazon condition_type values. "For parts" cannot be sold on Amazon. */
    public const CONDITIONS = ['new' => 'new_new', 'open_box' => 'new_open_box', 'refurbished' => 'refurbished_refurbished', 'used' => 'used_good'];

    /** @return array<int, array{asin: string, title: string, brand: string, image: ?string, type: ?string}> */
    public function searchCatalog(ChannelConnection $c, string $keywords = '', string $upc = ''): array
    {
        $q = ['marketplaceIds' => config('services.amazon.marketplace_id'), 'includedData' => 'summaries,images,productTypes', 'pageSize' => 10]
            + ($upc !== '' ? ['identifiers' => $upc, 'identifiersType' => strlen($upc) === 13 ? 'EAN' : 'UPC'] : ['keywords' => mb_substr($keywords, 0, 200)]);

        return collect($this->ok($this->api($c)->get('/catalog/2022-04-01/items', $q), 'catalog search')->json('items', []))->map(fn ($i) => $this->item($i))->all();
    }

    public function catalogItem(ChannelConnection $c, string $asin): ?array
    {
        $res = $this->api($c)->get('/catalog/2022-04-01/items/' . rawurlencode($asin), ['marketplaceIds' => config('services.amazon.marketplace_id'), 'includedData' => 'summaries,images,productTypes']);

        return $res->status() === 404 ? null : $this->item($this->ok($res, 'product lookup')->json());
    }

    protected function item(array $i): array
    {
        $s = $i['summaries'][0] ?? [];

        return ['asin' => $i['asin'], 'title' => $s['itemName'] ?? $i['asin'], 'brand' => $s['brand'] ?? '',
            'image' => $i['images'][0]['images'][0]['link'] ?? null, 'type' => $i['productTypes'][0]['productType'] ?? null];
    }

    /** @return string[] why this seller may not sell this ASIN in this condition (brand or category approval), empty when allowed */
    public function restrictions(ChannelConnection $c, string $asin, string $condition): array
    {
        $res = $this->ok($this->api($c)->get('/listings/2021-08-01/restrictions', ['asin' => $asin, 'sellerId' => $c->account_ref,
            'marketplaceIds' => config('services.amazon.marketplace_id'), 'conditionType' => $condition]), 'restriction check');

        return collect($res->json('restrictions', []))->flatMap(fn ($r) => collect($r['reasons'] ?? [])->pluck('message'))->filter()->values()->all();
    }

    /** Creates the offer. Amazon checks it in the background; obvious problems come back at once. */
    public function addOffer(ChannelConnection $c, string $sku, array $item, string $condition, float $price, int $qty): void
    {
        $m = config('services.amazon.marketplace_id');
        $res = $this->ok($this->api($c)->put('/listings/2021-08-01/items/' . urlencode($c->account_ref) . '/' . rawurlencode($sku) . '?marketplaceIds=' . urlencode($m), [
            'productType' => $item['type'] ?: 'PRODUCT',
            'requirements' => 'LISTING_OFFER_ONLY',
            'attributes' => [
                'merchant_suggested_asin' => [['value' => $item['asin'], 'marketplace_id' => $m]],
                'condition_type' => [['value' => $condition, 'marketplace_id' => $m]],
                'purchasable_offer' => [['currency' => 'USD', 'marketplace_id' => $m, 'our_price' => [['schedule' => [['value_with_tax' => round($price, 2)]]]]]],
                'fulfillment_availability' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => max(0, $qty)]],
            ],
        ]), 'listing');
        $errors = collect($res->json('issues', []))->where('severity', 'ERROR')->pluck('message');
        if ($res->json('status') !== 'ACCEPTED' || $errors->isNotEmpty()) {
            throw new RuntimeException('Amazon: ' . ($errors->first() ?: 'the listing was not accepted.'));
        }
    }

    public function endListing(ChannelConnection $c, string $sku): void
    {
        $res = $this->api($c)->delete('/listings/2021-08-01/items/' . urlencode($c->account_ref) . '/' . rawurlencode($sku) . '?marketplaceIds=' . urlencode(config('services.amazon.marketplace_id')));
        if ($res->status() !== 404) {
            $this->ok($res, 'removing the listing');
        }
    }

    public function quantity(ChannelConnection $c, string $sku): ?int
    {
        $res = $this->api($c)->get('/listings/2021-08-01/items/' . urlencode($c->account_ref) . '/' . rawurlencode($sku),
            ['marketplaceIds' => config('services.amazon.marketplace_id'), 'includedData' => 'fulfillmentAvailability']);
        if ($res->status() === 404) {
            return null; // the listing is gone on Amazon
        }
        $avail = collect($this->ok($res, 'stock check')->json('fulfillmentAvailability', []))->firstWhere('fulfillmentChannelCode', 'DEFAULT');

        return $avail ? (int) ($avail['quantity'] ?? 0) : null;
    }

    public function setQuantity(ChannelConnection $c, string $sku, int $qty): void
    {
        $this->ok($this->api($c)->patch('/listings/2021-08-01/items/' . urlencode($c->account_ref) . '/' . rawurlencode($sku) . '?marketplaceIds=' . urlencode(config('services.amazon.marketplace_id')), [
            'productType' => 'PRODUCT',
            'patches' => [['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => max(0, $qty)]]]],
        ]), 'stock update');
    }
}
