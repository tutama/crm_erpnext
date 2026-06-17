<?php

namespace App\Services;

use App\Models\Contract;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ERPNextService
{
    /**
     * Determine if the service is operating in mock mode.
     */
    public function isMock(): bool
    {
        $url = config('services.erpnext.url');
        $apiKey = config('services.erpnext.api_key');
        $apiSecret = config('services.erpnext.api_secret');

        // If credentials are empty or ERPNEXT_MOCK is true, operate in mock mode
        return config('services.erpnext.mock', true) || empty($url) || empty($apiKey) || empty($apiSecret);
    }

    /**
     * Get the headers required for ERPNext API requests.
     */
    protected function getHeaders(): array
    {
        $apiKey = config('services.erpnext.api_key');
        $apiSecret = config('services.erpnext.api_secret');

        return [
            'Authorization' => "token {$apiKey}:{$apiSecret}",
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * Build the resource URL for the given doctype.
     */
    protected function buildUrl(string $doctype): string
    {
        $baseUrl = rtrim(config('services.erpnext.url'), '/');
        return "{$baseUrl}/api/resource/{$doctype}";
    }

    /**
     * Ensure the customer exists in ERPNext.
     * Returns the customer name/id reference.
     */
    public function ensureCustomer(string $customerName): string
    {
        if ($this->isMock()) {
            Log::info("ERPNext Mock: Customer '{$customerName}' ensured.");
            return $customerName;
        }

        $url = $this->buildUrl('Customer');

        // Search for existing customer
        $response = Http::withHeaders($this->getHeaders())
            ->get($url, [
                'filters' => json_encode([['Customer', 'customer_name', '=', $customerName]])
            ]);

        if ($response->failed()) {
            throw new \Exception("Failed to check customer in ERPNext: " . $response->body());
        }

        $data = $response->json('data');
        if (!empty($data)) {
            return $data[0]['name'];
        }

        // Create new customer
        $createResponse = Http::withHeaders($this->getHeaders())
            ->post($url, [
                'customer_name' => $customerName,
                'customer_type' => 'Individual',
                'customer_group' => 'Individual',
                'territory' => 'Rest Of The World',
            ]);

        if ($createResponse->failed()) {
            throw new \Exception("Failed to create customer in ERPNext: " . $createResponse->body());
        }

        return $createResponse->json('data.name');
    }

    /**
     * Ensure the item exists in ERPNext.
     * Returns the item code/id reference.
     */
    public function ensureItem(string $itemCode): string
    {
        if ($this->isMock()) {
            Log::info("ERPNext Mock: Item '{$itemCode}' ensured.");
            return $itemCode;
        }

        $url = $this->buildUrl('Item');

        // Search for existing item
        $response = Http::withHeaders($this->getHeaders())
            ->get($url, [
                'filters' => json_encode([['Item', 'item_code', '=', $itemCode]])
            ]);

        if ($response->failed()) {
            throw new \Exception("Failed to check item in ERPNext: " . $response->body());
        }

        $data = $response->json('data');
        if (!empty($data)) {
            return $data[0]['name'];
        }

        // Create new non-stock service item
        $createResponse = Http::withHeaders($this->getHeaders())
            ->post($url, [
                'item_code' => $itemCode,
                'item_name' => $itemCode,
                'item_group' => 'All Item Groups',
                'stock_uom' => 'Nos',
                'is_stock_item' => 0
            ]);

        if ($createResponse->failed()) {
            throw new \Exception("Failed to create item in ERPNext: " . $createResponse->body());
        }

        return $createResponse->json('data.name');
    }

    /**
     * Create a Sales Invoice in ERPNext for the given contract.
     * Returns the erpnext_invoice_id.
     */
    public function createSalesInvoice(Contract $contract): string
    {
        if ($this->isMock()) {
            Log::info("ERPNext Mock: Creating Sales Invoice for Contract ID: {$contract->id}");
            return 'MOCK-SINV-' . date('Y') . '-' . str_pad(rand(1, 99999), 5, '0', STR_PAD_LEFT);
        }

        // 1. Ensure Customer exists
        $customerName = $this->ensureCustomer($contract->customer_name);

        // 2. Ensure Item exists
        $itemCode = $this->ensureItem($contract->contract_title);

        // 3. Create Sales Invoice
        $url = $this->buildUrl('Sales Invoice');

        $payload = [
            'customer' => $customerName,
            'company' => config('services.erpnext.company', 'Wind Power'),
            'currency' => $contract->currency,
            'docstatus' => 0, // Draft state
            'items' => [
                [
                    'item_code' => $itemCode,
                    'qty' => 1,
                    'rate' => (float) $contract->amount,
                ]
            ]
        ];

        Log::info("ERPNext API: Creating Sales Invoice with payload: " . json_encode($payload));

        $response = Http::withHeaders($this->getHeaders())
            ->post($url, $payload);

        if ($response->failed()) {
            Log::error("ERPNext API Error response: " . $response->body());
            throw new \Exception("Failed to create Sales Invoice in ERPNext: " . $response->body());
        }

        $invoiceId = $response->json('data.name');
        Log::info("ERPNext API Success: Sales Invoice created with ID {$invoiceId}");

        return $invoiceId;
    }

    /**
     * Fetch Sales Invoice details from ERPNext.
     */
    public function getSalesInvoice(string $invoiceId): array
    {
        if ($this->isMock()) {
            Log::info("ERPNext Mock: Getting Sales Invoice ID: {$invoiceId}");
            return [
                'debit_to' => '1132.001 - Piutang Lain-lain 1 - TC',
                'docstatus' => 0
            ];
        }

        $url = $this->buildUrl('Sales Invoice') . '/' . urlencode($invoiceId);

        $response = Http::withHeaders($this->getHeaders())->get($url);

        if ($response->failed()) {
            Log::error("ERPNext API Error response during invoice fetch: " . $response->body());
            throw new \Exception("Failed to fetch Sales Invoice: " . $response->body());
        }

        return $response->json('data') ?? [];
    }

    /**
     * Submit a Sales Invoice in ERPNext.
     */
    public function submitSalesInvoice(string $invoiceId): void
    {
        if ($this->isMock()) {
            Log::info("ERPNext Mock: Submitting Sales Invoice ID: {$invoiceId}");
            return;
        }

        $url = $this->buildUrl('Sales Invoice') . '/' . urlencode($invoiceId);

        Log::info("ERPNext API: Submitting Sales Invoice {$invoiceId}");

        $response = Http::withHeaders($this->getHeaders())
            ->put($url, [
                'docstatus' => 1
            ]);

        if ($response->failed()) {
            Log::error("ERPNext API Error response during submission: " . $response->body());
            throw new \Exception("Failed to submit Sales Invoice: " . $response->body());
        }

        Log::info("ERPNext API Success: Sales Invoice {$invoiceId} submitted.");
    }

    /**
     * Create and submit a Payment Entry in ERPNext for a contract.
     */
    public function createPaymentEntry(Contract $contract, string $referenceNo, string $referenceDate): string
    {
        if ($this->isMock()) {
            Log::info("ERPNext Mock: Creating Payment Entry for Contract ID: {$contract->id}");
            return 'MOCK-PAY-' . date('Y') . '-' . str_pad(rand(1, 99999), 5, '0', STR_PAD_LEFT);
        }

        if (!$contract->erpnext_invoice_id) {
            throw new \Exception("Cannot create Payment Entry because contract does not have an ERPNext Invoice ID.");
        }

        // 1. Fetch Sales Invoice to check status and get `debit_to` (party account)
        $invoice = $this->getSalesInvoice($contract->erpnext_invoice_id);
        $debitTo = $invoice['debit_to'] ?? '1132.001 - Piutang Lain-lain 1 - TC';
        $docstatus = $invoice['docstatus'] ?? 0;

        // 2. If the invoice is still draft (docstatus = 0), submit it first!
        if ($docstatus === 0) {
            Log::info("ERPNext: Sales Invoice {$contract->erpnext_invoice_id} is in Draft. Submitting it before payment.");
            $this->submitSalesInvoice($contract->erpnext_invoice_id);
        }

        // 3. Create & Submit Payment Entry
        $url = $this->buildUrl('Payment Entry');

        $payload = [
            'payment_type' => 'Receive',
            'party_type' => 'Customer',
            'party' => $this->ensureCustomer($contract->customer_name),
            'paid_amount' => (float) $contract->amount,
            'received_amount' => (float) $contract->amount,
            'paid_from' => $debitTo,
            'paid_to' => config('services.erpnext.bank_account', '2121.001 - Dp Penjualan - TC'),
            'reference_no' => $referenceNo,
            'reference_date' => $referenceDate,
            'company' => config('services.erpnext.company', 'Wind Power'),
            'docstatus' => 1, // Auto-submit
            'references' => [
                [
                    'reference_doctype' => 'Sales Invoice',
                    'reference_name' => $contract->erpnext_invoice_id,
                    'allocated_amount' => (float) $contract->amount,
                ]
            ]
        ];

        Log::info("ERPNext API: Creating and Submitting Payment Entry with payload: " . json_encode($payload));

        $response = Http::withHeaders($this->getHeaders())
            ->post($url, $payload);

        if ($response->failed()) {
            Log::error("ERPNext API Error response during payment creation: " . $response->body());
            throw new \Exception("Failed to create Payment Entry in ERPNext: " . $response->body());
        }

        $paymentId = $response->json('data.name');
        Log::info("ERPNext API Success: Payment Entry created and submitted: {$paymentId}");

        return $paymentId;
    }
}
