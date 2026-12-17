<?php

namespace App\Services;

use App\Models\TrainingContract;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TrainingContractCompletionService
{
    public function passedTrainingActionIds(TrainingContract $contract): Collection
    {
        $studentIds = $this->resolveStudentIds($contract);
        if ($studentIds->isEmpty()) {
            return collect();
        }

        return DB::table('tracings')
            ->join('courses', 'courses.id', '=', 'tracings.course_id')
            ->when($contract->main_company_id !== null, fn ($q) => $q->where('tracings.main_company_id', $contract->main_company_id))
            ->whereIn('tracings.student_id', $studentIds)
            ->whereRaw('LOWER(tracings.suitability) = ?', ['apto'])
            ->whereNotNull('courses.training_action_id')
            ->distinct()
            ->pluck('courses.training_action_id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    public function takenTrainingActionIds(TrainingContract $contract): Collection
    {
        $studentIds = $this->resolveStudentIds($contract);
        if ($studentIds->isEmpty()) {
            return collect();
        }

        $fromTracings = DB::table('tracings')
            ->join('courses', 'courses.id', '=', 'tracings.course_id')
            ->when($contract->main_company_id !== null, fn ($q) => $q->where('tracings.main_company_id', $contract->main_company_id))
            ->whereIn('tracings.student_id', $studentIds)
            ->whereNotNull('courses.training_action_id')
            ->distinct()
            ->pluck('courses.training_action_id');

        $fromRegistrations = DB::table('registrations')
            ->join('courses', 'courses.id', '=', 'registrations.course_id')
            ->when($contract->main_company_id !== null, fn ($q) => $q->where('registrations.main_company_id', $contract->main_company_id))
            ->whereIn('registrations.student_id', $studentIds)
            ->whereNotNull('courses.training_action_id')
            ->distinct()
            ->pluck('courses.training_action_id');

        $fromOtherContracts = DB::table('training_contract_elements')
            ->join('training_contracts', 'training_contracts.id', '=', 'training_contract_elements.training_contract_id')
            ->when($contract->main_company_id !== null, fn ($q) => $q->where('training_contracts.main_company_id', $contract->main_company_id))
            ->whereIn('training_contracts.student_id', $studentIds)
            ->where('training_contract_elements.training_contract_id', '!=', $contract->id)
            ->whereNotNull('training_contract_elements.training_action_id')
            ->distinct()
            ->pluck('training_contract_elements.training_action_id');

        return $fromTracings
            ->merge($fromRegistrations)
            ->merge($fromOtherContracts)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    public function assertTrainingActionCanBeAdded(TrainingContract $contract, int $trainingActionId): void
    {
        if ($this->passedTrainingActionIds($contract)->contains($trainingActionId)) {
            throw ValidationException::withMessages([
                'id' => 'Esta especialidad ya fue superada con resultado APTO por el alumno.',
            ]);
        }

        if ($this->takenTrainingActionIds($contract)->contains($trainingActionId)) {
            throw ValidationException::withMessages([
                'id' => 'Esta especialidad ya fue realizada o cursada anteriormente por el alumno.',
            ]);
        }
    }

    private function resolveStudentIds(TrainingContract $contract): Collection
    {
        if (!$contract->student_id) {
            return collect();
        }

        $studentId = (int) $contract->student_id;
        $dni = DB::table('students')
            ->where('id', $studentId)
            ->value('dni');

        $normalizedDni = is_string($dni) ? trim($dni) : '';
        if ($normalizedDni === '') {
            return collect([$studentId]);
        }

        $matchingIds = DB::table('students')
            ->when($contract->main_company_id !== null, fn ($q) => $q->where('main_company_id', $contract->main_company_id))
            ->whereRaw('TRIM(dni) = ?', [$normalizedDni])
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        return $matchingIds->push($studentId)->unique()->values();
    }
}
