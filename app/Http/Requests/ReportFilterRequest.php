<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends FormRequest
{
    public const VALID_TABS = [
        'revenue',
        'appointments',
        'pipeline',
        'documents',
        'demographics',
        'activity',
        'inventory',
    ];

    public const VALID_PAYMENT_TABS = [
        'paid',
        'partially_paid',
        'pending',
        'lost',
    ];

    public const VALID_DOC_STATUSES = [
        'active',
        'voided',
        'all',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', Rule::in(self::VALID_TABS)],
            'payment_status' => ['nullable', 'string', Rule::in(self::VALID_PAYMENT_TABS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'doctor_id' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:255'],
            'doc_status' => ['nullable', 'string', Rule::in(self::VALID_DOC_STATUSES)],
        ];
    }

    /**
     * Return normalized filter array for ClinicReportService.
     *
     * @return array{
     *     tab: string,
     *     payment_status: string,
     *     from: string|null,
     *     to: string|null,
     *     doctor_id: string|null,
     *     department: string|null,
     *     doc_status: string
     * }
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'tab' => $validated['tab'] ?? 'revenue',
            'payment_status' => $validated['payment_status'] ?? 'paid',
            'from' => ! empty($validated['from']) ? $validated['from'] : null,
            'to' => ! empty($validated['to']) ? $validated['to'] : null,
            'doctor_id' => isset($validated['doctor_id']) && $validated['doctor_id'] !== '' && $validated['doctor_id'] !== 'all'
                ? (string) $validated['doctor_id']
                : null,
            'department' => isset($validated['department']) && $validated['department'] !== '' && $validated['department'] !== 'all'
                ? (string) $validated['department']
                : null,
            'doc_status' => $validated['doc_status'] ?? 'active',
        ];
    }
}
