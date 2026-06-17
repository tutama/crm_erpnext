# Design Decisions: CRM + ERPNext Integration

This document outlines the architectural decisions, trade-offs, and state ownership models for the CRM-to-ERPNext integration prototype.

---

## 1. Architectural Choice: Custom CRM (Laravel) + ERPNext Backend

We chose a **hybrid architecture** consisting of a custom CRM backend (built with Laravel) and a local ERPNext instance functioning as the ERP/accounting backend.

### ERPNext/Frappe CRM vs. Custom CRM

| Dimension | ERPNext / Frappe CRM | Custom CRM (Laravel) |
| :--- | :--- | :--- |
| **Pros** | • Single technology stack (Python/Frappe).<br>• Out-of-the-box data synchronization. | • Complete control over UX/workflows.<br>• Isolated codebase and lightweight database.<br>• Vast ecosystem (routing, validation, testing). |
| **Cons** | • Heavy, monolithic codebase.<br>• Harder to customize/test for non-Frappe engineers. | • Requires explicit integration middleware.<br>• Duplicate entities (e.g. Customers) must be mapped. |

### Why We Chose This Approach & Ongoing Relevance

These decisions remain **fully relevant and have been heavily reinforced** by the latest Xendit payment integration and ERPNext service logic updates:

1. **Separation of Concerns:** 
   * *Relevance:* The CRM completely owns lead tracking, contract generation, signing (via signature pad), and checkout URL generation (via Xendit API). ERPNext remains the ledger system of record. 
   * *Recent Validation:* By isolating concerns, the sales representative can generate a real-time invoice and payment link from Xendit without ERPNext needing to know about the customer's payment options. Only when Xendit confirms payment does the integration layer submit the Sales Invoice and post the reconciled `Payment Entry` to ERPNext, keeping the accounting system free of unpaid draft noise.
2. **Developer Experience:** 
   * *Relevance:* Laravel's OOP structures, clean database migrations, and HTTP client wrappers allowed us to integrate Xendit API (`POST /v2/invoices`) and ERPNext REST resources rapidly. 
   * *Recent Validation:* Using Laravel's database queue (`QUEUE_CONNECTION=database`) allows for quick debugging of jobs directly in SQLite, while the Laravel mock testing suite verifies lead progression and idempotency checks reliably (all 8 feature integration tests pass instantly).
3. **Resiliency:** 
   * *Relevance:* Because ERPNext and Xendit are external systems, they are prone to network timeouts or downtime. 
   * *Recent Validation:* If ERPNext is unreachable or returns validation errors (e.g. missing `company` mappings), the CRM marks the sync status as `FAILED`. Sales representatives can still close deals, capture payments, and manually trigger a sync via the **"Retry ERPNext Sync"** button once ERPNext returns online. Additionally, running `php artisan crm:reconcile` will scan the database for failed syncs and reconcile them automatically.

---

## 2. State & Data Ownership Model

Defining which system owns each piece of data prevents conflict and establishes a single source of truth (SSOT).

```mermaid
graph TD
    subgraph CRM (Laravel)
        Lead[Lead Stage]
        Contract[Contract Status]
    end
    subgraph ERPNext
        Customer[Customer Record]
        Item[Service Item]
        Invoice[Sales Invoice]
    end
    subgraph Payment Gateway
        Payment[Payment Status]
    end
    
    Lead -->|Triggers| Contract
    Contract -->|Triggers Signature| Invoice
    Invoice -->|Sync Status| Contract
    Payment -->|Webhook| Contract
```

* **CRM-Owned State:**
  * **Lead Stage:** The lifecycle of a sales opportunity (`NEW`, `CONTACTED`, `QUALIFIED`, `NEGOTIATION`).
  * **Contract lifecycle:** Whether the contract is in `DRAFT` or `SIGNED` status.
  * **Salesperson Assignment:** Who owns the lead.
* **ERPNext-Owned State:**
  * **Accounting Records:** Ledger records, taxes, company accounts.
  * **Invoice Document:** The formal `Sales Invoice` document status (`Draft`, `Submitted`).
  * **ERPNext Invoice ID:** The authoritative sequence number (e.g., `ACC-SINV-2026-00001`).
* **Payment-Owned State:**
  * **Transaction Confirmation:** The payment gateway (Xendit Sandbox) owns the transaction state and details.
* **CRM Display State:**
  * **Contract Status & Invoice Sync Status:** Displayed to sales reps as simplified badges (`SIGNED`, `CREATED`/`FAILED`, `PAID`).

---

## 3. Integration & Webhook Flow

### Lead-to-Contract-to-Invoice Flow
1. **Negotiation:** The Lead progresses to `NEGOTIATION`.
2. **Generation:** A Contract is created linking to the Lead. The Lead stage automatically updates to `CONTRACT_CREATED`.
3. **Execution:** The Contract is signed. The Lead stage updates to `SIGNED`.
4. **ERPNext Synchronization:** The CRM makes API calls to ERPNext (asynchronously queued):
   - Ensure the `Customer` exists in ERPNext. If not, create one.
   - Ensure the non-stock service `Item` exists in ERPNext. If not, create one.
   - Create a draft `Sales Invoice`.
5. **Reference Storage:** The resulting invoice ID is saved to the contract, and the Lead stage updates to `INVOICED`.

