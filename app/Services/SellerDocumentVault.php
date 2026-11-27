<?php

namespace App\Services;

use App\Models\SellerDocument;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Stripe\StripeClient;

/**
 * Keeps a second copy of each seller document in Stripe (Files API); ours stays on the private disk.
 * This is storage only: Stripe verifies what the seller submits in Connect onboarding and Identity.
 */
class SellerDocumentVault
{
    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /** Never throws: a Stripe problem must not block sign-up. `stripe:sync-documents` retries what is missing. */
    public function upload(SellerDocument $doc): bool
    {
        if (! config('services.stripe.secret') || ! Storage::disk('local')->exists($doc->path)) {
            return false;
        }

        try {
            $doc->update(['stripe_file_id' => $this->send(
                Storage::disk('local')->path($doc->path),
                str_starts_with($doc->type, 'id_') ? 'identity_document' : 'account_requirement',
            )]);

            return true;
        } catch (\Throwable $e) {
            Log::warning("Seller document {$doc->id} was not copied to Stripe: " . $e->getMessage());

            return false;
        }
    }

    /** Uploads one local file and returns Stripe's file id. */
    public function send(string $path, string $purpose): string
    {
        $handle = fopen($path, 'r');
        try {
            return $this->stripe()->files->create(['purpose' => $purpose, 'file' => $handle])->id;
        } finally {
            is_resource($handle) && fclose($handle);
        }
    }
}
