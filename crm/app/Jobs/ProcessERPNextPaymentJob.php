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

class ProcessERPNextPaymentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected Contract $contract;
    protected string $referenceNo;
    protected string $referenceDate;

    /**
     * Create a new job instance.
     */
    public function __construct(Contract $contract, string $referenceNo, string $referenceDate)
    {
        $this->contract = $contract;
        $this->referenceNo = $referenceNo;
        $this->referenceDate = $referenceDate;
    }

    /**
     * Execute the job.
     */
    public function handle(ERPNextService $erpnextService): void
    {
        Log::info("ProcessERPNextPaymentJob: Processing payment for contract {$this->contract->id}");

        // If the invoice hasn't been created yet, we must sync it first.
        if (!$this->contract->erpnext_invoice_id) {
            Log::info("ProcessERPNextPaymentJob: Sales Invoice not created in ERPNext yet. Syncing invoice first.");
            $invoiceId = $erpnextService->createSalesInvoice($this->contract);
            $this->contract->update([
                'invoice_status' => 'CREATED',
                'erpnext_invoice_id' => $invoiceId,
            ]);
        }

        try {
            $paymentId = $erpnextService->createPaymentEntry(
                $this->contract,
                $this->referenceNo,
                $this->referenceDate
            );

            Log::info("ProcessERPNextPaymentJob Success: Payment Entry {$paymentId} created for contract {$this->contract->id}");
        } catch (\Exception $e) {
            Log::error("ProcessERPNextPaymentJob Error for contract {$this->contract->id}: " . $e->getMessage());
            throw $e; // Throw exception to trigger queue retry
        }
    }
}
