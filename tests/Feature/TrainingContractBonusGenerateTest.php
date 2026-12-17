<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\TrainingContractBonusController;
use App\Models\TrainingContract;
use App\Models\TrainingContractBonus;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TrainingContractBonusGenerateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('main_companies', function (Blueprint $table) {
            $table->increments('id');
            $table->string('url')->nullable();
        });

        DB::table('main_companies')->insert([
            'id' => 1,
            'url' => 'https://zona.academypro.app',
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('main_company_id')->nullable();
            $table->timestamps();
        });

        $user = User::forceCreate([
            'id' => 1,
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'secret',
            'main_company_id' => 1,
        ]);
        $this->actingAs($user);

        Schema::create('training_contracts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('main_company_id')->nullable();
            $table->unsignedInteger('company_id')->nullable();
            $table->unsignedInteger('student_id')->nullable();
            $table->unsignedInteger('original_training_contract_id')->nullable();
            $table->unsignedInteger('previous_training_contract_id')->nullable();
            $table->unsignedInteger('extension_sequence')->default(0);
            $table->string('beginning')->nullable();
            $table->string('end')->nullable();
            $table->float('bonus_hours_first_year')->default(0);
            $table->float('bonus_hours_second_year')->default(0);
            $table->boolean('external_second_year')->default(false);
            $table->timestamps();
        });

        Schema::create('training_contract_bonuses', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('training_contract_id');
            $table->unsignedInteger('main_company_id')->nullable();
            $table->integer('year');
            $table->integer('month');
            $table->date('start')->nullable();
            $table->date('end')->nullable();
            $table->float('amount')->default(0);
            $table->float('hours')->default(0);
            $table->boolean('invoiced')->default(false);
            $table->timestamps();
        });
    }

    private function runGenerate(int $contractId): void
    {
        $request = Request::create("/api/training-contracts/{$contractId}/bonuses/generate", 'POST');

        app(TrainingContractBonusController::class)->generate($contractId, $request);
    }

    public function test_second_year_renewal_ignores_historical_first_year_bonus_hours(): void
    {
        $original = TrainingContract::create([
            'main_company_id' => 1,
            'company_id' => 10,
            'student_id' => 20,
            'beginning' => '2025-12-01',
            'end' => '2026-11-30',
            'bonus_hours_first_year' => 624,
            'bonus_hours_second_year' => 0,
        ]);

        $renewal = TrainingContract::create([
            'main_company_id' => 1,
            'company_id' => 10,
            'student_id' => 20,
            'original_training_contract_id' => $original->id,
            'previous_training_contract_id' => $original->id,
            'extension_sequence' => 1,
            'beginning' => '2026-12-01',
            'end' => '2027-05-31',
            'bonus_hours_first_year' => 624,
            'bonus_hours_second_year' => 135,
            'external_second_year' => false,
        ]);

        $this->runGenerate($renewal->id);

        $bonuses = TrainingContractBonus::where('training_contract_id', $renewal->id)
            ->orderBy('year')
            ->orderBy('month')
            ->get();

        $this->assertCount(6, $bonuses);
        // 135 * 5 / 12 = 56.25 -> rounded to nearest 5 = 55 (not 624 * 5 / 12 = 260)
        foreach ($bonuses as $bonus) {
            $this->assertEquals(55, (float) $bonus->amount);
        }
    }

    public function test_external_second_year_uses_second_year_bonus_hours(): void
    {
        $contract = TrainingContract::create([
            'main_company_id' => 1,
            'company_id' => 10,
            'student_id' => 21,
            'beginning' => '2026-01-01',
            'end' => '2026-03-31',
            'bonus_hours_first_year' => 600,
            'bonus_hours_second_year' => 240,
            'external_second_year' => true,
        ]);

        $this->runGenerate($contract->id);

        $bonuses = TrainingContractBonus::where('training_contract_id', $contract->id)->get();
        $this->assertCount(3, $bonuses);
        // 240 * 5 / 12 = 100 (not 600 * 5 / 12 = 250)
        foreach ($bonuses as $bonus) {
            $this->assertEquals(100, (float) $bonus->amount);
        }
    }

    public function test_initial_contract_uses_first_year_then_second_year_across_anniversary(): void
    {
        $contract = TrainingContract::create([
            'main_company_id' => 1,
            'company_id' => 10,
            'student_id' => 22,
            'beginning' => '2025-01-01',
            'end' => '2026-02-28',
            'bonus_hours_first_year' => 600,
            'bonus_hours_second_year' => 240,
            'external_second_year' => false,
        ]);

        $this->runGenerate($contract->id);

        $december2025 = TrainingContractBonus::where('training_contract_id', $contract->id)
            ->where('year', 2025)
            ->where('month', 12)
            ->firstOrFail();
        $january2026 = TrainingContractBonus::where('training_contract_id', $contract->id)
            ->where('year', 2026)
            ->where('month', 1)
            ->firstOrFail();

        // 2025-12 is 1st year: 600 * 5 / 12 = 250
        $this->assertEquals(250, (float) $december2025->amount);
        // 2026-01 is 2nd year: 240 * 5 / 12 = 100
        $this->assertEquals(100, (float) $january2026->amount);
    }
}