### E-Signature & Payment Webhooks
* **E-Signature Webhook (`POST /webhooks/esignature`):** A **generic, provider-agnostic** endpoint. It does not target any specific commercial provider (e.g. DocuSign, PrivyID, HelloSign) out of the box. Instead, it is designed to receive standard webhook payloads (`contract_id`, `signature_status` = `SIGNED`, and `provider_event_id`) from any provider. 
  * *Note:* In the actual prototype UI, signing is initiated by the sales representative via an Alpine.js signature pad modal, which posts directly to `POST /contracts/{id}/sign`. This updates the database, generates the Xendit checkout invoice, and dispatches the background queue job.
* **Xendit Invoice Webhook (`POST /webhooks/xendit`):** The callback endpoint configured in Xendit settings to receive Sandbox Invoice Paid events. When Xendit sends a callback (verified using the `x-callback-token` header), the CRM marks the contract as `PAID` in the local database, transitions the lead stage to `PAID`, and dispatches the `ProcessERPNextPaymentJob` queue worker.
* **Legacy Payment Webhook (`POST /webhooks/payment`):** A generic payment webhook endpoint for manually simulating invoice settling from external custom payment forms.

### Asynchronous Background Jobs (Queues)
To ensure the UI remains responsive and external network latency doesn't block the request-response thread, we use Laravel's database-backed queue worker connection. The integration relies on two primary jobs:

#### 1. [SyncERPNextInvoiceJob](file:///Users/thesapaskautama/Documents/Work/cryocord/crm/app/Jobs/SyncERPNextInvoiceJob.php)
* **Trigger:** Dispatched immediately upon contract signing.
* **Responsibilities:**
  * Invokes the [ERPNextService](file:///Users/thesapaskautama/Documents/Work/cryocord/crm/app/Services/ERPNextService.php) wrapper's `createSalesInvoice` method.
  * **Encapsulated Check & Creation Logic:** The job itself does not contain the check logic. Instead, `ERPNextService@createSalesInvoice` internally calls:
    * `ensureCustomer`: Searches for the customer name in ERPNext; if not found, it creates a new Customer.
    * `ensureItem`: Searches for the service item code (based on `contract_title`, e.g. `Service Package A`); if not found, it creates a new non-stock service Item.
  * Creates a draft `Sales Invoice` (`docstatus = 0`) in ERPNext with the resolved Customer and Item.
  * Updates the contract record with the generated ERPNext Invoice ID and sets the `invoice_status` to `CREATED`.

#### 2. [ProcessERPNextPaymentJob](file:///Users/thesapaskautama/Documents/Work/cryocord/crm/app/Jobs/ProcessERPNextPaymentJob.php)
* **Trigger:** Dispatched upon receiving a successful Xendit sandbox payment webhook callback.
* **Responsibilities:**
  * Verifies the target Sales Invoice status in ERPNext.
  * If the invoice is still in Draft state (`docstatus = 0`), it submits the invoice (`docstatus = 1`).
  * Creates and auto-submits a `Payment Entry` (`docstatus = 1`) in ERPNext, linking it to the Sales Invoice to settle the outstanding balance and transition the ERPNext invoice state to **Paid**.

---

## 4. Failure Handling & Resiliency Strategy

Integrating with external ERP systems introduces network, validation, and concurrency failures. We handle these as follows:

1. **ERPNext Offline / API Errors:**
   * If ERPNext is unreachable or returns a `5xx` error, the CRM catches the exception.
   * The contract's `invoice_status` is marked as `FAILED`.
   * Sales reps see a **"Retry ERPNext Sync"** button in the UI, which calls `POST /contracts/:id/retry-invoice`.
   * A scheduled command `php artisan crm:reconcile` automatically scans and retries failed syncs.
2. **Duplicate/Idempotent Event Prevention:**
   * All webhook payloads require a unique `provider_event_id`.
   * We log these IDs in a `processed_events` table within a database transaction.
   * If the event ID already exists, the controller returns a `200 OK` with a `skipped` status, preventing duplicate contract signings or invoice creations.
3. **Double Invoicing Protection:**
   * Before invoking the ERPNext API, the CRM checks if the contract already has an `erpnext_invoice_id` or `invoice_status = CREATED`. If it does, it skips the API request entirely.

---

## 5. Phased Project Roadmap

If this were a production project, we would structure implementation phases as:

### Phase 1: Core Flow & Database Persistence (Done in Prototype)
* Establish Laravel backend, migrations, and model relations.
* Build the [ERPNextService](file:///Users/thesapaskautama/Documents/Work/cryocord/crm/app/Services/ERPNextService.php) wrapper.
* Implement lead creation, pipeline progression, contract signing, and webhook routing.

### Phase 2: Failure Resiliency & Testing (Done in Prototype)
* Implement idempotency checks via `processed_events`.
* Setup manual retry actions and command-line reconciliation.
* Add full feature tests covering duplicate webhook scenarios.

### Phase 3: Production Queues & Observability (Done in Prototype)
* Transited synchronous ERPNext API calls to database-backed background queues using Laravel Queue (`QUEUE_CONNECTION=database`).
* Implemented background jobs:
  * `SyncERPNextInvoiceJob` to create invoices.
  * `ProcessERPNextPaymentJob` to submit invoices and create/submit Payment Entries on payment confirmation.

### Phase 4: Production Gateway Sandbox Integrations (Done in Prototype)
* Integrated real Xendit Sandbox API (`POST https://api.xendit.co/v2/invoices`) during signature submission.
* Structured payment confirmation webhook handling via `POST /webhooks/xendit` with custom token checks.
* Enabled automated ERPNext Payment Entry posting when the Xendit invoice gets paid.

