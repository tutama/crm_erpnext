<?php

namespace App\Jobs;

use App\Models\Contract;
use App\Services\ERPNextService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncERPNextInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected Contract $contract;

    /**
     * Create a new job instance.
     */
    public function __construct(Contract $contract)
    {
        $this->contract = $contract;
    }

    /**
     * Execute the job.
     */
    public function handle(ERPNextService $erpnextService): void
    {
        Log::info("SyncERPNextInvoiceJob: Syncing invoice for contract {$this->contract->id}");

        if ($this->contract->invoice_status === 'CREATED' && $this->contract->erpnext_invoice_id) {
            Log::info("SyncERPNextInvoiceJob: Invoice already created.");
            return;
        }

        try {
            $invoiceId = $erpnextService->createSalesInvoice($this->contract);
            $this->contract->update([
                'invoice_status' => 'CREATED',
                'erpnext_invoice_id' => $invoiceId,
            ]);

            if ($this->contract->lead) {
                // If it was already paid, transition to PAID, otherwise INVOICED
                $stage = $this->contract->payment_status === 'PAID' ? 'PAID' : 'INVOICED';
                $this->contract->lead->update(['stage' => $stage]);
            }

            Log::info("SyncERPNextInvoiceJob Success: Invoice {$invoiceId} created for contract {$this->contract->id}");
        } catch (\Exception $e) {
            Log::error("SyncERPNextInvoiceJob Error for contract {$this->contract->id}: " . $e->getMessage());
            $this->contract->update([
                'invoice_status' => 'FAILED',
            ]);
            throw $e; // Throw exception to trigger queue retry
        }
    }
}
