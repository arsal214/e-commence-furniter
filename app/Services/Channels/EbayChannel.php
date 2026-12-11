<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use App\Models\Seller;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * eBay: OAuth user token, then the Trading API (it sees every listing, however it was created).
 * GetMyeBaySelling lists active items, GetItem adds description and photos, ReviseInventoryStatus sets stock.
 */
class EbayChannel
{
    public const SCOPES = 'https://api.ebay.com/oauth/api_scope https://api.ebay.com/oauth/api_scope/sell.inventory';
    protected const COMPAT = '1193';

    public static function enabled(): bool
    {
        return filled(config('services.ebay.client_id')) && filled(config('services.ebay.client_secret')) && filled(config('services.ebay.ru_name'));
    }

    protected function host(string $sub): string
    {
        return 'https://' . $sub . (config('services.ebay.sandbox') ? '.sandbox' : '') . '.ebay.com';
    }

    public function authorizeUrl(string $state): string
    {
        return $this->host('auth') . '/oauth2/authorize?' . http_build_query(['client_id' => config('services.ebay.client_id'), 'redirect_uri' => config('services.ebay.ru_name'),
            'response_type' => 'code', 'scope' => self::SCOPES, 'state' => $state]);
    }

    /** Swaps the code from eBay's consent page for tokens and saves the connection. */
    public function connect(Seller $seller, array $query): ChannelConnection
    {
        $t = $this->token(['grant_type' => 'authorization_code', 'code' => (string) ($query['code'] ?? ''), 'redirect_uri' => config('services.ebay.ru_name')]);

        return ChannelConnection::updateOrCreate(['seller_id' => $seller->id, 'channel' => 'ebay'], [
            'access_token' => $t['access_token'], 'refresh_token' => $t['refresh_token'], 'token_expires_at' => now()->addSeconds((int) $t['expires_in'] - 60), 'last_error' => null]);
    }

    protected function token(array $form): array
    {
        $res = Http::asForm()->withBasicAuth(config('services.ebay.client_id'), config('services.ebay.client_secret'))->timeout(20)
            ->post($this->host('api') . '/identity/v1/oauth2/token', $form);
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('eBay did not accept the sign-in: ' . ($res->json('error_description') ?: $res->status()));
        }

