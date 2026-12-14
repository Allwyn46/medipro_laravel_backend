# Patient-Centered OPD Platform & Role-Isolated Clinical Workflow

* **Author:** allwyn46
* **Date:** 2026-12-14

## Overview

Evolve the clinic CRM into a patient-centered outpatient (OPD) system while preserving existing appointment, dispensary, and reporting data:
1. **Patients & UHID Identity:** Evolve `Lead` records into `Patients` with permanent `UHID` IDs, phone-first duplicate lookup, demographic and treatment-consent fields, and doctor credentials (`qualification`, `registration_number`, `signature_path`).
2. **Fail-Closed Doctor Isolation & Dedicated Receptionist Role:** Enforce strict `doctor_id` isolation across every clinical listing so unlinked or unassigned leads never leak to doctors, and add a non-admin `receptionist` role covering arrival registration, tokens, triage vitals, fee collection, post-consultation Step 6 billing/follow-up booking, and PDF printing while blocking clinical write access and admin/inventory/report routes.
3. **Full-Bill Settlement (`Paid` / `Pending` Only):** Remove `Partially Paid` across consultation billing, dispensary receipts/settlements, Excel/PDF exports, and React forms, migrating existing partial rows cleanly.
4. **7-Step OPD Lifecycle, Dual PDFs & Follow-Up Cron:** Separate longitudinal patient identity (`leads`) from per-encounter visits (`opd_visits`, `opd_triage_vitals`, `opd_consultations`, `opd_investigations`, `opd_procedures`, `opd_prescription_items`, `opd_invoices`), produce separate DomPDF **Prescription Slip**, **Consultation Receipt**, and optional **Combined Visit Summary** documents, and register a scheduled Laravel cron command (`routes/console.php`) for `follow_up_date` reminders.

---

## Analysis

### 1. Codebase Gaps & Fail-Open Isolation Faults Found
* **Fail-Open Doctor Queries:** `LeadController::getLeads()` (`app/Http/Controllers/LeadController.php`), `DashboardController::index()` (`app/Http/Controllers/DashboardController.php`), `AppointmentController::registry()`, and `AppointmentController::patients()` (`app/Http/Controllers/AppointmentController.php`) guard filters with `if ($isDoctor && $user->doctor)`. When a `doctor` user has no linked `doctors` row, queries fall through unfiltered and return every clinic lead/appointment even though `LeadPolicy` and `AppointmentPolicy` block detail mutations with `403`. `DashboardController` and `AppointmentController::registry` also fall back to `orWhere('doctor', $name)`, creating cross-doctor leakage risk if names collide or change.
* **Email-Based Deduplication Collisions:** `AppointmentController::store()` deduplicates patients via `patientEmail` (`required`), which silently merges family members sharing an email and blocks walk-in patients who do not have an email address.
* **Missing Doctor Legal & Patient Demographic Fields:** `doctors` currently lacks `qualification`, `registration_number`, and `signature_path` needed for Indian prescription compliance, while `leads` requires `blood_group` and `service` but lacks `uhid`, `dob`/`gender`, `address`, `emergency_contact`, `abha_id`, and treatment consent tracking.
* **Deep `Partially Paid` Coupling:** `Partially Paid` spans `LeadController`, `DispensaryController`, `DispensaryBillingService`, `ReportFilterRequest`, `ClinicReportService`, `XlsxExportService`, `resources/views/reports/pdf.blade.php`, and React views (`leads/show.tsx`, `dispensary/index.tsx`, `patient-dispense-form.tsx`, `prescribed-dispense-dialog.tsx`, `doctor-revenue-report.tsx`). Removing it requires migrating existing database rows and updating `DispensaryBillingService::recordPayment` so `Pending` bills settle strictly in full.

### 2. Architectural Design & Contradiction Resolutions (TRIZ / Multi-Lens)
* **Separating Identity (`leads` / Patient) from Encounter (`opd_visits`):** Storing visit token, vitals, diagnosis, follow-up date, and per-visit charges directly on `leads` would overwrite earlier encounters and break free follow-up fee calculation. Keeping the underlying `leads` table as the evolved Patient master preserves existing foreign keys (`appointments`, `lead_activities`, `lead_documents`, `dispense_transactions`) while `opd_visits` captures each visit cleanly.
* **Phone-First Lookup Without Blocking Shared Household Numbers:** Normalize phone digits (`phone_normalized`) for fast search at registration, but do not place a database `UNIQUE` index on `phone`—display matching patients so reception can either select a returning patient by `UHID` or create a separate family member record under the same mobile number.
* **Receptionist Read-Safe Projection vs. Clinical Write Lock:** Instead of exposing doctor `private_notes` and clinical editors by giving `receptionist` full `/leads/{id}` mutation access, introduce action-scoped OPD endpoints (`OpdQueueController`, `OpdBillingController`) where `receptionist` manages registration, queue/tokens, vitals, payments, follow-up booking, and read/print PDFs while clinical diagnosis, history, prescriptions, and `private_notes` remain restricted to the assigned `doctor` (and `admin`).
* **Two-Stage Billing Without Re-Introducing `Partially Paid`:** Step 1 arrival consultation fee and Step 6 post-consultation procedures/tests cannot modify a single already-paid invoice without turning it into a partial payment. Issue independent phase-tagged `opd_invoices` (`consultation` vs. `post_consultation`), each strictly `Paid` or `Pending` (credit/corporate), so full-bill invariants hold cleanly.
* **Stocked vs. External Prescriptions:** Today `DispenseTransaction` requires an existing `inventory_items.id`. Recording prescriptions in `opd_prescription_items` with an optional `inventory_item_id` lets doctors include external drugs/syrups on the **Prescription Slip PDF** while automatically routing stocked medicines to the dispensary queue.
* **Idempotent Cron Reminder Outbox Without Live SMTP/WhatsApp:** Register a daily scheduled command (`opd:send-followup-reminders`) in `routes/console.php` with `->withoutOverlapping()`, backed by a `follow_up_reminders` table (`unique(opd_visit_id, follow_up_date, channel)`). Without external gateway keys wired yet, the command executes notification delivery through Laravel's configured mail driver (`log`/SMTP) plus a stubbed WhatsApp channel interface, recording status (`sent`, `logged`, `skipped`, `failed`) safely for Webuzo cron.

