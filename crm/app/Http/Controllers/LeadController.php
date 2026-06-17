<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LeadController extends Controller
{
    /**
     * Create a new lead.
     * POST /leads
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'source' => 'nullable|string|max:255',
            'assigned_to' => 'nullable|string|max:255',
        ]);

        // Generate a custom lead ID matching the prompt format (e.g., lead_abc123)
        $id = 'lead_' . Str::lower(Str::random(6));

        $lead = Lead::create(array_merge($validated, ['id' => $id]));

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($lead, 201);
        }

        return redirect()->route('dashboard')
            ->with('success', 'Lead created successfully!')
            ->with('json_response', json_encode($lead, JSON_PRETTY_PRINT));
    }

    /**
     * Update the pipeline stage of a lead.
     * PATCH /leads/{id}/stage
     */
    public function updateStage(Request $request, string $id)
    {
        $lead = Lead::findOrFail($id);

        $allowedStages = [
            'NEW', 'CONTACTED', 'QUALIFIED', 'NEGOTIATION', 
            'CONTRACT_CREATED', 'SIGNED', 'INVOICED', 'PAID'
        ];

        $validated = $request->validate([
            'stage' => 'required|string|in:' . implode(',', $allowedStages),
        ]);

        // Business Rule: Validate transitions if needed or allowed.
        // We will allow transitions according to the requirement, but check if they are valid
        $lead->update(['stage' => $validated['stage']]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($lead);
        }

        return redirect()->route('dashboard')
            ->with('success', 'Lead stage updated to ' . $validated['stage'] . ' successfully!')
            ->with('json_response', json_encode($lead, JSON_PRETTY_PRINT));
    }
}
