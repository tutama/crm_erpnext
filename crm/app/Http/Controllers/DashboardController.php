<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Lead;
use App\Services\ERPNextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class DashboardController extends Controller
{
    protected ERPNextService $erpnextService;

    public function __construct(ERPNextService $erpnextService)
    {
        $this->erpnextService = $erpnextService;
    }

    /**
     * Display the CRM dashboard.
     */
    public function index()
    {
        $leads = Lead::orderBy('created_at', 'desc')->get();
        $contracts = Contract::orderBy('created_at', 'desc')->get();

        $erpnextUrl = config('services.erpnext.url');
        $erpnextApiKey = config('services.erpnext.api_key');
        $erpnextApiSecret = config('services.erpnext.api_secret');

        $isMock = $this->erpnextService->isMock();

        // Check if ERPNext is actually reachable when not in mock mode
        $connectionStatus = 'Disconnected (Mock Mode)';
        $connectionColor = 'text-yellow-400 bg-yellow-950/30';

        if (!$isMock) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => "token {$erpnextApiKey}:{$erpnextApiSecret}"
                ])->timeout(3)->get("{$erpnextUrl}/api/method/frappe.auth.get_logged_user");

                if ($response->successful()) {
                    $connectionStatus = "Connected to ERPNext ({$response->json('message')})";
                    $connectionColor = 'text-green-400 bg-green-950/30';
                } else {
                    $connectionStatus = "Authentication Error (HTTP " . $response->status() . ")";
                    $connectionColor = 'text-red-400 bg-red-950/30';
                }
            } catch (\Exception $e) {
                $connectionStatus = "Unreachable: " . Str::limit($e->getMessage(), 40);
                $connectionColor = 'text-red-400 bg-red-950/30';
            }
        }

        return view('dashboard', compact('leads', 'contracts', 'connectionStatus', 'connectionColor', 'isMock'));
    }
}
