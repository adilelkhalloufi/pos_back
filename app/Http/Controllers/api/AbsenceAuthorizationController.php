<?php

namespace App\Http\Controllers\api;

use App\Enums\ROLES;
use App\Http\Controllers\BaseController;
use App\Models\AbsenceAuthorization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AbsenceAuthorizationController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', $this->employeeExistsRule()],
            'status' => ['nullable', Rule::in($this->availableStatuses())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $query = AbsenceAuthorization::query()->with(['employee', 'creator']);

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['from'])) {
            $query->whereDate('date', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('date', '<=', $validated['to']);
        }

        $records = $query->orderByDesc('date')->orderByDesc('id')->get()->map(
            fn (AbsenceAuthorization $authorization) => $this->formatAuthorization($authorization)
        );

        return response()->json(['data' => $records], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', $this->employeeExistsRule()],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'status' => ['sometimes', Rule::in($this->availableStatuses())],
            'reason' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $authorization = AbsenceAuthorization::create([
            ...$validated,
            'created_by' => auth()->id(),
            'status' => $validated['status'] ?? 'pending',
        ]);
        $authorization->load(['employee', 'creator']);

        return response()->json([
            'message' => 'Autorisation d\'absence enregistrée avec succès.',
            'data' => $this->formatAuthorization($authorization),
        ], 201);
    }

    public function show(AbsenceAuthorization $absenceAuthorization): JsonResponse
    {
        $absenceAuthorization->load(['employee', 'creator']);

        return response()->json([
            'data' => $this->formatAuthorization($absenceAuthorization),
        ], 200);
    }

    public function update(Request $request, AbsenceAuthorization $absenceAuthorization): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['sometimes', 'integer', $this->employeeExistsRule()],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'start_time' => ['sometimes', 'date_format:H:i'],
            'end_time' => ['sometimes', 'date_format:H:i', 'after:start_time'],
            'status' => ['sometimes', Rule::in($this->availableStatuses())],
            'reason' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $absenceAuthorization->fill($validated);
        $absenceAuthorization->save();
        $absenceAuthorization->load(['employee', 'creator']);

        return response()->json([
            'message' => 'Autorisation d\'absence mise à jour avec succès.',
            'data' => $this->formatAuthorization($absenceAuthorization),
        ], 200);
    }

    public function destroy(AbsenceAuthorization $absenceAuthorization): JsonResponse
    {
        $absenceAuthorization->delete();

        return response()->json(null, 204);
    }

    protected function formatAuthorization(AbsenceAuthorization $authorization): array
    {
        return [
            'id' => $authorization->id,
            'user_id' => $authorization->user_id,
            'employee' => $authorization->employee,
            'created_by' => $authorization->created_by,
            'creator' => $authorization->creator,
            'date' => $authorization->date?->format('Y-m-d'),
            'start_time' => $authorization->start_time,
            'end_time' => $authorization->end_time,
            'status' => $authorization->status,
            'reason' => $authorization->reason,
            'note' => $authorization->note,
            'created_at' => $authorization->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $authorization->updated_at?->format('Y-m-d H:i:s'),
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
