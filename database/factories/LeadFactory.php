<?php

namespace Database\Factories;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<Lead>
     */
    protected $model = Lead::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $value = (float) fake()->randomElement([450, 1200, 1850, 2900, 3200, 4500, 6400]);
        $paymentStatus = fake()->randomElement(['Pending', 'Partially Paid', 'Paid']);
        $paidAmount = match ($paymentStatus) {
            'Paid' => $value,
            'Partially Paid' => round($value * 0.5, 2),
            default => 0.0,
        };

        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'age' => (string) fake()->numberBetween(18, 75),
            'blood_group' => fake()->randomElement(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']),
            'service' => fake()->randomElement([
                'Dental Implants',
                'Orthodontics & Aligners',
                'Cardiology Checkup',
                'Dermatology & Laser Therapy',
                'Cosmetic Veneers',
                'General Health Consultation',
            ]),
            'status' => fake()->randomElement([
                'New patients',
                'Contacted patients',
                'Consultation Scheduled',
                'Follow up patients',
                'Confirmed patients',
                'Reschedule',
            ]),
            'priority' => fake()->randomElement(['High', 'Medium', 'Low']),
            'value' => $value,
            'paid_amount' => $paidAmount,
            'payment_status' => $paymentStatus,
            'doctor' => fake()->randomElement([
                'Dr. Eddie Lake',
                'Dr. Jamik Tashpulatov',
                'Dr. Emily Whalen',
            ]),
            'source' => fake()->randomElement([
                'Website Form',
                'Google Ads',
                'Referral',
                'Direct Call',
                'Social Media',
            ]),
            'last_contact_date' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'notes' => fake()->sentence(),
            'created_at' => fake()->dateTimeBetween('-2 months', 'now'),
            'updated_at' => now(),
        ];
    }
}