        return $res->json();
    }

    protected function accessToken(ChannelConnection $c): string
    {
        if (! $c->access_token || ! $c->token_expires_at || $c->token_expires_at->isPast()) {
            $t = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $c->refresh_token, 'scope' => self::SCOPES]);
            $c->update(['access_token' => $t['access_token'], 'token_expires_at' => now()->addSeconds((int) $t['expires_in'] - 60)]);
        }

        return $c->access_token;
    }

    protected function call(ChannelConnection $c, string $name, string $body): \SimpleXMLElement
    {
        $xml = '<?xml version="1.0" encoding="utf-8"?><' . $name . 'Request xmlns="urn:ebay:apis:eBLBaseComponents">' . $body . '</' . $name . 'Request>';
        $res = Http::withHeaders(['X-EBAY-API-CALL-NAME' => $name, 'X-EBAY-API-SITEID' => '0', 'X-EBAY-API-COMPATIBILITY-LEVEL' => self::COMPAT,
            'X-EBAY-API-IAF-TOKEN' => $this->accessToken($c), 'Content-Type' => 'text/xml'])->timeout(30)->withBody($xml, 'text/xml')->post($this->host('api') . '/ws/api.dll');
        $out = @simplexml_load_string($res->body());
        if (! $out) {
            throw new RuntimeException("eBay {$name} failed (HTTP {$res->status()}).");
        }
        if ((string) $out->Ack === 'Failure') {
            $msg = 'unknown error';
            foreach ($out->Errors ?? [] as $err) { // warnings come mixed in; show the first real error
                $msg = (string) ($err->LongMessage ?: $err->ShortMessage);
                if ((string) $err->SeverityCode === 'Error') {
                    break;
                }
            }
            throw new RuntimeException("eBay: {$msg}");
        }

        return $out;
    }

    /** @return array<string, int> ItemID => quantity still available, for every active listing */
    public function quantities(ChannelConnection $c): array
    {
        $out = [];
        foreach ($this->activeItems($c) as $item) {
            $out[(string) $item->ItemID] = (int) ($item->QuantityAvailable ?? ((int) $item->Quantity - (int) ($item->SellingStatus->QuantitySold ?? 0)));
        }

        return $out;
    }

    /** @return iterable<array> normalized rows: external_id, sku, name, description, price, qty, images[], condition_id */
    public function listings(ChannelConnection $c, int $max, array $skip = []): iterable
    {
        $n = 0;
        foreach ($this->activeItems($c) as $summary) {
            if (isset($skip[(string) $summary->ItemID])) {
                continue; // already imported: no need to fetch its details
            }
            if ($n++ >= $max) {
                return;
            }
            $item = $this->call($c, 'GetItem', '<ItemID>' . htmlspecialchars((string) $summary->ItemID) . '</ItemID><DetailLevel>ReturnAll</DetailLevel>')->Item;
            $pics = [];
            foreach ($item->PictureDetails->PictureURL ?? [] as $u) {
                $pics[] = (string) $u;
            }
            yield ['external_id' => (string) $item->ItemID, 'sku' => (string) ($item->SKU ?? ''), 'name' => (string) $item->Title,
                'description' => trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) $item->Description))),
                'price' => (float) ($item->SellingStatus->CurrentPrice ?? $item->StartPrice), 'qty' => max(0, (int) $item->Quantity - (int) ($item->SellingStatus->QuantitySold ?? 0)),
                'images' => $pics, 'condition_id' => (string) ($item->ConditionID ?? '')];
        }
    }

    public function setQuantity(ChannelConnection $c, string $externalId, int $qty): void
    {
        $this->call($c, 'ReviseInventoryStatus', '<InventoryStatus><ItemID>' . htmlspecialchars($externalId) . '</ItemID><Quantity>' . max(0, $qty) . '</Quantity></InventoryStatus>');
    }

    // --- Export: listing one of our products on eBay.

    /** Our conditions as eBay's common ConditionIDs. Some eBay categories allow fewer; eBay then says so. */
    public const CONDITION_IDS = ['new' => 1000, 'open_box' => 1500, 'refurbished' => 2500, 'used' => 3000, 'for_parts' => 7000];

    /** @return array<int, array{id: string, name: string}> eBay's best categories for a title */
    public function suggestedCategories(ChannelConnection $c, string $query): array
    {
        $res = $this->call($c, 'GetSuggestedCategories', '<Query>' . htmlspecialchars(mb_substr($query, 0, 350)) . '</Query>');
        $out = [];
        foreach ($res->SuggestedCategoryArray->SuggestedCategory ?? [] as $s) {
            $path = [];
            foreach ($s->Category->CategoryParentName ?? [] as $n) {
                $path[] = (string) $n;
            }
            $path[] = (string) $s->Category->CategoryName;
            $out[] = ['id' => (string) $s->Category->CategoryID, 'name' => implode(' › ', $path)];
        }

        return array_slice($out, 0, 10);
    }

    /** @return array{payment: array, return: array, shipping: array} the seller's eBay business policies, id => name */
    public function policies(ChannelConnection $c): array
    {
        $res = $this->call($c, 'GetUserPreferences', '<ShowSellerProfilePreferences>true</ShowSellerProfilePreferences>');
        $out = ['payment' => [], 'return' => [], 'shipping' => []];
        foreach ($res->SellerProfilePreferences->SupportedSellerProfiles->SupportedSellerProfile ?? [] as $p) {
            $type = ['PAYMENT' => 'payment', 'RETURN_POLICY' => 'return', 'SHIPPING' => 'shipping'][(string) $p->ProfileType] ?? null;
            if ($type) {
                $out[$type][(string) $p->ProfileID] = (string) $p->ProfileName;
            }
        }

        return $out;
    }

    /** Publishes a fixed-price, good-'til-cancelled listing. @return string the new eBay ItemID */
    public function addListing(ChannelConnection $c, array $l): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1);
        $pics = implode('', array_map(fn ($u) => '<PictureURL>' . $e($u) . '</PictureURL>', array_slice($l['images'], 0, 12)));
        $specs = implode('', array_map(fn ($name, $value) => '<NameValueList><Name>' . $e(mb_substr($name, 0, 65)) . '</Name><Value>' . $e(mb_substr($value, 0, 65)) . '</Value></NameValueList>',
            array_keys($l['specifics']), $l['specifics']));
        $res = $this->call($c, 'AddFixedPriceItem', '<Item>'
            . '<Title>' . $e(mb_substr($l['title'], 0, 80)) . '</Title>'
            . '<Description><![CDATA[' . str_replace(']]>', ']]&gt;', $l['description_html']) . ']]></Description>'
            . '<PrimaryCategory><CategoryID>' . $e($l['category_id']) . '</CategoryID></PrimaryCategory>'
            . '<StartPrice currencyID="USD">' . number_format($l['price'], 2, '.', '') . '</StartPrice>'
            . '<ConditionID>' . (int) $l['condition_id'] . '</ConditionID>'
            . '<Quantity>' . (int) $l['qty'] . '</Quantity>'
            . ($l['sku'] ? '<SKU>' . $e(mb_substr($l['sku'], 0, 50)) . '</SKU>' : '')
            . '<ListingType>FixedPriceItem</ListingType><ListingDuration>GTC</ListingDuration>'
            . '<Country>US</Country><Currency>USD</Currency><Location>' . $e($l['location']) . '</Location><PostalCode>' . $e($l['zip']) . '</PostalCode>'
            . '<DispatchTimeMax>' . (int) $l['handling_days'] . '</DispatchTimeMax>'
            . '<PictureDetails>' . $pics . '</PictureDetails>'
            . ($specs ? '<ItemSpecifics>' . $specs . '</ItemSpecifics>' : '')
            . '<SellerProfiles>'
            . '<SellerPaymentProfile><PaymentProfileID>' . $e($l['payment_policy']) . '</PaymentProfileID></SellerPaymentProfile>'
            . '<SellerReturnProfile><ReturnProfileID>' . $e($l['return_policy']) . '</ReturnProfileID></SellerReturnProfile>'
            . '<SellerShippingProfile><ShippingProfileID>' . $e($l['shipping_policy']) . '</ShippingProfileID></SellerShippingProfile>'
            . '</SellerProfiles></Item>');
        $id = (string) $res->ItemID;
        if ($id === '') {
            throw new RuntimeException('eBay did not return a listing number.');
        }

        return $id;
    }

    /** Takes a listing down on eBay (we stop selling it there). */
    public function endListing(ChannelConnection $c, string $itemId): void
    {
        $this->call($c, 'EndFixedPriceItem', '<ItemID>' . htmlspecialchars($itemId) . '</ItemID><EndingReason>NotAvailable</EndingReason>');
    }

    /** @return iterable<\SimpleXMLElement> */
    protected function activeItems(ChannelConnection $c): iterable
    {
        for ($page = 1; $page <= 50; $page++) {
            $res = $this->call($c, 'GetMyeBaySelling', "<ActiveList><Include>true</Include><Pagination><EntriesPerPage>200</EntriesPerPage><PageNumber>{$page}</PageNumber></Pagination></ActiveList><DetailLevel>ReturnAll</DetailLevel>");
            foreach ($res->ActiveList->ItemArray->Item ?? [] as $item) {
                yield $item;
            }
            if ($page >= (int) ($res->ActiveList->PaginationResult->TotalNumberOfPages ?? 1)) {
                return;
            }
        }
    }
}
