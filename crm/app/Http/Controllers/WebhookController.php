<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ProcessedEvent;
use App\Services\ERPNextService;
use App\Jobs\ProcessERPNextPaymentJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    protected ERPNextService $erpnextService;

    public function __construct(ERPNextService $erpnextService)
    {
        $this->erpnextService = $erpnextService;
    }

    /**
     * E-Signature Webhook
     * POST /webhooks/esignature
     */
    public function handleEsignature(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'contract_id' => 'required|string|exists:contracts,id',
            'signature_status' => 'required|string|in:SIGNED',
            'provider_event_id' => 'required|string',
        ]);

        $eventId = $validated['provider_event_id'];
        $contractId = $validated['contract_id'];

        // 1. Idempotency Check (Deduplication)
        $alreadyProcessed = ProcessedEvent::where('id', $eventId)->exists();
        if ($alreadyProcessed) {
            Log::info("Webhook E-Signature: Event {$eventId} already processed. Skipping.");
            return response()->json([
                'message' => 'Event already processed (duplicate ignored).',
                'status' => 'skipped'
            ], 200);
        }

        // 2. Wrap processing in a transaction to log event & perform updates atomically
        $contract = DB::transaction(function () use ($validated, $eventId, $contractId) {
            ProcessedEvent::create([
                'id' => $eventId,
                'provider' => 'esignature',
                'payload' => $validated,
            ]);

            $contract = Contract::lockForUpdate()->find($contractId);
            return $contract;
        });

        if (!$contract) {
            return response()->json(['error' => 'Contract not found.'], 404);
        }

        // 3. Mark contract as SIGNED & update Lead Stage
        if ($contract->status !== 'SIGNED') {
            $contract->update(['status' => 'SIGNED']);
            if ($contract->lead) {
                $contract->lead->update(['stage' => 'SIGNED']);
            }
        }

        // 4. Trigger ERPNext invoice creation (only if not already created)
        if ($contract->invoice_status !== 'CREATED' && !$contract->erpnext_invoice_id) {
            try {
                $invoiceId = $this->erpnextService->createSalesInvoice($contract);
                $contract->update([
                    'invoice_status' => 'CREATED',
                    'erpnext_invoice_id' => $invoiceId,
                ]);

                if ($contract->lead) {
                    $contract->lead->update(['stage' => 'INVOICED']);
                }
            } catch (\Exception $e) {
                Log::error("Webhook E-Signature: ERPNext invoice creation failed for {$contract->id}: " . $e->getMessage());
                $contract->update([
                    'invoice_status' => 'FAILED',
                ]);
                return response()->json([
                    'message' => 'E-signature received, but ERPNext invoice creation failed.',
                    'error' => $e->getMessage(),
                    'contract' => $contract
                ], 422);
            }
        }

        return response()->json([
            'message' => 'E-signature processed successfully.',
            'contract' => $contract
        ]);
    }

    /**
     * Payment Webhook
     * POST /webhooks/payment
     */
    public function handlePayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'contract_id' => 'required|string|exists:contracts,id',
            'payment_status' => 'required|string|in:PAID',
            'amount' => 'required|numeric',
            'currency' => 'required|string',
            'provider_event_id' => 'required|string',
        ]);

        $eventId = $validated['provider_event_id'];
        $contractId = $validated['contract_id'];

        // 1. Idempotency Check (Deduplication)
        $alreadyProcessed = ProcessedEvent::where('id', $eventId)->exists();
        if ($alreadyProcessed) {
            Log::info("Webhook Payment: Event {$eventId} already processed. Skipping.");
            return response()->json([
                'message' => 'Event already processed (duplicate ignored).',
                'status' => 'skipped'
            ], 200);
        }

        // 2. Save event log and update states atomically
        $contract = DB::transaction(function () use ($validated, $eventId, $contractId) {
            ProcessedEvent::create([
                'id' => $eventId,
                'provider' => 'payment',
                'payload' => $validated,
            ]);

            $contract = Contract::lockForUpdate()->find($contractId);
            if ($contract) {
                $contract->update([
                    'payment_status' => 'PAID',
                ]);

                if ($contract->lead) {
                    $contract->lead->update(['stage' => 'PAID']);
                }
            }
            return $contract;
        });

        // Note: Strictly no invoice creation is triggered during payment processing.
        // The invoice should have been created during contract signing.

        return response()->json([
            'message' => 'Payment processed successfully.',
            'contract' => $contract
        ]);
    }

    /**
     * Xendit Invoice Paid Webhook
     * POST /webhooks/xendit
     */
    public function handleXenditWebhook(Request $request): JsonResponse
    {
        $callbackToken = $request->header('x-callback-token');
        $expectedToken = config('services.xendit.callback_token');

        // Optional callback token validation
        if ($expectedToken && $request->header('x-callback-token') !== $expectedToken) {
            if (app()->environment('local') && $expectedToken === 'xnd_callback_token_123') {
                Log::warning("Xendit Webhook: Callback token mismatch. Expected: {$expectedToken}, Received: {$callbackToken}. Bypassing check because environment is local.");
            } else {
                Log::warning("Xendit Webhook: Callback token mismatch. Received: {$callbackToken}");
                return response()->json(['error' => 'Invalid callback token.'], 403);
            }
        }

        $eventId = $request->input('id'); // Xendit Invoice ID
        $contractId = $request->input('external_id');
        $status = $request->input('status');

        if (empty($eventId) || empty($contractId)) {
            return response()->json(['error' => 'Missing required fields.'], 400);
        }

        // We only care if status is PAID
        if ($status !== 'PAID') {
            Log::info("Xendit Webhook: Invoice status is {$status} (not PAID) for contract {$contractId}. Skipping.");
            return response()->json(['message' => 'Status is not PAID. Skipping.'], 200);
        }

        // 1. Idempotency Check (Deduplication)
        $alreadyProcessed = ProcessedEvent::where('id', 'xendit_' . $eventId)->exists();
        if ($alreadyProcessed) {
            Log::info("Xendit Webhook: Event xendit_{$eventId} already processed. Skipping.");
            return response()->json([
                'message' => 'Event already processed (duplicate ignored).',
                'status' => 'skipped'
            ], 200);
        }

        // 2. Find contract
        $contract = Contract::where('id', $contractId)->first();
        if (!$contract) {
            Log::error("Xendit Webhook: Contract {$contractId} not found.");
            return response()->json(['error' => 'Contract not found.'], 404);
        }

        // 3. Mark contract as PAID & log event in a transaction
        $contract = DB::transaction(function () use ($eventId, $contract) {
            ProcessedEvent::create([
                'id' => 'xendit_' . $eventId,
                'provider' => 'xendit',
                'payload' => request()->all(),
            ]);

            $contract->update([
                'payment_status' => 'PAID',
            ]);

            if ($contract->lead) {
                $contract->lead->update(['stage' => 'PAID']);
            }

            return $contract;
        });

        // 4. Dispatch the background job to submit invoice & create Payment Entry in ERPNext
        $referenceDate = now()->toDateString();
        ProcessERPNextPaymentJob::dispatch($contract, $eventId, $referenceDate);

        Log::info("Xendit Webhook Success: Contract {$contract->id} marked as PAID. Dispatched background payment syncing job.");

        return response()->json([
            'message' => 'Xendit payment processed successfully.',
            'contract' => $contract
        ]);
    }
}
