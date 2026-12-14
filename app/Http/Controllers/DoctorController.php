<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class DoctorController extends Controller
{
    /**
     * Display the doctor management settings page (Admin only).
     */
    public function settings(): Response
    {
        return Inertia::render('settings/doctors', [
            'doctors' => Doctor::with('user')->orderBy('id')->get(),
        ]);
    }

    /**
     * Return active doctors for appointment booking and lead intake selectors.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'doctors' => Doctor::active()->get(['id', 'name', 'specialty', 'qualification', 'registration_number', 'consultation_fee', 'room']),
        ]);
    }

    /**
     * Store a newly created doctor and underlying user login.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email', 'unique:doctors,email'],
            'password' => ['required', 'string', 'min:6'],
            'specialty' => ['required', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'phone' => ['nullable', 'string', 'max:50'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'room' => ['nullable', 'string', 'max:50'],
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => trim(strtolower($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => 'doctor',
        ]);

        $doctor = Doctor::create([
            'user_id' => $user->id,
            'name' => trim($validated['name']),
            'email' => trim(strtolower($validated['email'])),
            'specialty' => trim($validated['specialty']),
            'qualification' => isset($validated['qualification']) ? trim($validated['qualification']) : null,
            'registration_number' => isset($validated['registration_number']) ? trim($validated['registration_number']) : null,
            'phone' => $validated['phone'] ?? null,
            'consultation_fee' => isset($validated['consultation_fee']) ? (float) $validated['consultation_fee'] : 1500.00,
            'room' => $validated['room'] ?? null,
            'is_active' => true,
        ]);

        if ($request->hasFile('signature')) {
            $file = $request->file('signature');
            $ext = $file->getClientOriginalExtension() ?: 'png';
            $path = $file->storeAs("doctors/{$doctor->id}", "signature.{$ext}", 'local');
            $doctor->update(['signature_path' => $path]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Doctor provisioned successfully.',
            'doctor' => $doctor->load('user'),
        ], 201);
    }

    /**
     * Update an existing doctor profile.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $doctor = Doctor::with('user')->findOrFail($id);

        $validated = $request->validate([
            'specialty' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'phone' => ['nullable', 'string', 'max:50'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0'],
            'room' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $updateData = [];
        if (isset($validated['specialty'])) {
            $updateData['specialty'] = $validated['specialty'];
        }
        if (array_key_exists('qualification', $validated)) {
            $updateData['qualification'] = $validated['qualification'] ? trim($validated['qualification']) : null;
        }
        if (array_key_exists('registration_number', $validated)) {
            $updateData['registration_number'] = $validated['registration_number'] ? trim($validated['registration_number']) : null;
        }
        if (isset($validated['phone'])) {
            $updateData['phone'] = $validated['phone'];
        }
        if (isset($validated['consultation_fee'])) {
            $updateData['consultation_fee'] = (float) $validated['consultation_fee'];
        }
        if (isset($validated['room'])) {
            $updateData['room'] = $validated['room'];
        }
        if (isset($validated['is_active'])) {
            $updateData['is_active'] = (bool) $validated['is_active'];
        }
        if ($request->hasFile('signature')) {
            if ($doctor->signature_path && Storage::disk('local')->exists($doctor->signature_path)) {
                Storage::disk('local')->delete($doctor->signature_path);
            }
            $file = $request->file('signature');
            $ext = $file->getClientOriginalExtension() ?: 'png';
            $updateData['signature_path'] = $file->storeAs("doctors/{$doctor->id}", "signature.{$ext}", 'local');
        }

        $doctor->update($updateData);

        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null && $doctor->user) {
            $doctor->user->update([
                'is_active' => (bool) $validated['is_active'],
            ]);
        }

        if (! empty($validated['password']) && $doctor->user) {
            $doctor->user->update([
                'password' => Hash::make($validated['password']),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Doctor profile updated.',
            'doctor' => $doctor->fresh(['user']),
        ]);
    }

    /**
     * Toggle doctor active status / deactivate doctor.
     */
    public function destroy(int $id): JsonResponse
    {
        $doctor = Doctor::with('user')->findOrFail($id);
        $doctor->update(['is_active' => false]);
        $doctor->user?->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Doctor deactivated successfully.',
        ]);
    }
}
