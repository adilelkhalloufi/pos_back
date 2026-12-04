<?php

namespace App\Http\Controllers\api;

use App\Enums\AttendanceCode;
use App\Enums\ROLES;
use App\Http\Controllers\BaseController;
use App\Models\AbsenceAuthorization;
use App\Models\AdministrativeLeave;
use App\Models\Attendance;
use App\Models\ExitPass;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceController extends BaseController
{
    public function checkIn(Request $request): JsonResponse
    {
        $this->normalizeAttendanceCode($request);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', $this->attendanceUserExistsRule()],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'attendance_code' => ['nullable', Rule::in(AttendanceCode::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $date = $validated['date'] ?? Carbon::now()->toDateString();

        $attendance = Attendance::firstOrNew([
            'user_id' => $validated['user_id'],
            'date' => $date,
        ]);

        if (! empty($attendance->check_in_at)) {
            return response()->json([
                'message' => 'L\'employé a déjà enregistré son entrée pour cette date.',
                'attendance' => $this->formatAttendance($attendance),
            ], 409);
        }

        $attendanceCode = $validated['attendance_code'] ?? $attendance->attendance_code ?? AttendanceCode::PRESENT->value;
        $attendanceCodeEnum = AttendanceCode::from($attendanceCode);

        $attendance->fill([
            'attendance_code' => $attendanceCode,
            'check_in_at' => now(),
            'is_present' => $attendanceCodeEnum->isPresentByDefault(),
            'status' => $attendanceCodeEnum->isPresentByDefault() ? 'present' : 'absent',
            'work_units' => $attendanceCodeEnum->defaultWorkUnits(),
            'note' => $validated['note'] ?? $attendance->note,
        ]);
        $attendance->save();

        return response()->json([
            'message' => 'Entrée enregistrée.',
            'attendance' => $this->formatAttendance($attendance),
        ], 200);
    }

    public function checkOut(Request $request): JsonResponse
    {
        $this->normalizeAttendanceCode($request);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', $this->attendanceUserExistsRule()],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'attendance_code' => ['nullable', Rule::in(AttendanceCode::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $date = $validated['date'] ?? Carbon::now()->toDateString();

        $attendance = Attendance::where('user_id', $validated['user_id'])
            ->where('date', $date)
            ->first();

        if (! $attendance) {
            return response()->json([
                'message' => 'Aucune présence trouvée pour cet employé pour cette date.',
            ], 404);
        }

        if (! empty($attendance->check_out_at)) {
            return response()->json([
                'message' => 'La sortie a déjà été enregistrée pour cette date.',
                'attendance' => $this->formatAttendance($attendance),
            ], 409);
        }

        $attendanceCode = $validated['attendance_code'] ?? $attendance->attendance_code ?? AttendanceCode::PRESENT->value;
        $attendanceCodeEnum = AttendanceCode::from($attendanceCode);

        $attendance->check_out_at = now();
        $attendance->attendance_code = $attendanceCode;
        $attendance->is_present = $attendanceCodeEnum->isPresentByDefault();
        $attendance->status = $attendanceCodeEnum->isPresentByDefault() ? 'present' : 'absent';
        $attendance->work_units = $attendanceCodeEnum->defaultWorkUnits();
        $attendance->note = $validated['note'] ?? $attendance->note;
        $attendance->save();

        return response()->json([
            'message' => 'Sortie enregistrée.',
            'attendance' => $this->formatAttendance($attendance),
        ], 200);
    }

    public function markAbsence(Request $request): JsonResponse
    {
        $this->normalizeAttendanceCode($request);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', $this->attendanceUserExistsRule()],
            'date' => ['required', 'date_format:Y-m-d'],
            'attendance_code' => ['nullable', Rule::in(AttendanceCode::values())],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $attendance = Attendance::firstOrNew([
            'user_id' => $validated['user_id'],
            'date' => $validated['date'],
        ]);

        $attendanceCode = $validated['attendance_code'] ?? AttendanceCode::UNPAID_ABSENCE->value;

        $attendance->fill([
            'attendance_code' => $attendanceCode,
            'check_in_at' => $attendance->check_in_at,
            'check_out_at' => $attendance->check_out_at,
            'is_present' => false,
            'status' => 'absent',
            'work_units' => 0,
            'note' => $validated['note'] ?? $attendance->note,
        ]);
        $attendance->save();

        return response()->json([
            'message' => 'Absence enregistrée.',
            'attendance' => $this->formatAttendance($attendance),
        ], 200);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', $this->attendanceUserExistsRule()],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $query = Attendance::query()->with('user');

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (! empty($validated['date'])) {
            $query->whereDate('date', $validated['date']);
        }

        if (! empty($validated['from'])) {
            $query->whereDate('date', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('date', '<=', $validated['to']);
        }

        $attendanceRecords = $query->orderBy('date', 'desc')->get();

        $attendances = $attendanceRecords
            ->map(fn(Attendance $attendance) => $this->formatAttendance($attendance))
            ->values();

        $supplementalRows = $this->buildSupplementalAttendanceRows($validated, $attendanceRecords);
        $mergedRows = $attendances
            ->concat($supplementalRows)
            ->sort(function (array $a, array $b) {
                $dateComparison = strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));
                if ($dateComparison !== 0) {
                    return $dateComparison;
                }

                $userComparison = ((int) ($a['user_id'] ?? 0)) <=> ((int) ($b['user_id'] ?? 0));
                if ($userComparison !== 0) {
                    return $userComparison;
                }

                return strcmp((string) ($a['attendance_code'] ?? ''), (string) ($b['attendance_code'] ?? ''));
            })
            ->values();

        return response()->json([
            'data' => $mergedRows,
        ], 200);
    }

    public function markDay(Request $request): JsonResponse
    {
        $this->normalizeAttendanceCode($request);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', $this->attendanceUserExistsRule()],
            'date' => ['required', 'date_format:Y-m-d'],
            'attendance_code' => ['required', Rule::in(AttendanceCode::values())],
            'is_present' => ['nullable', 'boolean'],
            'work_units' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'check_in_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
            'check_out_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $attendance = Attendance::firstOrNew([
            'user_id' => $validated['user_id'],
            'date' => $validated['date'],
        ]);

        $attendanceCodeEnum = AttendanceCode::from($validated['attendance_code']);
        $isPresent = array_key_exists('is_present', $validated)
            ? (bool) $validated['is_present']
            : $attendanceCodeEnum->isPresentByDefault();
        $workUnits = array_key_exists('work_units', $validated)
            ? (float) $validated['work_units']
            : $attendanceCodeEnum->defaultWorkUnits();

        $attendance->fill([
            'attendance_code' => $validated['attendance_code'],
            'is_present' => $isPresent,
            'status' => $isPresent ? 'present' : 'absent',
            'work_units' => $workUnits,
            'check_in_at' => $validated['check_in_at'] ?? null,
            'check_out_at' => $validated['check_out_at'] ?? null,
            'note' => $validated['note'] ?? $attendance->note,
        ]);

        $attendance->save();

        return response()->json([
            'message' => 'Journée de pointage enregistrée.',
            'attendance' => $this->formatAttendance($attendance),
        ], 200);
    }

    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', $this->attendanceUserExistsRule()],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = $validated['from'] ?? Carbon::now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? Carbon::now()->endOfMonth()->toDateString();
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->endOfDay();

        $query = Attendance::query()
            ->with('user')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        $attendances = $query->get();
        $supplementalUserNames = [];
        $supplementalByUser = [];
        $supplementalByCode = [];

        $administrativeLeavesQuery = AdministrativeLeave::query()
            ->with('employee:id,name')
            ->where('status', 'approved')
            ->whereDate('date_from', '<=', $to)
            ->whereDate('date_to', '>=', $from);

        if (! empty($validated['user_id'])) {
            $administrativeLeavesQuery->where('user_id', $validated['user_id']);
        }

        $administrativeLeaves = $administrativeLeavesQuery->get();

        foreach ($administrativeLeaves as $leave) {
            if (! $leave->date_from) {
                continue;
            }

            $leaveStart = Carbon::parse($leave->date_from)->startOfDay();
            $leaveEnd = Carbon::parse($leave->date_to ?? $leave->date_from)->endOfDay();
            $effectiveStart = $leaveStart->greaterThan($fromDate) ? $leaveStart : $fromDate;
            $effectiveEnd = $leaveEnd->lessThan($toDate) ? $leaveEnd : $toDate;

            if ($effectiveStart->greaterThan($effectiveEnd)) {
                continue;
            }

            $days = $effectiveStart->diffInDays($effectiveEnd) + 1;
            $userId = (int) $leave->user_id;

            $supplementalUserNames[$userId] = $leave->employee?->name ?? ($supplementalUserNames[$userId] ?? null);
            $supplementalByUser[$userId][AttendanceCode::ADMINISTRATIVE_LEAVE->value] = ($supplementalByUser[$userId][AttendanceCode::ADMINISTRATIVE_LEAVE->value] ?? 0) + $days;
            $supplementalByCode[AttendanceCode::ADMINISTRATIVE_LEAVE->value] = ($supplementalByCode[AttendanceCode::ADMINISTRATIVE_LEAVE->value] ?? 0) + $days;
        }

        $absenceAuthorizationsQuery = AbsenceAuthorization::query()
            ->with('employee:id,name')
            ->where('status', 'approved')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);

        if (! empty($validated['user_id'])) {
            $absenceAuthorizationsQuery->where('user_id', $validated['user_id']);
        }

        $absenceAuthorizations = $absenceAuthorizationsQuery->get();

        foreach ($absenceAuthorizations as $authorization) {
            $userId = (int) $authorization->user_id;

            $supplementalUserNames[$userId] = $authorization->employee?->name ?? ($supplementalUserNames[$userId] ?? null);
            $supplementalByUser[$userId][AttendanceCode::ABSENCE_AUTHORIZATION->value] = ($supplementalByUser[$userId][AttendanceCode::ABSENCE_AUTHORIZATION->value] ?? 0) + 1;
            $supplementalByCode[AttendanceCode::ABSENCE_AUTHORIZATION->value] = ($supplementalByCode[AttendanceCode::ABSENCE_AUTHORIZATION->value] ?? 0) + 1;
        }

        $exitPassesQuery = ExitPass::query()
            ->with('employee:id,name')
            ->where('status', 'approved')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);

        if (! empty($validated['user_id'])) {
            $exitPassesQuery->where('user_id', $validated['user_id']);
        }

        $exitPasses = $exitPassesQuery->get();

        foreach ($exitPasses as $exitPass) {
            $userId = (int) $exitPass->user_id;

            $supplementalUserNames[$userId] = $exitPass->employee?->name ?? ($supplementalUserNames[$userId] ?? null);
            $supplementalByUser[$userId][AttendanceCode::EXIT_PASS->value] = ($supplementalByUser[$userId][AttendanceCode::EXIT_PASS->value] ?? 0) + 1;
            $supplementalByCode[AttendanceCode::EXIT_PASS->value] = ($supplementalByCode[AttendanceCode::EXIT_PASS->value] ?? 0) + 1;
        }

        $totalsByCode = $attendances
            ->groupBy(fn(Attendance $attendance) => $attendance->attendance_code ?? AttendanceCode::UNPAID_ABSENCE->value)
            ->map(static fn($records) => $records->count())
            ->all();

        foreach ($supplementalByCode as $code => $count) {
            $totalsByCode[$code] = ($totalsByCode[$code] ?? 0) + $count;
        }

        ksort($totalsByCode);

        $perUser = $attendances
            ->groupBy('user_id')
            ->map(function ($records) {
                /** @var Attendance $first */
                $first = $records->first();

                return [
                    'user_id' => $first->user_id,
                    'employee_name' => $first->user?->name,
                    'present_days' => $records->where('is_present', true)->count(),
                    'absent_days' => $records->where('is_present', false)->count(),
                    'work_units_total' => (float) $records->sum('work_units'),
                    'codes' => $records
                        ->groupBy(fn(Attendance $attendance) => $attendance->attendance_code ?? AttendanceCode::UNPAID_ABSENCE->value)
                        ->map(static fn($items) => $items->count())
                        ->sortKeys()
                        ->all(),
                ];
            });

        foreach ($supplementalByUser as $userId => $codes) {
            if (! $perUser->has($userId)) {
                $perUser->put($userId, [
                    'user_id' => $userId,
                    'employee_name' => $supplementalUserNames[$userId] ?? null,
                    'present_days' => 0,
                    'absent_days' => 0,
                    'work_units_total' => 0.0,
                    'codes' => [],
                ]);
            }

            $row = $perUser->get($userId);
            $mergedCodes = $row['codes'];

            foreach ($codes as $code => $count) {
                $mergedCodes[$code] = ($mergedCodes[$code] ?? 0) + $count;
            }

            ksort($mergedCodes);
            $row['codes'] = $mergedCodes;
            $perUser->put($userId, $row);
        }

        $perUser = $perUser->values();

        return response()->json([
            'period' => [
                'from' => $from,
                'to' => $to,
            ],
            'totals' => [
                'present_days' => $attendances->where('is_present', true)->count(),
                'absent_days' => $attendances->where('is_present', false)->count(),
                'work_units_total' => (float) $attendances->sum('work_units'),
                'codes' => $totalsByCode,
            ],
            'users' => $perUser,
        ], 200);
    }

    protected function formatAttendance(Attendance $attendance): array
    {
        $attendanceCode = $attendance->attendance_code
            ?? ($attendance->is_present ? AttendanceCode::PRESENT->value : AttendanceCode::UNPAID_ABSENCE->value);
        $attendanceCodeEnum = AttendanceCode::tryFrom(strtoupper($attendanceCode));

        $status = $attendance->status ?? (
            ! empty($attendance->check_in_at) ? 'present' : 'absent'
        );

        return [
            'id' => $attendance->id,
            'user_id' => $attendance->user_id,
            'employee' => $attendance->user,
            'date' => $attendance->date?->format('Y-m-d'),
            'is_present' => (bool) ($attendance->is_present ?? ! empty($attendance->check_in_at)),
            'status' => $status,
            'attendance_code' => $attendanceCode,
            'attendance_code_label' => $attendanceCodeEnum?->label() ?? $attendanceCode,
            'work_units' => (float) ($attendance->work_units ?? 0),
            'heure_entree' => $attendance->check_in_at?->format('H:i:s'),
            'heure_sortie' => $attendance->check_out_at?->format('H:i:s'),
            'check_in_at' => $attendance->check_in_at?->format('Y-m-d H:i:s'),
            'check_out_at' => $attendance->check_out_at?->format('Y-m-d H:i:s'),
            'note' => $attendance->note,
        ];
    }

    protected function normalizeAttendanceCode(Request $request): void
    {
        if (! $request->filled('attendance_code')) {
            return;
        }

        $request->merge([
            'attendance_code' => strtoupper((string) $request->input('attendance_code')),
        ]);
    }

    protected function attendanceUserExistsRule()
    {
        return Rule::exists('users', 'id')->where(function (Builder $query) {
            $query->whereIn('role', [
                ROLES::EMPLOYEE->value
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function buildSupplementalAttendanceRows(array $filters, $attendanceRecords)
    {
        $existingKeys = [];

        foreach ($attendanceRecords as $attendance) {
            /** @var Attendance $attendance */
            $date = $attendance->date?->format('Y-m-d');
            if ($date === null) {
                continue;
            }

            $code = $attendance->attendance_code
                ?? ($attendance->is_present ? AttendanceCode::PRESENT->value : AttendanceCode::UNPAID_ABSENCE->value);
            $existingKeys[$this->buildAttendanceKey((int) $attendance->user_id, $date, $code)] = true;
        }

        $rows = collect();
        $range = $this->resolveAttendanceDateRange($filters);

        $administrativeLeavesQuery = AdministrativeLeave::query()
            ->with('employee:id,name')
            ->where('status', 'approved');

        if (! empty($filters['user_id'])) {
            $administrativeLeavesQuery->where('user_id', $filters['user_id']);
        }

        if ($range['from'] !== null) {
            $administrativeLeavesQuery->whereDate('date_to', '>=', $range['from']->toDateString());
        }

        if ($range['to'] !== null) {
            $administrativeLeavesQuery->whereDate('date_from', '<=', $range['to']->toDateString());
        }

        $administrativeLeaves = $administrativeLeavesQuery->get();

        foreach ($administrativeLeaves as $leave) {
            $start = Carbon::parse($leave->date_from)->startOfDay();
            $end = Carbon::parse($leave->date_to ?? $leave->date_from)->startOfDay();

            if ($range['from'] !== null && $range['from']->greaterThan($start)) {
                $start = $range['from']->copy()->startOfDay();
            }

            if ($range['to'] !== null && $range['to']->lessThan($end)) {
                $end = $range['to']->copy()->startOfDay();
            }

            if ($start->greaterThan($end)) {
                continue;
            }

            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $date = $day->toDateString();
                $key = $this->buildAttendanceKey((int) $leave->user_id, $date, AttendanceCode::ADMINISTRATIVE_LEAVE->value);
                if (isset($existingKeys[$key])) {
                    continue;
                }

                $rows->push($this->formatSupplementalAttendance(
                    (int) $leave->user_id,
                    $date,
                    AttendanceCode::ADMINISTRATIVE_LEAVE->value,
                    $leave->employee,
                    $this->buildSupplementalNote($leave->reason, $leave->note),
                    'administrative_leave',
                    (int) $leave->id
                ));
                $existingKeys[$key] = true;
            }
        }

        $absenceAuthorizationsQuery = AbsenceAuthorization::query()
            ->with('employee:id,name')
            ->where('status', 'approved');

        if (! empty($filters['user_id'])) {
            $absenceAuthorizationsQuery->where('user_id', $filters['user_id']);
        }

        if ($range['from'] !== null) {
            $absenceAuthorizationsQuery->whereDate('date', '>=', $range['from']->toDateString());
        }

        if ($range['to'] !== null) {
            $absenceAuthorizationsQuery->whereDate('date', '<=', $range['to']->toDateString());
        }

        $absenceAuthorizations = $absenceAuthorizationsQuery->get();

        foreach ($absenceAuthorizations as $authorization) {
            $date = $authorization->date?->toDateString();
            if ($date === null) {
                continue;
            }

            $key = $this->buildAttendanceKey((int) $authorization->user_id, $date, AttendanceCode::ABSENCE_AUTHORIZATION->value);
            if (isset($existingKeys[$key])) {
                continue;
            }

            $rows->push($this->formatSupplementalAttendance(
                (int) $authorization->user_id,
                $date,
                AttendanceCode::ABSENCE_AUTHORIZATION->value,
                $authorization->employee,
                $this->buildSupplementalNote($authorization->reason, $authorization->note),
                'absence_authorization',
                (int) $authorization->id
            ));
            $existingKeys[$key] = true;
        }

        $exitPassesQuery = ExitPass::query()
            ->with('employee:id,name')
            ->where('status', 'approved');

        if (! empty($filters['user_id'])) {
            $exitPassesQuery->where('user_id', $filters['user_id']);
        }

        if ($range['from'] !== null) {
            $exitPassesQuery->whereDate('date', '>=', $range['from']->toDateString());
        }

        if ($range['to'] !== null) {
            $exitPassesQuery->whereDate('date', '<=', $range['to']->toDateString());
        }

        $exitPasses = $exitPassesQuery->get();

        foreach ($exitPasses as $exitPass) {
            $date = $exitPass->date?->toDateString();
            if ($date === null) {
                continue;
            }

            $key = $this->buildAttendanceKey((int) $exitPass->user_id, $date, AttendanceCode::EXIT_PASS->value);
            if (isset($existingKeys[$key])) {
                continue;
            }

            $rows->push($this->formatSupplementalAttendance(
                (int) $exitPass->user_id,
                $date,
                AttendanceCode::EXIT_PASS->value,
                $exitPass->employee,
                $this->buildSupplementalNote($exitPass->reason, $exitPass->note),
                'exit_pass',
                (int) $exitPass->id
            ));
            $existingKeys[$key] = true;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from: ?Carbon, to: ?Carbon}
     */
    protected function resolveAttendanceDateRange(array $filters): array
    {
        if (! empty($filters['date'])) {
            $date = Carbon::parse((string) $filters['date'])->startOfDay();

            return ['from' => $date, 'to' => $date->copy()];
        }

        return [
            'from' => ! empty($filters['from']) ? Carbon::parse((string) $filters['from'])->startOfDay() : null,
            'to' => ! empty($filters['to']) ? Carbon::parse((string) $filters['to'])->startOfDay() : null,
        ];
    }

    protected function buildAttendanceKey(int $userId, string $date, string $code): string
    {
        return implode('|', [$userId, $date, strtoupper($code)]);
    }

    protected function buildSupplementalNote(?string $reason, ?string $note): ?string
    {
        $reason = trim((string) $reason);
        $note = trim((string) $note);

        if ($reason === '' && $note === '') {
            return null;
        }

        if ($reason === '') {
            return $note;
        }

        if ($note === '') {
            return $reason;
        }

        return $reason.' | '.$note;
    }

    protected function formatSupplementalAttendance(
        int $userId,
        string $date,
        string $attendanceCode,
        $employee,
        ?string $note,
        string $sourceType,
        int $sourceId
    ): array {
        $attendance = new Attendance([
            'user_id' => $userId,
            'date' => $date,
            'attendance_code' => $attendanceCode,
            'is_present' => false,
            'status' => 'absent',
            'work_units' => 0,
            'note' => $note,
        ]);
        $attendance->setRelation('user', $employee);

        $formatted = $this->formatAttendance($attendance);
        $formatted['source_type'] = $sourceType;
        $formatted['source_id'] = $sourceId;
        $formatted['source_reason'] = $note;

        return $formatted;
    }
}
