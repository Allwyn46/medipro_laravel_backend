# Batch & Expiry Tracked Inventory & Dispensary Module

* **Author:** allwyn46
* **Date:** 2026-12-04

## Overview

Add a dedicated **Inventory & Dispensary** module in the clinic sidebar supporting both **medicines** and **clinic consumables** (`gloves`, `syringes`, `anesthetics`, `dental supplies`), tracked by batch/lot number and expiry date with **FEFO (First-Expire-First-Out)** deduction, integer pack-to-base unit conversion, an append-only stock movement ledger, and a strict no-returns policy.

Staff issue items against existing patient records (`leads`) under two separate workflows:
1. **Patient Dispense (Billed):** Creates a dedicated dispensary receipt (`dispense_transactions` + `dispense_items` + `dispense_payments`) with **Paid**, **Partially Paid**, and **Pending** tracking and printable PDF receipts—without altering doctor consultation values on `leads.value`.
2. **Clinic Use / Internal Issue:** Deducts consumables or clinical supplies for in-room procedures against a patient, doctor, or treatment room at zero patient charge (`total_amount = 0`).

To enforce clinic supervision, two new user roles join `admin` and `doctor`:
- **`inventory_manager`:** Supervisor role managing item catalog, supplier batch restocks, damaged/expired write-offs, pre-handoff receipt voiding, and oversight of `inventory_staff` dispense logs.
- **`inventory_staff`:** Counter staff handling day-to-day patient dispensing, clinic-use issues, and batch/expiry lookup.
- **Doctors & Admins:** Doctors get read-only `Dispensary History` visibility on patient profile pages (`/leads/{id}`); Admins gain full inventory supervision plus a new **Inventory & Dispensary** report tab (with `.xlsx` and `.pdf` exports) inside `/reports`.

---

## Analysis

### 1. Access Control, PHI Isolation, and Role Boundaries
* **Closing Unprotected Clinical Routes:** Today, routes in `routes/web.php` inside `Route::middleware('auth')` (`/dashboard`, `/pipeline`, `/leads`, `/appointments`, `/api/patients`, `/api/leads*`) only enforce login, not role. Before introducing `inventory_manager` and `inventory_staff`, add `EnsureUserHasRole` middleware locking clinical CRM routes to `admin,doctor`, keeping `/reports*` and `/settings*` `admin`-only, and dedicating `/inventory*`, `/dispensary*`, and `/api/inventory*` to `admin,inventory_manager,inventory_staff`.
* **Minimal Patient Identity Lookup:** Inventory roles must search existing patient records to link a dispense, but should not read clinical notes, custom intake answers, X-rays/PDFs, or consultation prices. A dedicated `/api/inventory/patients/search` endpoint returns only `id`, `name`, `phone`, and `doctor`.
* **User Active Flag & Role Landing:** `User` currently has no `is_active` column, and `LoginController::login()` hardcodes redirecting every user to `route('dashboard')`. Adding `users.is_active` (`boolean`, default `true`) lets accounts be deactivated without deleting audit history, and role-aware login redirection sends inventory users directly to `/inventory` instead of `/dashboard`.

### 2. Integer Base Units, FEFO Batch Safety, and Concurrency
* **Integer Arithmetic Prevents Rounding Drift:** Suppliers ship in bulk packs (`boxes`, `strips`, `bottles`) while staff dispense individual base units (`tablets`, `vials`, `pieces`, `ml`). Each `inventory_items` record defines an integer `units_per_pack` (`>= 1`). Receiving `(packs * units_per_pack) + loose_units` converts immediately into integer base units (`qty_received_base`, `qty_remaining_base`), and UI screens display remaining stock back as `X packs + Y loose units`.
* **Auto-FEFO Preview with Atomic Database Guard:** Staff pick only an item and quantity at the counter; the UI previews the exact non-expired, non-quarantined batch split sorted by earliest `expiry_date` (`NULL` expiry sorted last for non-expiring consumables). On submit inside `DB::transaction()`, `InventoryFefoService` runs an atomic conditional decrement (`WHERE qty_remaining_base >= ?`) paired with SQLite `IMMEDIATE` / busy-timeout safety (noted in `config/database.php`) or MySQL `lockForUpdate()`, guaranteeing stock can never go negative under simultaneous checkouts.
* **Immutable Ledger (`stock_movements`):** Every intake, patient dispense, clinic use issue, damaged/expired write-off, and supervisor void reversal inserts a signed ledger row (`qty_delta_base`, `balance_after_base`, `performed_by`, `approved_by`). Model hooks block edits and deletions on `stock_movements`.

