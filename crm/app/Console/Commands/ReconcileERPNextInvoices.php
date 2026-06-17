<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Services\ERPNextService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReconcileERPNextInvoices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'crm:reconcile';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reconcile CRM invoices and payments with ERPNext';

    protected ERPNextService $erpnextService;

    public function __construct(ERPNextService $erpnextService)
    {
        parent::__construct();
        $this->erpnextService = $erpnextService;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info("Starting CRM-to-ERPNext reconciliation job...");

        // 1. Retry failed invoice creations
        $failedContracts = Contract::where('status', 'SIGNED')
            ->where(function ($query) {
                $query->where('invoice_status', 'FAILED')
                      ->orWhere('invoice_status', 'PENDING');
            })
            ->get();

        $this->info("Found " . $failedContracts->count() . " contracts with pending/failed ERPNext invoice creation.");

        foreach ($failedContracts as $contract) {
            $this->comment("Retrying ERPNext invoice creation for Contract: {$contract->id}...");
            try {
                $invoiceId = $this->erpnextService->createSalesInvoice($contract);
                $contract->update([
                    'invoice_status' => 'CREATED',
                    'erpnext_invoice_id' => $invoiceId,
                ]);

                if ($contract->lead) {
                    $stage = $contract->payment_status === 'PAID' ? 'PAID' : 'INVOICED';
                    $contract->lead->update(['stage' => $stage]);
                }

                $this->info("Successfully created invoice {$invoiceId} for Contract: {$contract->id}.");
            } catch (\Exception $e) {
                $this->error("Failed to create invoice for Contract: {$contract->id}. Error: " . $e->getMessage());
            }
        }

        // 2. Check ERPNext for payment status updates of existing invoices
        $unpaidContracts = Contract::where('status', 'SIGNED')
            ->where('invoice_status', 'CREATED')
            ->whereNotNull('erpnext_invoice_id')
            ->where('payment_status', 'UNPAID')
            ->get();

        $this->info("Found " . $unpaidContracts->count() . " unpaid contracts with ERPNext invoice IDs. Checking status in ERPNext...");

        foreach ($unpaidContracts as $contract) {
            if ($this->erpnextService->isMock()) {
                // In Mock mode, we simulate payment check. Let's keep it unpaid or randomly sync.
                $this->comment("ERPNext Mock Mode: Skipping real payment query for Invoice {$contract->erpnext_invoice_id}.");
                continue;
            }

            try {
                $url = rtrim(config('services.erpnext.url'), '/') . "/api/resource/Sales Invoice/" . urlencode($contract->erpnext_invoice_id);
                $apiKey = config('services.erpnext.api_key');
                $apiSecret = config('services.erpnext.api_secret');

                $response = Http::withHeaders([
                    'Authorization' => "token {$apiKey}:{$apiSecret}",
                    'Accept' => 'application/json'
                ])->get($url);

                if ($response->successful()) {
                    $data = $response->json('data');
                    
                    // ERPNext unpaid outstanding amount is in outstanding_amount field
                    $outstanding = $data['outstanding_amount'] ?? $data['grand_total'] ?? 1.0;
                    $docStatus = $data['docstatus'] ?? 0; // 1 = Submitted

                    // If it is submitted and outstanding_amount is 0, then it is Paid!
                    if ($docStatus === 1 && (float)$outstanding === 0.0) {
                        $contract->update(['payment_status' => 'PAID']);
                        if ($contract->lead) {
                            $contract->lead->update(['stage' => 'PAID']);
                        }
                        $this->info("Invoice {$contract->erpnext_invoice_id} is marked as PAID in ERPNext. Syncing state back to CRM.");
                    } else {
                        $this->comment("Invoice {$contract->erpnext_invoice_id} outstanding amount is {$outstanding}. Still unpaid.");
                    }
                } else {
                    $this->error("Failed to query invoice status for {$contract->erpnext_invoice_id}: HTTP " . $response->status());
                }
            } catch (\Exception $e) {
                $this->error("Error checking payment status for Invoice {$contract->erpnext_invoice_id}: " . $e->getMessage());
            }
        }

        $this->info("Reconciliation job completed.");
        return 0;
    }
}
