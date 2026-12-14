<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StaffUserController extends Controller
{
    /**
     * Display the admin-only inventory & dispensary staff accounts management page.
     */
    public function index(): Response
    {
        $staffUsers = User::query()
            ->whereIn('role', [
                User::ROLE_ADMIN,
                User::ROLE_RECEPTIONIST,
                User::ROLE_INVENTORY_MANAGER,
                User::ROLE_INVENTORY_STAFF,
            ])
            ->orderBy('role')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']);

        return Inertia::render('settings/staff', [
            'staffUsers' => $staffUsers,
        ]);
    }

    /**
     * Create a new inventory manager or inventory staff login account.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', 'string', Rule::in([
                User::ROLE_RECEPTIONIST,
                User::ROLE_INVENTORY_MANAGER,
                User::ROLE_INVENTORY_STAFF,
            ])],
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Staff account created successfully.',
            'staffUser' => $user->only(['id', 'name', 'email', 'role', 'is_active', 'created_at']),
        ], 201);
    }

    /**
     * Update role, active status, or password for an inventory staff/manager account.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $target = User::findOrFail($id);

        if ($target->isAdmin() || $target->isDoctor()) {
            abort(403, 'Admin and doctor accounts cannot be modified from inventory staff settings.');
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', 'string', Rule::in([
                User::ROLE_RECEPTIONIST,
                User::ROLE_INVENTORY_MANAGER,
                User::ROLE_INVENTORY_STAFF,
            ])],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $updateData = [];
        if (! empty($validated['name'])) {
            $updateData['name'] = trim($validated['name']);
        }
        if (! empty($validated['role'])) {
            $updateData['role'] = $validated['role'];
        }
        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $updateData['is_active'] = (bool) $validated['is_active'];
        }
        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $target->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Staff account updated.',
            'staffUser' => $target->fresh()->only(['id', 'name', 'email', 'role', 'is_active', 'created_at']),
        ]);
    }
}
