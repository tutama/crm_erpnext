<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Lead;
use App\Services\ERPNextService;
use App\Services\XenditService;
use App\Jobs\SyncERPNextInvoiceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class ContractController extends Controller
{
    protected ERPNextService $erpnextService;

    public function __construct(ERPNextService $erpnextService)
    {
        $this->erpnextService = $erpnextService;
    }

    /**
     * Create a new contract.
     * POST /contracts
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'lead_id' => 'required|string|exists:leads,id',
            'customer_name' => 'required|string|max:255',
            'contract_title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'currency' => 'nullable|string|max:10',
        ]);

        // Generate contract ID (e.g. contract_abc123)
        $id = 'contract_' . Str::lower(Str::random(6));

        $contract = Contract::create(array_merge($validated, [
            'id' => $id,
            'currency' => $validated['currency'] ?: 'IDR',
            'status' => 'DRAFT',
            'invoice_status' => 'PENDING',
            'payment_status' => 'UNPAID',
        ]));

        // Business Rule: Update Lead pipeline stage to CONTRACT_CREATED
        $lead = Lead::find($validated['lead_id']);
        if ($lead) {
            $lead->update(['stage' => 'CONTRACT_CREATED']);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($contract, 201);
        }

        return redirect()->route('dashboard')
            ->with('success', 'Contract created successfully!')
            ->with('json_response', json_encode($contract, JSON_PRETTY_PRINT));
    }

    /**
     * Retrieve contract status.
     * GET /contracts/{id}
     */
    public function show(string $id): JsonResponse
    {
        $contract = Contract::findOrFail($id);

        return response()->json([
            'id' => $contract->id,
            'lead_id' => $contract->lead_id,
            'customer_name' => $contract->customer_name,
            'contract_title' => $contract->contract_title,
            'amount' => (float) $contract->amount,
            'currency' => $contract->currency,
            'status' => $contract->status,
            'invoice_status' => $contract->invoice_status,
            'erpnext_invoice_id' => $contract->erpnext_invoice_id,
            'payment_status' => $contract->payment_status,
            'created_at' => $contract->created_at,
            'updated_at' => $contract->updated_at,
        ]);
    }

    /**
     * Sign a contract manually (Option A).
     * POST /contracts/{id}/sign
     */
    public function sign(Request $request, string $id, XenditService $xenditService)
    {
        $contract = Contract::findOrFail($id);

        // Safeguard: Check if already signed
        if ($contract->status === 'SIGNED') {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json($contract);
            }
            return redirect()->route('dashboard')
                ->with('success', 'Contract already signed.')
                ->with('json_response', json_encode($contract, JSON_PRETTY_PRINT));
        }

        // 1. Mark contract as SIGNED
        $contract->update(['status' => 'SIGNED']);

        // 2. Update Lead stage to SIGNED (if exists)
        if ($contract->lead) {
            $contract->lead->update(['stage' => 'SIGNED']);
        }

        // 3. Generate Xendit Invoice (Sandbox)
        try {
            $xenditInvoice = $xenditService->createInvoice($contract);
            $contract->update([
                'xendit_invoice_id' => $xenditInvoice['id'],
                'xendit_invoice_url' => $xenditInvoice['url'],
            ]);
        } catch (\Exception $e) {
            Log::error("Xendit Invoice creation failed during contract signing for {$contract->id}: " . $e->getMessage());
        }

        // 4. Dispatch background job to create ERPNext Invoice
        SyncERPNextInvoiceJob::dispatch($contract);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($contract);
        }

        return redirect()->route('dashboard')
            ->with('success', 'Contract signed successfully! Xendit invoice generated, and ERPNext invoice creation is queued in the background.')
            ->with('json_response', json_encode($contract, JSON_PRETTY_PRINT));
    }

    /**
     * Retry failed ERPNext invoice creation.
     * POST /contracts/{id}/retry-invoice
     */
    public function retryInvoice(Request $request, string $id)
    {
        $contract = Contract::findOrFail($id);

        if ($contract->status !== 'SIGNED') {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['error' => 'Contract must be signed first.'], 400);
            }
            return redirect()->route('dashboard')->with('error', 'Contract must be signed first.');
        }

        if ($contract->invoice_status === 'CREATED' && $contract->erpnext_invoice_id) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Invoice already created.',
                    'contract' => $contract
                ]);
            }
            return redirect()->route('dashboard')
                ->with('success', 'Invoice already created.')
                ->with('json_response', json_encode($contract, JSON_PRETTY_PRINT));
        }

        try {
            $invoiceId = $this->erpnextService->createSalesInvoice($contract);
            $contract->update([
                'invoice_status' => 'CREATED',
                'erpnext_invoice_id' => $invoiceId,
            ]);

            if ($contract->lead) {
                // If it was already paid in CRM but invoiced failed earlier, set stage to PAID, else INVOICED
                $stage = $contract->payment_status === 'PAID' ? 'PAID' : 'INVOICED';
                $contract->lead->update(['stage' => $stage]);
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => 'Invoice sync succeeded.',
                    'contract' => $contract
                ]);
            }

            return redirect()->route('dashboard')
                ->with('success', 'Invoice sync succeeded for invoice ' . $invoiceId . '!')
                ->with('json_response', json_encode($contract, JSON_PRETTY_PRINT));
        } catch (\Exception $e) {
            Log::error("ERPNext Invoice retry failed for {$contract->id}: " . $e->getMessage());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'error' => 'ERPNext integration failed.',
                    'details' => $e->getMessage(),
                    'contract' => $contract
                ], 502);
            }

            return redirect()->route('dashboard')
                ->with('error', 'ERPNext integration failed: ' . $e->getMessage())
                ->with('json_response', json_encode($contract, JSON_PRETTY_PRINT));
        }
    }
}
