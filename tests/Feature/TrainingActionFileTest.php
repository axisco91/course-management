<?php

namespace Tests\Feature;

use App\Models\TrainingAction;
use App\Models\TrainingActionFile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainingActionFileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedBigInteger('main_company_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        foreach (['action_types', 'modalities', 'tutorings', 'training_action_groups', 'training_action_levels'] as $lookupTable) {
            Schema::create($lookupTable, function (Blueprint $table) {
                $table->id();
                $table->string('name');
            });
        }

        Schema::create('training_actions', function (Blueprint $table) {
            $table->id();
            $table->string('formative_action')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('action_type_id')->nullable();
            $table->unsignedBigInteger('modality_id')->nullable();
            $table->unsignedBigInteger('tutoring_id')->nullable();
            $table->unsignedBigInteger('training_action_group_id')->nullable();
            $table->unsignedBigInteger('training_action_level_id')->nullable();
            $table->unsignedBigInteger('main_company_id')->nullable();
        });

        Schema::create('training_action_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_action_id')->constrained('training_actions')->onDelete('cascade');
            $table->string('name');
            $table->string('original_filename');
            $table->string('file_path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedBigInteger('main_company_id')->nullable();
            $table->timestamps();
        });
    }

    private function createAuthenticatedUser(?int $mainCompanyId = 1): User
    {
        $user = User::factory()->create([
            'main_company_id' => $mainCompanyId,
        ]);

        Sanctum::actingAs($user);

        return $user;
    }

    private function createTrainingAction(?int $mainCompanyId = 1): TrainingAction
    {
        $actionTypeId = DB::table('action_types')->insertGetId(['name' => 'Propia']);
        $modalityId = DB::table('modalities')->insertGetId(['name' => 'Teleformación']);
        $tutoringId = DB::table('tutorings')->insertGetId(['name' => 'Interna']);
        $groupId = DB::table('training_action_groups')->insertGetId(['name' => 'Grupo 1']);
        $levelId = DB::table('training_action_levels')->insertGetId(['name' => 'Básico']);

        return TrainingAction::create([
            'formative_action' => '001',
            'name' => 'Acción de prueba',
            'action_type_id' => $actionTypeId,
            'modality_id' => $modalityId,
            'tutoring_id' => $tutoringId,
            'training_action_group_id' => $groupId,
            'training_action_level_id' => $levelId,
            'main_company_id' => $mainCompanyId,
        ]);
    }

    public function testUploadListRenameDownloadAndDeleteTrainingActionFile(): void
    {
        Storage::fake('local');
        $this->createAuthenticatedUser(1);
        $trainingAction = $this->createTrainingAction(1);

        // Upload
        $uploadedFile = UploadedFile::fake()->create('temario.pdf', 512, 'application/pdf');
        $uploadResponse = $this->postJson("/api/training-actions/{$trainingAction->id}/files", [
            'name' => 'Temario Oficial',
            'file' => $uploadedFile,
        ]);

        $uploadResponse->assertStatus(201);
        $uploadResponse->assertJsonPath('data.file.name', 'Temario Oficial');
        $uploadResponse->assertJsonPath('data.file.original_filename', 'temario.pdf');

        $fileId = $uploadResponse->json('data.file.id');
        $fileRecord = TrainingActionFile::findOrFail($fileId);
        Storage::disk('local')->assertExists($fileRecord->file_path);

        // List
        $listResponse = $this->getJson("/api/training-actions/{$trainingAction->id}/files?perPage=10&page=1");
        $listResponse->assertStatus(200);
        $listResponse->assertJsonPath('data.meta.total', 1);
        $listResponse->assertJsonPath('data.files.0.name', 'Temario Oficial');

        // Rename
        $updateResponse = $this->putJson("/api/training-actions/{$trainingAction->id}/files/{$fileId}", [
            'name' => 'Temario Actualizado',
        ]);
        $updateResponse->assertStatus(200);
        $updateResponse->assertJsonPath('data.file.name', 'Temario Actualizado');

        // Download
        $downloadResponse = $this->get("/api/training-actions/{$trainingAction->id}/files/{$fileId}/download");
        $downloadResponse->assertStatus(200);

        // Delete
        $deleteResponse = $this->deleteJson("/api/training-actions/{$trainingAction->id}/files/{$fileId}");
        $deleteResponse->assertStatus(200);
        $this->assertDatabaseMissing('training_action_files', ['id' => $fileId]);
        Storage::disk('local')->assertMissing($fileRecord->file_path);
    }

    public function testUploadRejectsMissingNameOrUnsupportedExtension(): void
    {
        Storage::fake('local');
        $this->createAuthenticatedUser(1);
        $trainingAction = $this->createTrainingAction(1);

        $badFile = UploadedFile::fake()->create('script.exe', 100, 'application/octet-stream');
        $response = $this->postJson("/api/training-actions/{$trainingAction->id}/files", [
            'name' => '',
            'file' => $badFile,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'file']);
    }
}
