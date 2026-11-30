<?php

namespace App\Http\Controllers\api;

use App\Enums\AdministrativeLeaveSubtype;
use App\Enums\ROLES;
use App\Http\Controllers\BaseController;
use App\Models\AdministrativeLeave;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdministrativeLeaveController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', $this->employeeExistsRule()],
            'leave_type' => ['nullable', Rule::in(AdministrativeLeaveSubtype::values())],
            'status' => ['nullable', Rule::in($this->availableStatuses())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $query = AdministrativeLeave::query()->with(['employee', 'creator']);

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (! empty($validated['leave_type'])) {
            $query->where('leave_type', $validated['leave_type']);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['from'])) {
            $query->whereDate('date_from', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('date_to', '<=', $validated['to']);
        }

        $records = $query->orderByDesc('date_from')->orderByDesc('id')->get()->map(
            fn (AdministrativeLeave $leave) => $this->formatLeave($leave)
        );

        return response()->json(['data' => $records], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', $this->employeeExistsRule()],
            'leave_type' => ['required', Rule::in(AdministrativeLeaveSubtype::values())],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['sometimes', Rule::in($this->availableStatuses())],
            'reason' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $leave = AdministrativeLeave::create([
            ...$validated,
            'created_by' => auth()->id(),
            'date_to' => $validated['date_to'] ?? $validated['date_from'],
            'status' => $validated['status'] ?? 'pending',
        ]);
        $leave->load(['employee', 'creator']);

        return response()->json([
            'message' => 'Congé administratif enregistré avec succès.',
            'data' => $this->formatLeave($leave),
        ], 201);
    }

    public function show(AdministrativeLeave $administrativeLeave): JsonResponse
    {
        $administrativeLeave->load(['employee', 'creator']);

        return response()->json([
            'data' => $this->formatLeave($administrativeLeave),
        ], 200);
    }

    public function update(Request $request, AdministrativeLeave $administrativeLeave): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['sometimes', 'integer', $this->employeeExistsRule()],
            'leave_type' => ['sometimes', Rule::in(AdministrativeLeaveSubtype::values())],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['sometimes', Rule::in($this->availableStatuses())],
            'reason' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (array_key_exists('date_from', $validated) && ! array_key_exists('date_to', $validated)) {
            $validated['date_to'] = $validated['date_from'];
        }

        $administrativeLeave->fill($validated);
        $administrativeLeave->save();
        $administrativeLeave->load(['employee', 'creator']);

        return response()->json([
            'message' => 'Congé administratif mis à jour avec succès.',
            'data' => $this->formatLeave($administrativeLeave),
        ], 200);
    }

    public function destroy(AdministrativeLeave $administrativeLeave): JsonResponse
    {
        $administrativeLeave->delete();

        return response()->json(null, 204);
    }

    protected function formatLeave(AdministrativeLeave $leave): array
    {
        $typeEnum = AdministrativeLeaveSubtype::tryFrom($leave->leave_type);

        return [
            'id' => $leave->id,
            'user_id' => $leave->user_id,
            'employee' => $leave->employee,
            'created_by' => $leave->created_by,
            'creator' => $leave->creator,
            'leave_type' => $leave->leave_type,
            'leave_type_label' => $typeEnum?->label() ?? $leave->leave_type,
            'date_from' => $leave->date_from?->format('Y-m-d'),
            'date_to' => $leave->date_to?->format('Y-m-d'),
            'status' => $leave->status,
            'reason' => $leave->reason,
            'note' => $leave->note,
            'created_at' => $leave->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $leave->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function availableStatuses(): array
    {
        return ['pending', 'approved', 'rejected', 'cancelled'];
    }

    protected function employeeExistsRule()
    {
        return Rule::exists('users', 'id')->where(function (Builder $query) {
            $query->where('role', ROLES::EMPLOYEE->value);
        });
    }
}
