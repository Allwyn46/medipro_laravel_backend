<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role
 * @property bool $is_active
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_DOCTOR = 'doctor';

    public const ROLE_RECEPTIONIST = 'receptionist';

    public const ROLE_INVENTORY_MANAGER = 'inventory_manager';

    public const ROLE_INVENTORY_STAFF = 'inventory_staff';

    /**
     * Default model attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => 'string',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Check if the authenticated user has administrative privileges.
     */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Check if the authenticated user is a clinical doctor.
     */
    public function isDoctor(): bool
    {
        return $this->role === self::ROLE_DOCTOR;
    }

    /**
     * Check if the authenticated user is a front-desk receptionist.
     */
    public function isReceptionist(): bool
    {
        return $this->role === self::ROLE_RECEPTIONIST;
    }

    /**
     * Resolve the doctor ID used for fail-closed scoping (-1 if unlinked doctor).
     */
    public function scopedDoctorId(): ?int
    {
        if (! $this->isDoctor()) {
            return null;
        }

        return $this->doctor?->id ?? -1;
    }

    /**
     * Check if the authenticated user is an inventory manager supervisor.
     */
    public function isInventoryManager(): bool
    {
        return $this->role === self::ROLE_INVENTORY_MANAGER;
    }

    /**
     * Check if the authenticated user is dispensary counter staff.
     */
    public function isInventoryStaff(): bool
    {
        return $this->role === self::ROLE_INVENTORY_STAFF;
    }

    /**
     * Check if the user belongs to an inventory/dispensary role.
     */
    public function isInventoryUser(): bool
    {
        return $this->isInventoryManager() || $this->isInventoryStaff();
    }

    /**
     * Check if the user can manage inventory catalog, batch intake, write-offs, and voids.
     */
    public function canSuperviseInventory(): bool
    {
        return $this->isAdmin() || $this->isInventoryManager();
    }

    /**
     * Check if the user has clinical CRM access (dashboard, patients, appointments).
     */
    public function isClinicalUser(): bool
    {
        return $this->isAdmin() || $this->isDoctor() || $this->isReceptionist();
    }

    /**
     * Resolve default post-login home route name based on role.
     */
    public function defaultHomeRouteName(): string
    {
        if ($this->isInventoryStaff()) {
            return 'dispensary.index';
        }

        if ($this->isInventoryManager()) {
            return 'inventory.index';
        }

        if ($this->isReceptionist()) {
            return 'opd.index';
        }

        return 'dashboard';
    }

    /**
     * Get the doctor profile associated with this user, if any.
     */
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }
}
