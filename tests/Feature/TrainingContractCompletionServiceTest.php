<?php

namespace Tests\Feature;

use App\Models\TrainingContract;
use App\Services\TrainingContractCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TrainingContractCompletionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function testPassedAndTakenSpecialtiesAreDetectedAcrossContractsAndCourses(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            $studentId = DB::table('students')->insertGetId([
                'name' => 'Alumno',
                'surname' => 'Uno',
                'dni' => '12345678A',
                'company_id' => 20,
                'main_company_id' => null,
            ]);
            $sameDniStudentId = DB::table('students')->insertGetId([
                'name' => 'Alumno',
                'surname' => 'Uno Bis',
                'dni' => '12345678A',
                'company_id' => 21,
                'main_company_id' => null,
            ]);
            $otherStudentId = DB::table('students')->insertGetId([
                'name' => 'Alumno',
                'surname' => 'Otro',
                'dni' => '99999999Z',
                'company_id' => 20,
                'main_company_id' => null,
            ]);

            $current = $this->createContract($studentId);
            $otherContract = $this->createContract($studentId);

            // APTO in another unlinked contract
            $this->addResult($otherContract->id, $studentId, 7001, 'apto');
            // NO APTO in another contract
            $this->addResult($otherContract->id, $studentId, 7002, 'no_apto');
            // Standalone course in registration (same DNI, different student_id)
            $this->addRegistration($sameDniStudentId, 7003);
            // Element planned in another contract (without tracing/course yet)
            DB::table('training_contract_elements')->insert([
                'training_contract_id' => $otherContract->id,
                'training_action_id' => 7004,
                'main_company_id' => null,
            ]);
            // Another student's APTO must NOT block
            $this->addResult($otherContract->id, $otherStudentId, 7005, 'apto');
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $service = app(TrainingContractCompletionService::class);
        $passed = $service->passedTrainingActionIds($current)->all();
        $taken = $service->takenTrainingActionIds($current)->sort()->values()->all();

        $this->assertSame([7001], $passed);
        $this->assertSame([7001, 7002, 7003, 7004], $taken);
    }

    public function testPreviouslyTakenSpecialtyCannotBeAddedToContract(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            $studentId = DB::table('students')->insertGetId([
                'name' => 'Alumno',
                'surname' => 'Dos',
                'dni' => '87654321B',
                'company_id' => 20,
                'main_company_id' => null,
            ]);
            $current = $this->createContract($studentId);
            $previous = $this->createContract($studentId);
            $this->addResult($previous->id, $studentId, 7002, 'no_apto');
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->expectException(ValidationException::class);
        app(TrainingContractCompletionService::class)
            ->assertTrainingActionCanBeAdded($current, 7002);
    }

    private function createContract(
        int $studentId,
        ?int $rootId = null,
        ?int $previousId = null,
        int $sequence = 0
    ): TrainingContract {
        return TrainingContract::create([
            'company_id' => 20,
            'student_id' => $studentId,
            'beginning' => '2026-01-01',
            'end' => '2026-06-30',
            'beginning_formation' => '2026-01-01',
            'end_formation' => '2026-06-30',
            'original_training_contract_id' => $rootId,
            'previous_training_contract_id' => $previousId,
            'extension_sequence' => $sequence,
            'main_company_id' => null,
        ]);
    }

    private function addResult(int $contractId, int $studentId, int $trainingActionId, string $result): void
    {
        $courseId = DB::table('courses')->insertGetId([
            'name' => "Course {$trainingActionId}",
            'training_action_id' => $trainingActionId,
            'group' => 'TEST',
            'course_type_id' => 1,
            'nebrija' => 0,
            'outsourced' => 0,
            'main_company_id' => null,
        ]);
        $elementId = DB::table('training_contract_elements')->insertGetId([
            'training_contract_id' => $contractId,
            'training_action_id' => $trainingActionId,
            'course_id' => $courseId,
            'main_company_id' => null,
        ]);
        DB::table('tracings')->insert([
            'course_id' => $courseId,
            'company_id' => 20,
            'student_id' => $studentId,
            'training_contract_element_id' => $elementId,
            'suitability' => $result,
            'main_company_id' => null,
        ]);
    }

    private function addRegistration(int $studentId, int $trainingActionId): void
    {
        $courseId = DB::table('courses')->insertGetId([
            'name' => "Reg Course {$trainingActionId}",
            'training_action_id' => $trainingActionId,
            'group' => 'TEST',
            'course_type_id' => 1,
            'nebrija' => 0,
            'outsourced' => 0,
            'main_company_id' => null,
        ]);
        DB::table('registrations')->insert([
            'course_id' => $courseId,
            'company_id' => 20,
            'student_id' => $studentId,
            'main_company_id' => null,
        ]);
    }
}
