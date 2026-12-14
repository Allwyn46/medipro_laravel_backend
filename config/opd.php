<?php

return [
    'free_followup_days' => (int) env('OPD_FREE_FOLLOWUP_DAYS', 7),
    'clinic_name' => env('CLINIC_NAME', env('APP_NAME', 'Smart Tech Medical')),
    'clinic_address' => env('CLINIC_ADDRESS', 'Outpatient Medical & Specialty Clinic'),
    'clinic_phone' => env('CLINIC_PHONE', ''),
    'clinic_gst' => env('CLINIC_GST', ''),
    'clinic_reg_no' => env('CLINIC_REG_NO', ''),
];
