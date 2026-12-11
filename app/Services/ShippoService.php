<?php

namespace App\Services;

use App\Models\Shipment;
use Illuminate\Support\Facades\Http;

/** Shipping labels through Shippo (USPS, UPS, FedEx, DHL rates in one API). The label is paid from the seller's earnings. */
class ShippoService
{
    private const API = 'https://api.goshippo.com';

    public static function enabled(): bool
    {
        return filled(config('services.shippo.token'));
    }

    private function http()
    {
        return Http::withHeaders(['Authorization' => 'ShippoToken ' . config('services.shippo.token')])->acceptJson()->timeout(30);
    }

    /** Rates for one parcel from the seller's address to the buyer's. @return array{0: array, 1: ?string} rates, or why there are none */
    public function rates(Shipment $s, array $parcel, bool $return = false): array
    {
        $seller = $s->seller;
        $order = $s->order;
        $res = $this->http()->post(self::API . '/shipments/', [
            'address_from' => ['name' => $seller->owner_name ?: $seller->store_name, 'company' => $seller->business_name ?: $seller->store_name, 'street1' => $seller->address,
                'city' => $seller->city, 'state' => $seller->state, 'zip' => $seller->zip, 'country' => 'US', 'phone' => $seller->business_phone, 'email' => $seller->user?->email],
            'address_to' => ['name' => $order->name, 'street1' => $order->address, 'street2' => $order->address2, 'city' => $order->city, 'state' => $order->state,
                'zip' => $order->zip, 'country' => $order->country ?: 'US', 'phone' => $order->phone],
            'parcels' => [['length' => $parcel['length'], 'width' => $parcel['width'], 'height' => $parcel['height'], 'distance_unit' => 'in',
                'weight' => $parcel['weight'], 'mass_unit' => 'lb']],
            'async' => false,
        ] + ($return ? ['extra' => ['is_return' => true]] : [])); // a return label ships buyer -> seller
        if (! $res->successful()) {
            return [[], 'The carrier service did not answer. Check both addresses and try again.'];
        }
        $rates = collect($res->json('rates', []))->map(fn ($r) => ['id' => $r['object_id'], 'carrier' => $r['provider'], 'service' => $r['servicelevel']['name'] ?? '',
            'amount' => (float) $r['amount'], 'days' => $r['estimated_days'] ?? null])->sortBy('amount')->values()->all();
        $why = collect($res->json('messages', []))->pluck('text')->filter()->first();

        return [$rates, $rates ? null : ($why ?: 'No carrier can ship this parcel between these addresses.')];
    }

    /** Looks the rate up again so the price charged is Shippo's, never one sent from the browser. */
    public function rate(string $rateId): ?array
    {
        $res = $this->http()->get(self::API . '/rates/' . rawurlencode($rateId));

        return $res->successful() ? ['carrier' => $res->json('provider'), 'amount' => (float) $res->json('amount'), 'currency' => $res->json('currency')] : null;
    }

    /** @return array{0: ?array, 1: ?string} label (url, tracking), or the carrier's error */
    public function buy(string $rateId): array
    {
        $res = $this->http()->post(self::API . '/transactions/', ['rate' => $rateId, 'label_file_type' => 'PDF_4x6', 'async' => false]);
        if ($res->json('status') !== 'SUCCESS') {
            return [null, collect($res->json('messages', []))->pluck('text')->filter()->first() ?: 'The label could not be bought.'];
        }

        return [['url' => $res->json('label_url'), 'tracking' => $res->json('tracking_number')], null];
    }
}