---

## Goals vs. Non-Goals

* **In-Scope Goals:**
  * Rename UI and domain terminology to **Patients** while upgrading `leads` with `uhid`, phone-first search, demographics (`dob`/`age`, `gender`, `address`, `emergency_contact`, optional `abha_id`), and `treatment_consent_at`.
  * Add `qualification`, `registration_number`, and `signature_path` to `doctors`.
  * Fix all fail-open doctor queries so unlinked doctor users see zero records and doctors never see unassigned or other doctors' patients/appointments.
  * Add `User::ROLE_RECEPTIONIST` (`receptionist`) with permissions for OPD registration, tokens, vitals, fee collection (`Paid`/`Pending`), Step 6 post-consultation billing/follow-up booking, and PDF printing, without clinical write permissions or access to `/reports`, `/settings/*`, `/inventory`, or `/dispensary`.
  * Remove `Partially Paid` everywhere (migrations, validation, reports, exports, dispensary, React UI).
  * Build the OPD visit lifecycle (`opd_visits`, `opd_triage_vitals` with BMI & red-flag alerts, `opd_consultations`, `opd_investigations`, `opd_procedures`, `opd_prescription_items`, `opd_invoices`), separate DomPDF **Prescription Slip PDF**, **Consultation Receipt PDF**, and optional **Combined Visit Summary PDF**, plus the `follow_up_date` cron reminder command.
* **Out-of-Scope Non-Goals:**
  * Configuring live SMTP, paid SMS, or WhatsApp Business API credentials/webhooks (only the cron command, outbox table, and channel interface are built now).
  * Live ABDM/ABHA external API verification, full external lab analyzer (HL7/LIS) integration, and QR verification public portal (unless kept purely as optional metadata/fields).

---

## Alternatives Weighed

* **Rename database table `leads` to `patients` vs. Evolve `leads` in place + rename UI/model domain:** Keeping the physical `leads` table name initially avoids risky multi-table foreign-key rewrites on live production data while exposing a `Patient` model/UI cleanly. *(Reversible via dedicated table rename migration if full schema cleanup is preferred before production cutover.)*
* **Store OPD vitals/diagnosis directly on `leads` vs. New `opd_visits` + child tables:** Rejected storing on `leads` because repeat visits, free follow-up fee windows, and per-visit tokens would overwrite historical records.
* **Add `Partially Paid` exceptions for Step 6 post-consultation procedures vs. Separate `consultation` and `post_consultation` invoices:** Rejected partial exceptions to enforce the user's strict `Paid` / `Pending` full-bill constraint across all clinic and pharmacy ledgers.
* **Browser `window.print()` HTML hacks vs. DomPDF templates:** Rejected browser print hacks in favor of authenticated `barryvdh/laravel-dompdf` routes so PDFs render consistently across devices and match existing dispensary and report exports.

---

## Key Decisions & Staging for Next Steps

All core decisions for `/egm-draft` are locked in:
1. **Full Payment on Dispense & Binary Billing (`Paid` / `Pending` Only):** Remove `Partially Paid` everywhere. When medicine is dispensed at `/dispensary`, the patient must pay the full bill (`Paid`, full amount collected at dispense). On consultation/OPD invoices, allow only `Paid` (100% upfront) or `Pending` (0% collected, e.g., approved credit/insurance settled in full later), and migrate any legacy `Partially Paid` records in `leads` and `dispense_transactions` cleanly.
2. **Doctor-Entered `follow_up_date` & Follow-Up Policy:** The doctor enters `follow_up_date` during consultation (Step 5), which directly drives both reception follow-up booking (Step 6) and the scheduled daily cron command (`opd:send-followup-reminders`). Free follow-up window stays configurable (`config/opd.php`, e.g., `7` days for same-doctor `follow_up` after a `Paid` visit), while `walk_in` / `appointment` is tracked as arrival channel alongside clinical visit type (`new` / `follow_up` / `emergency`).
3. **Receptionist Scope Confirmed:** `receptionist` handles registration (`UHID`, phone-first search, demographics, consent), queue/tokens, triage vitals + red-flag flags, fee collection (`consultation` and `post_consultation` invoices), Step 6 Prescription PDF printing/sending, investigation attachment uploads/views, and follow-up booking. `private_notes` and editing clinical history/diagnosis/prescriptions remain strictly locked to `doctor` and `admin`.
4. **Phased Execution Plan:**
   * **Phase 1:** Fail-closed doctor scoping fixes, `Partially Paid` removal & data migration, `receptionist` RBAC + sidebar/type updates.
   * **Phase 2:** Patient UHID + demographics/consent + phone-first deduplication + doctor credentials (`qualification`, `registration_number`, `signature_path`).
   * **Phase 3:** OPD queue/tokens, triage vitals + red flags, 1-screen doctor consultation (`follow_up_date` + Rx + ordered investigations/procedures), Step 6 post-consultation invoicing/investigation tracking, and DomPDF templates (Prescription Slip, Consultation Receipt, Combined Visit Summary).
   * **Phase 4:** Scheduled `opd:send-followup-reminders` Artisan command (`routes/console.php`) + `follow_up_reminders` log & reception due-today queue.
