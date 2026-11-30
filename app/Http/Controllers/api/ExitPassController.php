<?php

namespace App\Http\Controllers\api;

use App\Enums\ROLES;
use App\Http\Controllers\BaseController;
use App\Models\ExitPass;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExitPassController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', $this->employeeExistsRule()],
            'status' => ['nullable', Rule::in($this->availableStatuses())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $query = ExitPass::query()->with(['employee', 'creator']);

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
            fn (ExitPass $exitPass) => $this->formatExitPass($exitPass)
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

        $exitPass = ExitPass::create([
            ...$validated,
            'created_by' => auth()->id(),
            'status' => $validated['status'] ?? 'pending',
        ]);
        $exitPass->load(['employee', 'creator']);

        return response()->json([
            'message' => 'Bon de sortie enregistré avec succès.',
            'data' => $this->formatExitPass($exitPass),
        ], 201);
    }

    public function show(ExitPass $exitPass): JsonResponse
    {
        $exitPass->load(['employee', 'creator']);

        return response()->json([
            'data' => $this->formatExitPass($exitPass),
        ], 200);
    }

    public function update(Request $request, ExitPass $exitPass): JsonResponse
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

        $exitPass->fill($validated);
        $exitPass->save();
        $exitPass->load(['employee', 'creator']);

        return response()->json([
            'message' => 'Bon de sortie mis à jour avec succès.',
            'data' => $this->formatExitPass($exitPass),
        ], 200);
    }

    public function destroy(ExitPass $exitPass): JsonResponse
    {
        $exitPass->delete();

        return response()->json(null, 204);
    }

    protected function formatExitPass(ExitPass $exitPass): array
    {
        return [
            'id' => $exitPass->id,
            'user_id' => $exitPass->user_id,
            'employee' => $exitPass->employee,
            'created_by' => $exitPass->created_by,
            'creator' => $exitPass->creator,
            'date' => $exitPass->date?->format('Y-m-d'),
            'start_time' => $exitPass->start_time,
            'end_time' => $exitPass->end_time,
            'status' => $exitPass->status,
            'reason' => $exitPass->reason,
            'note' => $exitPass->note,
            'created_at' => $exitPass->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $exitPass->updated_at?->format('Y-m-d H:i:s'),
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
