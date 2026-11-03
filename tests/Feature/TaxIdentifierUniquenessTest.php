<?php

namespace Tests\Feature;

use App\Http\Requests\CompanyRequests;
use App\Http\Requests\StudentRequests;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class TaxIdentifierUniquenessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('main_company_id');
        });
        DB::table('users')->insert(['id' => 1, 'main_company_id' => 10]);
        Auth::shouldReceive('id')->andReturn(1);
        foreach (['companies' => 'nif', 'students' => 'dni'] as $tableName => $column) {
            Schema::create($tableName, function (Blueprint $table) use ($column) {
                $table->increments('id');
                $table->integer('main_company_id');
                $table->string($column);
            });
        }
    }

    public function cases(): array
    {
        $cases = [];
        foreach (['companies' => [CompanyRequests::class, 'nif'], 'students' => [StudentRequests::class, 'dni']] as $table => [$request, $field]) {
            foreach ([
                'duplicate' => ['B12345678', null, 10, false],
                'formatted duplicate' => [' b-12.345 678 ', null, 10, false],
                'other tenant' => ['B12345678', null, 20, true],
                'own document' => ['B12345678', 1, 10, true],
                'edit into duplicate' => ['B12345678', 2, 10, false],
                'new document' => ['A87654321', null, 10, true],
                'missing document' => ['', null, 10, false],
                'empty formatted document' => [' - . ', null, 10, false],
            ] as $name => $arguments) {
                $cases[$table . ': ' . $name] = array_merge([$table, $request, $field], $arguments);
            }
        }
        return $cases;
    }

    /** @dataProvider cases */
    public function test_document_validation(string $table, string $class, string $field, string $value, ?int $id, int $tenant, bool $valid): void
    {
        DB::table($table)->insert(['id' => 1, 'main_company_id' => $tenant, $field => 'b-12.345 678']);
        $request = $class::create('/records' . ($id ? '/' . $id : ''), $id ? 'PUT' : 'POST');
        $route = new Route($id ? 'PUT' : 'POST', $id ? 'records/{id}' : 'records', function () {});
        $route->bind($request);
        $request->setRouteResolver(function () use ($route) { return $route; });
        // An untrusted tenant in the payload must not change the validation scope.
        $request->merge(['main_company_id' => 999]);
        $validator = Validator::make([$field => $value], [$field => $request->rules()[$field]]);

        $this->assertSame($valid, $validator->passes());
        if (!$valid && $value !== '') {
            $this->assertStringContainsString('Ya existe', $validator->errors()->first($field));
        }
    }

    public function test_new_company_keeps_its_tenant_and_is_detected_as_duplicate(): void
    {
        $data = array_fill_keys([
            'name', 'company_type_id', 'company_activity_id', 'email', 'telephone',
            'legal_representative', 'dni_legal_representative', 'quote', 'cnae_id',
            'average_template', 'iban', 'sepa', 'b2b', 'address', 'post_code',
            'province_id', 'population', 'advisor_id', 'collaborator_id', 'active',
            'potential', 'regimen', 'population_code', 'agreement',
        ], null);
        Schema::table('companies', function (Blueprint $table) use ($data) {
            foreach (array_keys($data) as $column) {
                $table->string($column)->nullable();
            }
        });
        $company = app(\App\Services\CompanyService::class)->create(array_merge($data, [
            'name' => 'Empresa', 'nif' => 'B12345678', 'main_company_id' => 10,
        ]));
        $this->assertEquals(10, $company->fresh()->main_company_id);
        $request = CompanyRequests::create('/companies', 'POST');
        $validator = Validator::make(['nif' => 'B12345678'], ['nif' => $request->rules()['nif']]);
        $this->assertFalse($validator->passes());
    }
}
