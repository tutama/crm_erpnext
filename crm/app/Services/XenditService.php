<?php

namespace App\Services;

use App\Models\Contract;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class XenditService
{
    /**
     * Create a Xendit Invoice in the Sandbox.
     * Returns an array containing the invoice ID and checkout URL.
     */
    public function createInvoice(Contract $contract): array
    {
        $secretKey = config('services.xendit.secret_key');

        if (empty($secretKey)) {
            Log::warning("Xendit API Secret Key is not configured. Falling back to mock invoice.");
            return [
                'id' => 'mock_xendit_' . Str::lower(Str::random(8)),
                'url' => 'https://checkout-staging.xendit.co/v2/invoices/mock_xendit_123'
            ];
        }

        // Build the payload
        $payload = [
            'external_id' => $contract->id,
            'amount' => (int) $contract->amount,
            'description' => "Contract Payment for: " . $contract->contract_title,
            'invoice_duration' => 86400, // 24 hours
            'currency' => 'IDR',
            'customer' => [
                'given_names' => $contract->customer_name,
                'email' => $contract->lead ? $contract->lead->email : 'customer@example.com',
            ],
            'success_redirect_url' => route('dashboard'),
            'failure_redirect_url' => route('dashboard'),
        ];

        Log::info("Xendit API: Creating Invoice for contract {$contract->id} with payload: " . json_encode($payload));

        $response = Http::withBasicAuth($secretKey, '')
            ->post('https://api.xendit.co/v2/invoices', $payload);

        if ($response->failed()) {
            Log::error("Xendit API Error response: " . $response->body());
            throw new \Exception("Failed to create Xendit Invoice: " . $response->body());
        }

        $id = $response->json('id');
        $invoiceUrl = $response->json('invoice_url');

        Log::info("Xendit API Success: Invoice created with ID {$id}");

        return [
            'id' => $id,
            'url' => $invoiceUrl
        ];
    }
}
