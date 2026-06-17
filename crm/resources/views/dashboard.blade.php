<!DOCTYPE html>
<html lang="en" class="h-full bg-zinc-950 text-zinc-100">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Wind CRM & ERPNext Integration</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
        }
    </style>
</head>
<body class="h-full flex flex-col" x-data="{
    showLeadModal: false,
    showContractModal: false,
    selectedLeadId: '',
    selectedLeadName: '',
    showWebhookLogs: false,
    webhookLogText: '',
    showSignatureModal: false,
    selectedContractId: '',
    openSignatureModal(contractId) {
        this.selectedContractId = contractId;
        this.showSignatureModal = true;
        setTimeout(() => {
            if (typeof resizeCanvas === 'function') {
                resizeCanvas();
            }
        }, 100);
    },
    clearSignature() {
        if (typeof clearCanvas === 'function') {
            clearCanvas();
        }
    },
    submitSignature() {
        const contractId = this.selectedContractId;
        this.webhookLogText = 'Submitting E-Signature and generating Xendit invoice...\n';
        this.showSignatureModal = false;
        
        fetch(`/contracts/${contractId}/sign`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=\'csrf-token\']').getAttribute('content')
            }
        })
        .then(res => {
            return res.json().then(data => {
                if (!res.ok) {
                    throw new Error(data.error || data.message || 'Server error occurred');
                }
                return data;
            });
        })
        .then(data => {
            this.webhookLogText += 'Contract signed successfully! Background invoice generation queued.\n';
            this.webhookLogText += JSON.stringify(data, null, 2);
            this.showWebhookLogs = true;
            setTimeout(() => window.location.reload(), 1500);
        })
        .catch(err => {
            this.webhookLogText += 'Error: ' + err.message;
            this.showWebhookLogs = true;
        });
    },
    triggerEsignWebhook(contractId) {
        const eventId = 'esign_event_' + Math.random().toString(36).substring(2, 8);
        this.webhookLogText = 'Sending E-Signature Webhook...\nPOST /webhooks/esignature\n';
        fetch('/webhooks/esignature', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                contract_id: contractId,
                signature_status: 'SIGNED',
                provider_event_id: eventId
            })
        })
        .then(res => {
            return res.json().then(data => {
                if (!res.ok) {
                    throw new Error(data.error || data.message || 'Server error occurred');
                }
                return data;
            });
        })
        .then(data => {
            this.webhookLogText += JSON.stringify(data, null, 2);
            this.showWebhookLogs = true;
            setTimeout(() => window.location.reload(), 1500);
        })
        .catch(err => {
            this.webhookLogText += 'Error: ' + err.message;
            this.showWebhookLogs = true;
        });
    },
    triggerPaymentWebhook(contractId, amount, currency) {
        const eventId = 'pay_event_' + Math.random().toString(36).substring(2, 8);
        this.webhookLogText = 'Sending Payment Webhook...\nPOST /webhooks/payment\n';
        fetch('/webhooks/payment', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                contract_id: contractId,
                payment_status: 'PAID',
                amount: amount,
                currency: currency,
                provider_event_id: eventId
            })
        })
        .then(res => {
            return res.json().then(data => {
                if (!res.ok) {
                    throw new Error(data.error || data.message || 'Server error occurred');
                }
                return data;
            });
        })
        .then(data => {
            this.webhookLogText += JSON.stringify(data, null, 2);
            this.showWebhookLogs = true;
            setTimeout(() => window.location.reload(), 1500);
        })
        .catch(err => {
            this.webhookLogText += 'Error: ' + err.message;
            this.showWebhookLogs = true;
        });
    },
    triggerXenditWebhook(contractId, xenditInvoiceId, amount) {
        const eventId = 'xend_event_' + Math.random().toString(36).substring(2, 8);
        this.webhookLogText = 'Simulating Xendit Webhook callback...\nPOST /webhooks/xendit\n';
        fetch('/webhooks/xendit', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'x-callback-token': 'xnd_callback_token_123'
            },
            body: JSON.stringify({
                id: xenditInvoiceId,
                external_id: contractId,
                status: 'PAID',
                amount: amount,
                paid_amount: amount,
                payment_id: eventId
            })
        })
        .then(res => {
            return res.json().then(data => {
                if (!res.ok) {
                    throw new Error(data.error || data.message || 'Server error occurred');
                }
                return data;
            });
        })
        .then(data => {
            this.webhookLogText += JSON.stringify(data, null, 2);
            this.showWebhookLogs = true;
            setTimeout(() => window.location.reload(), 1500);
        })
        .catch(err => {
            this.webhookLogText += 'Error: ' + err.message;
            this.showWebhookLogs = true;
        });
    }
}">
    <!-- Top Navigation Bar -->
    <header class="border-b border-zinc-800/80 bg-zinc-900/60 backdrop-blur-md sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl bg-indigo-600 flex items-center justify-center shadow-lg shadow-indigo-500/20">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-wide bg-gradient-to-r from-zinc-100 to-zinc-400 bg-clip-text text-transparent">Wind CRM</h1>
                    <p class="text-xs text-zinc-500 font-medium">ERPNext Accounting Integration</p>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $connectionColor }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ str_contains($connectionStatus, 'Connected') ? 'bg-green-400' : (str_contains($connectionStatus, 'Mock') ? 'bg-yellow-400' : 'bg-red-400') }}"></span>
                    {{ $connectionStatus }}
                </span>
                @if($isMock)
                    <span class="text-xs bg-zinc-800 text-zinc-400 border border-zinc-700 px-2 py-0.5 rounded">MOCK DATA MODE</span>
                @endif
            </div>
        </div>
    </header>

    <!-- Main Workspace -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col gap-8">
        
        <!-- Alerts/Flashes -->
        @if(session('success'))
            <div class="bg-green-950/30 border border-green-800 text-green-400 px-4 py-3 rounded-xl text-sm mb-4">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="bg-red-950/30 border border-red-800 text-red-400 px-4 py-3 rounded-xl text-sm mb-4">
                {{ session('error') }}
            </div>
        @endif
        @if(session('json_response'))
            <div class="bg-zinc-900 border border-indigo-900/50 rounded-xl p-4 relative mb-4">
                <div class="flex justify-between items-center mb-2">
                    <span class="text-xs font-semibold text-indigo-400 uppercase tracking-wider">API Response (JSON)</span>
                    <button onclick="this.parentElement.parentElement.remove()" class="text-zinc-400 hover:text-white text-xs">× Close</button>
                </div>
                <pre class="text-xs font-mono text-zinc-300 overflow-x-auto max-h-48 whitespace-pre-wrap">{{ session('json_response') }}</pre>
            </div>
        @endif
        @if($errors->any())
            <div class="bg-red-950/30 border border-red-800 text-red-400 px-4 py-3 rounded-xl text-sm mb-4">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <!-- Webhook Debug Console Output -->
        <div x-show="showWebhookLogs" class="bg-zinc-900 border border-indigo-900/50 rounded-xl p-4 relative" style="display: none;">
            <div class="flex justify-between items-center mb-2">
                <span class="text-xs font-semibold text-indigo-400 uppercase tracking-wider">Webhook Simulation Response</span>
                <button @click="showWebhookLogs = false" class="text-zinc-400 hover:text-white text-xs">Close</button>
            </div>
            <pre class="text-xs font-mono text-zinc-300 overflow-x-auto max-h-48 whitespace-pre-wrap" x-text="webhookLogText"></pre>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            
            <!-- LEFT PANEL: LEADS PIPELINE (7 Cols) -->
            <section class="lg:col-span-7 flex flex-col gap-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-200">Leads Pipeline</h2>
                        <p class="text-sm text-zinc-500">Track contacts and progress them through sales stages.</p>
                    </div>
                    <button @click="showLeadModal = true" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-sm font-semibold transition shadow-lg shadow-indigo-600/10">
                        + Add Lead
                    </button>
                </div>

                <!-- Leads list -->
                <div class="flex flex-col gap-4">
                    @forelse($leads as $lead)
                        <div class="bg-zinc-900/40 border border-zinc-800/80 rounded-2xl p-5 hover:border-zinc-700/60 transition flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="flex flex-col gap-1.5">
                                <div class="flex items-center gap-3">
                                    <h3 class="font-semibold text-zinc-100">{{ $lead->name }}</h3>
                                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full 
                                        @if($lead->stage === 'NEW') bg-blue-950/40 text-blue-400 border border-blue-900/50
                                        @elseif($lead->stage === 'CONTACTED') bg-amber-950/40 text-amber-400 border border-amber-900/50
                                        @elseif($lead->stage === 'QUALIFIED') bg-purple-950/40 text-purple-400 border border-purple-900/50
                                        @elseif($lead->stage === 'NEGOTIATION') bg-indigo-950/40 text-indigo-400 border border-indigo-900/50
                                        @elseif($lead->stage === 'CONTRACT_CREATED') bg-orange-950/40 text-orange-400 border border-orange-900/50
                                        @elseif($lead->stage === 'SIGNED') bg-teal-950/40 text-teal-400 border border-teal-900/50
                                        @elseif($lead->stage === 'INVOICED') bg-pink-950/40 text-pink-400 border border-pink-900/50
                                        @elseif($lead->stage === 'PAID') bg-green-950/40 text-green-400 border border-green-900/50
                                        @endif">
                                        {{ $lead->stage }}
                                    </span>
                                </div>
                                <div class="text-xs text-zinc-400 flex flex-wrap gap-x-4 gap-y-1">
                                    <span>✉️ {{ $lead->email }}</span>
                                    @if($lead->phone)<span>📞 {{ $lead->phone }}</span>@endif
                                    @if($lead->assigned_to)<span>👤 Owner: {{ $lead->assigned_to }}</span>@endif
                                </div>
                            </div>
                            
                            <!-- Lead stage controls -->
                            <div class="flex items-center gap-2 self-end sm:self-center">
                                @if($lead->stage === 'NEGOTIATION')
                                    <button @click="selectedLeadId = '{{ $lead->id }}'; selectedLeadName = '{{ $lead->name }}'; showContractModal = true" 
                                            class="px-3 py-1.5 bg-zinc-800 hover:bg-zinc-700 border border-zinc-700 text-zinc-200 rounded-xl text-xs font-medium transition">
                                        📄 New Contract
                                    </button>
                                @endif
                                
                                <form action="/leads/{{ $lead->id }}/stage" method="POST" class="inline">
                                    @method('PATCH')
                                    @csrf
                                    <select name="stage" onchange="this.form.submit()" class="bg-zinc-950 border border-zinc-800 text-zinc-300 px-3 py-1.5 rounded-xl text-xs font-medium focus:outline-none focus:border-indigo-500 cursor-pointer">
                                        <option value="" disabled selected>Move Stage</option>
                                        <option value="NEW" {{ $lead->stage === 'NEW' ? 'disabled' : '' }}>NEW</option>
                                        <option value="CONTACTED" {{ $lead->stage === 'CONTACTED' ? 'disabled' : '' }}>CONTACTED</option>
                                        <option value="QUALIFIED" {{ $lead->stage === 'QUALIFIED' ? 'disabled' : '' }}>QUALIFIED</option>
                                        <option value="NEGOTIATION" {{ $lead->stage === 'NEGOTIATION' ? 'disabled' : '' }}>NEGOTIATION</option>
                                        <option value="CONTRACT_CREATED" {{ $lead->stage === 'CONTRACT_CREATED' ? 'disabled' : '' }}>CONTRACT_CREATED</option>
                                        <option value="SIGNED" {{ $lead->stage === 'SIGNED' ? 'disabled' : '' }}>SIGNED</option>
                                        <option value="INVOICED" {{ $lead->stage === 'INVOICED' ? 'disabled' : '' }}>INVOICED</option>
                                        <option value="PAID" {{ $lead->stage === 'PAID' ? 'disabled' : '' }}>PAID</option>
                                    </select>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="border border-dashed border-zinc-800 rounded-2xl p-8 text-center text-zinc-500">
                            No leads created yet. Click "+ Add Lead" to get started.
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- RIGHT PANEL: CONTRACTS & INVOICING (5 Cols) -->
            <section class="lg:col-span-5 flex flex-col gap-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-200">Contracts & Invoices</h2>
                        <p class="text-sm text-zinc-500">View signed agreements and ERPNext references.</p>
                    </div>
                </div>

                <div class="flex flex-col gap-4">
                    @forelse($contracts as $contract)
                        <div class="bg-zinc-900/40 border border-zinc-800/80 rounded-2xl p-5 flex flex-col gap-4 hover:border-zinc-700/60 transition">
                            
                            <!-- Header / Amount -->
                            <div class="flex justify-between items-start">
                                <div>
                                    <h4 class="font-bold text-zinc-100 text-sm sm:text-base">{{ $contract->contract_title }}</h4>
                                    <p class="text-xs text-zinc-400">Customer: {{ $contract->customer_name }}</p>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm font-bold text-indigo-400">{{ number_format($contract->amount, 2) }} {{ $contract->currency }}</div>
                                    <span class="text-[10px] text-zinc-500">ID: {{ $contract->id }}</span>
                                </div>
                            </div>

                            <!-- Badges Grid -->
                            <div class="grid grid-cols-3 gap-2 border-y border-zinc-800/80 py-3 my-1">
                                <div class="flex flex-col gap-1">
                                    <span class="text-[10px] text-zinc-500 font-semibold uppercase tracking-wider">Signature</span>
                                    <span class="text-xs font-semibold px-2 py-0.5 rounded text-center
                                        {{ $contract->status === 'SIGNED' ? 'bg-teal-950/40 text-teal-400 border border-teal-900/45' : 'bg-zinc-800 text-zinc-400 border border-zinc-700' }}">
                                        {{ $contract->status }}
                                    </span>
                                </div>
                                <div class="flex flex-col gap-1">
                                    <span class="text-[10px] text-zinc-500 font-semibold uppercase tracking-wider">ERPNext Invoice</span>
                                    <span class="text-xs font-semibold px-2 py-0.5 rounded text-center truncate
                                        {{ $contract->invoice_status === 'CREATED' ? 'bg-green-950/40 text-green-400 border border-green-900/45' : ($contract->invoice_status === 'FAILED' ? 'bg-red-950/40 text-red-400 border border-red-900/45' : 'bg-zinc-800 text-zinc-400 border border-zinc-700') }}">
                                        {{ $contract->invoice_status }}
                                    </span>
                                </div>
                                <div class="flex flex-col gap-1">
                                    <span class="text-[10px] text-zinc-500 font-semibold uppercase tracking-wider">Payment</span>
                                    <span class="text-xs font-semibold px-2 py-0.5 rounded text-center
                                        {{ $contract->payment_status === 'PAID' ? 'bg-green-950/40 text-green-400 border border-green-900/45' : 'bg-zinc-800 text-zinc-400 border border-zinc-700' }}">
                                        {{ $contract->payment_status }}
                                    </span>
                                </div>
                            </div>

                            @if($contract->erpnext_invoice_id)
                                <div class="flex justify-between items-center bg-zinc-950 border border-zinc-850 px-3 py-2 rounded-xl text-xs">
                                    <span class="text-zinc-500">ERPNext Invoice ID:</span>
                                    <span class="font-mono font-semibold text-zinc-200">{{ $contract->erpnext_invoice_id }}</span>
                                </div>
                            @endif

                            <!-- Contract Action Triggers -->
                            <div class="flex flex-wrap gap-2 justify-end">
                                <!-- Signature triggers -->
                                @if($contract->status === 'DRAFT')
                                    <!-- Option A: Draw Signature Pad -->
                                    <button @click="openSignatureModal('{{ $contract->id }}')"
                                            class="px-3 py-1.5 bg-teal-650 hover:bg-teal-600 text-white rounded-xl text-xs font-semibold transition">
                                        ✍️ Draw Signature
                                    </button>
                                @endif

                                <!-- Xendit payment checkout links -->
                                @if($contract->xendit_invoice_url && $contract->payment_status === 'UNPAID')
                                    <a href="{{ $contract->xendit_invoice_url }}" target="_blank"
                                       class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-semibold transition inline-flex items-center gap-1">
                                        💳 Pay Sandbox Xendit
                                    </a>
                                    <!-- Xendit Callback Simulator -->
                                    <button @click="triggerXenditWebhook('{{ $contract->id }}', '{{ $contract->xendit_invoice_id }}', {{ $contract->amount }})"
                                            class="px-3 py-1.5 bg-indigo-650 hover:bg-indigo-600 text-white rounded-xl text-xs font-semibold transition">
                                        💸 Sim Xendit Webhook
                                    </button>
                                @endif

                                <!-- Failed Retry -->
                                @if($contract->invoice_status === 'FAILED')
                                    <form action="/contracts/{{ $contract->id }}/retry-invoice" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-500 text-white rounded-xl text-xs font-semibold transition">
                                            🔄 Retry ERPNext Sync
                                         </button>
                                    </form>
                                @endif

                                <!-- Simulate Direct Payment Webhook -->
                                @if($contract->invoice_status === 'CREATED' && $contract->payment_status === 'UNPAID')
                                    <button @click="triggerPaymentWebhook('{{ $contract->id }}', {{ $contract->amount }}, '{{ $contract->currency }}')"
                                            class="px-3 py-1.5 bg-zinc-800 hover:bg-zinc-700 border border-zinc-700 text-zinc-300 rounded-xl text-xs font-semibold transition">
                                        💰 Sim Direct Pay
                                    </button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="border border-dashed border-zinc-800 rounded-2xl p-8 text-center text-zinc-500">
                            No contracts generated yet. Set a Lead to NEGOTIATION and click "New Contract".
                        </div>
                    @endforelse
                </div>
            </section>
        </div>
        
        <!-- Webhook and reconciliation tools footer -->
        <section class="border-t border-zinc-850 pt-8 mt-4 grid grid-cols-1 md:grid-cols-2 gap-8">
            <div class="bg-zinc-900/30 border border-zinc-850 p-6 rounded-2xl">
                <h3 class="font-semibold text-zinc-200 mb-2">CLI Reconciliation Runner</h3>
                <p class="text-xs text-zinc-500 mb-4">Run the artisan reconciliation job which syncs unpaid states with ERPNext invoices and auto-retries failed invoice synchronizations.</p>
                
                <form action="/reconcile" method="POST" class="flex flex-col gap-3">
                    @csrf
                    <div class="flex items-center gap-3">
                        <button type="submit" class="px-4 py-2 bg-zinc-800 hover:bg-zinc-700 text-zinc-200 border border-zinc-700 text-xs font-semibold rounded-xl transition">
                            Run php artisan crm:reconcile
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="bg-zinc-900/30 border border-zinc-850 p-6 rounded-2xl flex flex-col justify-between">
                <div>
                    <h3 class="font-semibold text-zinc-200 mb-2">Integration Configuration</h3>
                    <p class="text-xs text-zinc-500 mb-4">View your current integration environment configuration values. These are loaded from your `.env` file.</p>
                </div>
                <div class="grid grid-cols-2 gap-2 text-xs font-mono text-zinc-400">
                    <div>ERPNEXT_URL:</div>
                    <div class="text-zinc-200 truncate">{{ config('services.erpnext.url') ?: 'Not Configured' }}</div>
                    <div>ERPNEXT_MOCK:</div>
                    <div class="text-zinc-200">{{ config('services.erpnext.mock') ? 'True (Simulated)' : 'False (API Client)' }}</div>
                </div>
            </div>
        </section>
    </main>

    <!-- LEAD MODAL -->
    <div x-show="showLeadModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-zinc-950/80 backdrop-blur-sm" style="display: none;">
        <div class="bg-zinc-900 border border-zinc-800 rounded-2xl w-full max-w-md p-6" @click.away="showLeadModal = false">
            <h3 class="text-lg font-bold text-zinc-100 mb-4">Add New CRM Lead</h3>
            <form action="/leads" method="POST" class="flex flex-col gap-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Customer Name</label>
                    <input type="text" name="name" required placeholder="e.g. John Tan" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Email Address</label>
                    <input type="email" name="email" required placeholder="e.g. john@example.com" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Phone Number</label>
                    <input type="text" name="phone" placeholder="e.g. +60123456789" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Source</label>
                        <input type="text" name="source" value="website" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Assigned Salesperson</label>
                        <input type="text" name="assigned_to" value="salesperson_1" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                    </div>
                </div>
                <div class="flex justify-end gap-3 mt-4">
                    <button type="button" @click="showLeadModal = false" class="px-4 py-2 bg-zinc-800 hover:bg-zinc-750 text-zinc-300 rounded-xl text-sm font-semibold transition">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-sm font-semibold transition">Save Lead</button>
                </div>
            </form>
        </div>
    </div>

    <!-- CONTRACT MODAL -->
    <div x-show="showContractModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-zinc-950/80 backdrop-blur-sm" style="display: none;">
        <div class="bg-zinc-900 border border-zinc-800 rounded-2xl w-full max-w-md p-6" @click.away="showContractModal = false">
            <h3 class="text-lg font-bold text-zinc-100 mb-4">Create Service Contract</h3>
            <form action="/contracts" method="POST" class="flex flex-col gap-4">
                @csrf
                <input type="hidden" name="lead_id" :value="selectedLeadId">
                <div>
                    <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Customer Name (Pre-filled)</label>
                    <input type="text" name="customer_name" required readonly :value="selectedLeadName" class="w-full bg-zinc-950/50 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none text-zinc-500 cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Contract Title</label>
                    <input type="text" name="contract_title" required value="Service Package A" placeholder="e.g. Service Package A" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Contract Amount</label>
                        <input type="number" name="amount" required value="50000" placeholder="50000" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-zinc-400 uppercase tracking-wider mb-1">Currency</label>
                        <input type="text" name="currency" required value="IDR" class="w-full bg-zinc-950 border border-zinc-850 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-indigo-500 text-zinc-200">
                    </div>
                </div>
                <div class="flex justify-end gap-3 mt-4">
                    <button type="button" @click="showContractModal = false" class="px-4 py-2 bg-zinc-800 hover:bg-zinc-750 text-zinc-300 rounded-xl text-sm font-semibold transition">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-sm font-semibold transition">Create & Link Contract</button>
                </div>
            </form>
        </div>
    </div>

    <!-- SIGNATURE PAD MODAL -->
    <div x-show="showSignatureModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-zinc-950/80 backdrop-blur-sm" style="display: none;">
        <div class="bg-zinc-900 border border-zinc-800 rounded-2xl w-full max-w-md p-6" @click.away="showSignatureModal = false">
            <h3 class="text-lg font-bold text-zinc-100 mb-2">Draw Your Signature</h3>
            <p class="text-xs text-zinc-500 mb-4">Please draw your signature in the box below to sign the contract.</p>
            
            <div class="border border-zinc-850 rounded-xl bg-zinc-950 p-1 mb-4 overflow-hidden">
                <canvas id="signatureCanvas" class="w-full h-40 rounded-lg bg-zinc-950 cursor-crosshair" style="touch-action: none;"></canvas>
            </div>
            
            <div class="flex justify-between items-center gap-3">
                <button type="button" onclick="clearCanvas()" class="px-3 py-1.5 bg-zinc-800 hover:bg-zinc-750 text-zinc-400 rounded-xl text-xs font-semibold transition">Clear Canvas</button>
                <div class="flex gap-2">
                    <button type="button" @click="showSignatureModal = false" class="px-4 py-2 bg-zinc-800 hover:bg-zinc-750 text-zinc-300 rounded-xl text-sm font-semibold transition">Cancel</button>
                    <button type="button" @click="submitSignature()" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-sm font-semibold transition">Sign & Generate Invoice</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Canvas Signature Drawing Script -->
    <script>
        let canvas = document.getElementById('signatureCanvas');
        let ctx = canvas.getContext('2d');
        let drawing = false;

        function resizeCanvas() {
            let rect = canvas.getBoundingClientRect();
            canvas.width = rect.width;
            canvas.height = rect.height;
            ctx.strokeStyle = '#6366f1'; // Indigo color
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
        }

        // Mouse Listeners
        canvas.addEventListener('mousedown', startDrawing);
        canvas.addEventListener('mousemove', draw);
        canvas.addEventListener('mouseup', stopDrawing);
        canvas.addEventListener('mouseleave', stopDrawing);

        // Touch Listeners
        canvas.addEventListener('touchstart', (e) => {
            let touch = e.touches[0];
            let rect = canvas.getBoundingClientRect();
            ctx.beginPath();
            ctx.moveTo(touch.clientX - rect.left, touch.clientY - rect.top);
            drawing = true;
            e.preventDefault();
        });
        canvas.addEventListener('touchmove', (e) => {
            if (!drawing) return;
            let touch = e.touches[0];
            let rect = canvas.getBoundingClientRect();
            ctx.lineTo(touch.clientX - rect.left, touch.clientY - rect.top);
            ctx.stroke();
            e.preventDefault();
        });
        canvas.addEventListener('touchend', () => drawing = false);

        function startDrawing(e) {
            drawing = true;
            let rect = canvas.getBoundingClientRect();
            ctx.beginPath();
            ctx.moveTo(e.clientX - rect.left, e.clientY - rect.top);
        }

        function draw(e) {
            if (!drawing) return;
            let rect = canvas.getBoundingClientRect();
            ctx.lineTo(e.clientX - rect.left, e.clientY - rect.top);
            ctx.stroke();
        }

        function stopDrawing() {
            drawing = false;
        }

        function clearCanvas() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
    </script>
</body>
</html>