### 3. Strict No-Returns Rule vs. Clerical Mistakes & Spoilage
* **No Physical Patient Returns:** Once dispensed items leave the counter, they cannot return to sellable shelves.
* **Two Controlled Exceptions:**
  1. **Pre-Handoff Clerical Void:** If staff select the wrong patient or enter an incorrect quantity before handoff, `inventory_manager` or `admin` can void the receipt with a mandatory reason, appending a `void_reversal` entry back to the original batches and marking the transaction `voided` (mirroring `LeadDocumentController::void()`).
  2. **Write-Off / Waste:** Opened, dropped, spoiled, or expired stock is never put back into circulation; `inventory_manager` or `admin` logs a `write_off` (or batch `is_quarantined = true`) recording units lost and cost impact.

### 4. Separate Dispensary Ledger & Reports Integration
* **Independent Billing & Installment Payments:** `dispense_transactions` tracks `total_amount`, `paid_amount`, and `payment_status` (`Paid`, `Partially Paid`, `Pending`, or `Not Applicable` for clinic use), backed by `dispense_payments` for follow-up settlements and a printable DomPDF dispensary receipt (`/api/inventory/transactions/{id}/receipt.pdf`). Consultation revenue on `leads` remains isolated.
* **Reports Extension:** Adding `'inventory'` to `ReportFilterRequest::VALID_TABS`, `ClinicReportService`, `XlsxExportService`, `resources/views/reports/pdf.blade.php`, and `resources/js/pages/reports/index.tsx` brings stock valuation, low-stock and near-expiry alerts (`<= 30` / `<= 90` days), dispensary sales split by `Paid / Partially Paid / Pending`, clinic-use consumable costs, and staff movement logs into `/reports`.

---

## Goals vs. Non-Goals

* **In-Scope Goals:**
  * Add `inventory_manager` (supervisor) and `inventory_staff` roles plus `users.is_active` and role-based route protection (`EnsureUserHasRole`).
  * Track medicines and clinic consumables in integer base units across batches (`batch_number`, `expiry_date`, `unit_cost_base`, `is_quarantined`) with automatic FEFO deduction and expired-batch blocking.
  * Separate workflows for **Patient Dispense** (linked to `leads`, with separate Paid / Partially Paid / Pending receipts and DomPDF printouts) and **Clinic Use / Internal Issue** (zero patient charge).
  * Immutable `stock_movements` audit ledger supporting intake, dispense, clinic use, write-off, and supervisor-only pre-handoff clerical voiding (no patient returns).
  * Read-only **Dispensary History** tab on `resources/js/pages/leads/show.tsx` and an **Inventory & Dispensary** tab with `.xlsx` and `.pdf` export inside `/reports`.

* **Out-of-Scope Non-Goals:**
  * Physical returns of dispensed medication back into sellable stock.
  * Full hospital procurement suite (multi-warehouse transfers, automated vendor EDI purchase orders, or barcode hardware drivers).
  * Exposing patient clinical notes, diagnoses, or uploaded medical documents to inventory users.

---

## Alternatives Weighed

1. **Adding Dispensary Charges Into `leads.value`:** Rejected by author because mixing pharmacy sales into treatment/lead values distorts doctor consultation revenue and prevents independent dispensary receipts.
2. **Manual Batch Dropdown Selection at Checkout:** Rejected to prevent counter slowdowns and accidental dispensing of newer stock ahead of soon-to-expire lots; automatic FEFO with preview and server-side atomic locking avoids both errors.
3. **Allowing Direct Quantity Edits or Row Deletions:** Rejected because pharmacy/clinic stock requires an unbroken audit trail; all changes flow through append-only `stock_movements` rows (`intake`, `write_off`, `void_reversal`).

---

## Key Decisions & Staging for Next Steps

* **Open Details to Confirm Before Implementation Design (`/egm-draft`):**
  1. **Staff Account Creation Scope:** Confirm whether only `admin` creates/deactivates `inventory_manager` and `inventory_staff` accounts (e.g., via a unified **Settings -> Staff Accounts** page, while `inventory_manager` audits staff dispense logs), or whether `inventory_manager` can also create/deactivate `inventory_staff` accounts directly.
  2. **Inventory Manager Access to Reports:** Confirm whether `/reports` stays strictly `admin`-only (with operational dashboards/logs inside `/inventory` for `inventory_manager`) or whether `inventory_manager` should also access `/reports?tab=inventory`.
  3. **Clerical Void Time Window:** Confirm whether `inventory_manager` can void a mistaken `patient_dispense` at any time with a reason, or only on the same day / within a supervisor time window (after which only `admin` can void).
  4. **Doctor Visibility on `/leads/{id}`:** Confirm adding a read-only **Dispensary History** tab on patient profiles so doctors and admins see what medicines were issued to a patient without touching inventory screens.
* **Verification Note:** All 7 Goldfish lenses (`egm-design`, `egm-codebase-details`, `egm-zoom-out`, `egm-comprehension`, `egm-implementation-readiness`, `egm-structural`, `egm-inventive-catalyst`) were evaluated against the workspace files by `egm-synthesizer` directly (nested subagent spawning unavailable in this subagent runtime).
