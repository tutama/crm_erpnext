# Wind CRM - ERPNext Integration Prototype

A high-fidelity CRM-to-ERPNext integration prototype built on top of Laravel, designed to manage sales pipelines and synchronize signed contracts with sales invoices in a local ERPNext instance running on Docker.

This repository is organized into separate directories for the CRM and the ERPNext containers:
* **`crm/`**: The Laravel 11 application containing the CRM dashboard, controllers, models, and integration tests.
* **`erpnext/`**: The official `frappe_docker` repository for launching a local ERPNext container stack.

---

## 🚀 Key Features

* **Lead Pipeline Management:** Progress leads from `NEW` to `PAID` via the interactive visual dashboard.
* **Automatic ERPNext Sync:** Creating/signing a contract automatically ensures the Customer and Item exist in ERPNext, then creates a draft `Sales Invoice`.
* **Idempotency & Deduplication:** Avoids duplicate invoices by using a `processed_events` log to ignore duplicate webhook payloads.
* **Resiliency & Auto-Retry:** Handles offline ERPNext states gracefully by marking syncs as `FAILED`, providing a manual **Retry** button, and running a console reconciliation command (`php artisan crm:reconcile`).
* **Zero-Setup Interactive UI:** Visual dashboard rendered directly by Blade, Tailwind, and Alpine.js, allowing full pipeline simulations without requiring Node.js build processes.

---

## 🛠️ Technology Stack

* **Framework:** Laravel 11 (PHP 8.2+)
* **Database:** SQLite (Default, Zero-configuration)
* **Frontend:** Laravel Blade, Tailwind CSS (via CDN), Alpine.js (via CDN)
* **Testing:** PHPUnit (7 feature integration test cases passing)
* **Container:** Docker Compose + ERPNext / `frappe_docker`

---

## 📋 Prerequisites & Installation

### 1. Clone & Initialize the CRM Application

1. Open your terminal and navigate to the `crm` folder:
   ```bash
   cd crm
   ```
2. Install PHP dependencies:
   ```bash
   composer install
   ```
3. Copy the environment template:
   ```bash
   cp .env.example .env
   ```
4. Run migrations to initialize the SQLite database:
   ```bash
   php artisan migrate
   ```
5. Start the local server:
   ```bash
   php artisan serve
   ```
   The CRM Dashboard is now accessible at [http://127.0.0.1:8000/](http://127.0.0.1:8000/).

---

### 2. Set Up ERPNext Locally on Docker

We use the official `frappe_docker` template for quick demonstrations.

1. **Clone the ERPNext Docker repository:**
   If you don't have the `erpnext` directory, clone the official `frappe_docker` repository:
   ```bash
   git clone https://github.com/frappe/frappe_docker.git erpnext
   ```
2. **Start Docker:** Ensure Docker Desktop is running.
3. **Spin up the Stack:**
   Navigate to the `erpnext` folder and start the services:
   ```bash
   cd erpnext
   docker compose -f pwd.yml up -d
   ```
3. **Verify running containers:**
   Run `docker ps`. You should see MariaDB, Redis, and the backend/frontend containers active.
4. **Access ERPNext:**
   Open [http://localhost:8080/](http://localhost:8080/) in your browser.
   * **Username:** `Administrator`
   * **Password:** `admin`
5. **Generate API Credentials in ERPNext:**
   * Go to the search bar and type **User list**. Click on **Administrator**.
   * Scroll down to the **API Access** section.
   * Click **Generate Keys** (or **Generate API Secret**). Copy the **API Key** and the **API Secret**.

---

### 3. Configure the CRM Environment

Open the `.env` file in the `crm/` directory and configure:

```env
# Toggle between Simulated Mock Mode and Real ERPNext Mode
ERPNEXT_MOCK=false

# Connection parameters (Only required if ERPNEXT_MOCK is false)
ERPNEXT_URL=http://localhost:8080
ERPNEXT_API_KEY=your_copied_api_key
ERPNEXT_API_SECRET=your_copied_api_secret
ERPNEXT_COMPANY="Test Company" # Your local ERPNext company name (e.g. "Test Company")
ERPNEXT_BANK_ACCOUNT="2121.001 - Dp Penjualan - TC" # Asset/Receivable or Liability clearing account

# Xendit Configuration
XENDIT_SECRET_KEY=your_xendit_sandbox_secret_key # e.g. xnd_development_...
XENDIT_CALLBACK_TOKEN=xnd_callback_token_123 # Callback token configured in Xendit

# Queue Connection
QUEUE_CONNECTION=database
```

If `ERPNEXT_MOCK=true` or if connection details are empty, the CRM will run in **Simulated Mock Mode**, log the API payloads, and generate simulated invoice references (e.g. `MOCK-SINV-2026-xxxxx`).

---

### 4. Start the Queue Worker & Webhook Tunnel

Because the integration handles communication asynchronously via background jobs for resilience:

1. **Start the background queue worker** in the `crm` folder to process the synced items:
   ```bash
   php artisan queue:work
   ```
2. **Start the webhook expose tunnel** using ngrok to expose your local Laravel server to the internet:
   ```bash
   ngrok http 8000
   ```
   *Note:* After running this command, locate the `Forwarding` URL in the ngrok terminal output. It should look like `https://abcd-1234-5678.ngrok-free.dev`. Keep this terminal window open.
3. **Configure the Webhook in your Xendit Dashboard:**
   * Go to your Xendit Sandbox Dashboard -> **Settings > Webhooks**.
   * Under the **Invoices (Invoice Paid)** callback section, set the webhook URL by pasting your ngrok Forwarding URL and appending `/webhooks/xendit` at the end:
     `https://your-ngrok-domain.ngrok-free.dev/webhooks/xendit`
   * Under the **x-callback-token** section, set the token to match the value of `XENDIT_CALLBACK_TOKEN` defined in your local `.env` file (the default is `xnd_callback_token_123`).

---

## 🧪 Running Tests

A suite of 7 automated tests is included to verify lead pipeline updates, contract generation, invoice webhook triggers, webhook idempotency, and double-invoicing prevention.

To run the tests, navigate to the `crm` folder:
```bash
cd crm
php artisan test
```

---

## 🔗 Example API Requests & Webhooks

Below are example curl requests matching the required schema:

### 1. Create a Lead
```bash
curl -X POST http://127.0.0.1:8000/leads \
  -H "Content-Type: application/json" \
  -d '{
    "name": "John Tan",
    "email": "john@example.com",
    "phone": "+60123456789",
    "source": "website",
    "assigned_to": "salesperson_1"
  }'
```
**Response (201 Created):**
```json
{
  "id": "lead_xyz123",
  "name": "John Tan",
  "email": "john@example.com",
  "phone": "+60123456789",
  "source": "website",
  "assigned_to": "salesperson_1",
  "stage": "NEW",
  "created_at": "2026-06-15T08:00:00.000000Z",
  "updated_at": "2026-06-15T08:00:00.000000Z"
}
```

### 2. Update Sales Pipeline Stage
```bash
curl -X PATCH http://127.0.0.1:8000/leads/lead_xyz123/stage \
  -H "Content-Type: application/json" \
  -d '{
    "stage": "NEGOTIATION"
  }'
```

### 3. Create Contract (Linked to Lead)
```bash
curl -X POST http://127.0.0.1:8000/contracts \
  -H "Content-Type: application/json" \
  -d '{
    "lead_id": "lead_xyz123",
    "customer_name": "John Tan",
    "contract_title": "Service Package A",
    "amount": 50000,
    "currency": "MYR"
  }'
```

### 4. E-Signature Webhook (Generic External simulation)
> **Note:** This is a generic, provider-agnostic endpoint (`POST /webhooks/esignature`) designed to receive signing callbacks from external custom/third-party providers (e.g. PrivyID, DocuSign, HelloSign). In the visual prototype UI dashboard, contract execution is performed locally via the signature pad modal (which posts directly to `POST /contracts/{id}/sign` to trigger immediate Xendit creation and queue invoice synchronization).

```bash
curl -X POST http://127.0.0.1:8000/webhooks/esignature \
  -H "Content-Type: application/json" \
  -d '{
    "contract_id": "contract_abc123",
    "signature_status": "SIGNED",
    "provider_event_id": "esign_event_001"
  }'
```
**Response (200 OK):**
```json
{
  "message": "E-signature processed successfully.",
  "contract": {
    "id": "contract_abc123",
    "lead_id": "lead_xyz123",
    "customer_name": "John Tan",
    "contract_title": "Service Package A",
    "amount": 50000,
    "currency": "MYR",
    "status": "SIGNED",
    "invoice_status": "CREATED",
    "erpnext_invoice_id": "ACC-SINV-2026-00001",
    "payment_status": "UNPAID"
  }
}
```

### 5. Legacy Payment Webhook (Generic Simulation)
> **Note:** This is a legacy generic webhook endpoint (`POST /webhooks/payment`) for manually updating local contract states without triggering ERPNext auto-settling jobs.

```bash
curl -X POST http://127.0.0.1:8000/webhooks/payment \
  -H "Content-Type: application/json" \
  -d '{
    "contract_id": "contract_abc123",
    "payment_status": "PAID",
    "amount": 50000,
    "currency": "MYR",
    "provider_event_id": "payment_event_001"
  }'
```

### 6. Xendit Webhook (Active sandbox checkout callback)
> **Note:** This is the active webhook endpoint (`POST /webhooks/xendit`) integrated with the Xendit checkout flow. When a customer completes a Sandbox invoice payment, Xendit calls this endpoint with the correct `x-callback-token` header. The CRM marks the contract/lead as `PAID` and immediately dispatches `ProcessERPNextPaymentJob` to submit the invoice and post a matching `Payment Entry` on ERPNext to clear the balance.

To simulate Xendit's Invoice Paid event, call this endpoint (requires the configured callback token header):
```bash
curl -X POST http://127.0.0.1:8000/webhooks/xendit \
  -H "Content-Type: application/json" \
  -H "x-callback-token: xnd_callback_token_123" \
  -d '{
    "id": "6a31fa0491a293a99d8ec5af",
    "external_id": "contract_abc123",
    "status": "PAID",
    "amount": 50000,
    "paid_amount": 50000,
    "payment_id": "xend_event_001"
  }'
```

---

## 🛠️ Console Reconciliation Job

The background reconciliation job checks for missing invoices or payments and syncs them.
You can run it from the `crm` console:
```bash
php artisan crm:reconcile
```
Or trigger it directly in one click using the button at the bottom of the CRM Dashboard!

---

## ⚠️ Assumptions, Limitations & Trade-offs

1. **Draft Invoices & Submissions:** Invoices are synced in draft mode (`docstatus = 0`) initially. When payment is received, the system automatically submits the invoice (`docstatus = 1`) and registers a submitted `Payment Entry` in ERPNext to reconcile the balance. This requires valid accounting accounts (receivable/bank) configured in the `.env` settings.
2. **SQLite Database:** For simplicity in this local prototype, we use SQLite. A production environment would typically use PostgreSQL or MySQL.
3. **Queue System:** We have implemented a database-backed queue worker connection (`QUEUE_CONNECTION=database`) to process invoice syncing and payment entry postings asynchronously in the background. This ensures that the frontend API/webhooks respond instantly without waiting for ERPNext API network responses.

