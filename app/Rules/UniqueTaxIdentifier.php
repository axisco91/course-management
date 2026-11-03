<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\DB;

class UniqueTaxIdentifier implements Rule
{
    private $table;
    private $column;
    private $mainCompanyId;
    private $ignoreId;

    public function __construct(string $table, string $column, ?int $mainCompanyId, $ignoreId = null)
    {
        $this->table = $table;
        $this->column = $column;
        $this->mainCompanyId = $mainCompanyId;
        $this->ignoreId = $ignoreId;
    }

    public static function normalize(string $value): string
    {
        return strtoupper(str_replace([' ', '-', '.', "\t", "\r", "\n"], '', $value));
    }

    public function passes($attribute, $value)
    {
        if (!is_string($value) || self::normalize($value) === '') {
            return false;
        }

        $query = DB::table($this->table)->where('main_company_id', $this->mainCompanyId);
        $column = DB::connection()->getQueryGrammar()->wrap($this->column);
        foreach ([' ', '-', '.', "\t", "\r", "\n"] as $character) {
            $column = "REPLACE($column, '" . $character . "', '')";
        }
        $query->whereRaw("UPPER($column) = ?", [self::normalize($value)]);

        if ($this->ignoreId !== null) {
            $query->where('id', '!=', $this->ignoreId);
        }

        return !$query->exists();
    }

    public function message()
    {
        return $this->table === 'companies'
            ? 'Ya existe una empresa con este NIF/CIF.'
            : 'Ya existe un alumno con este NIF/NIE.';
    }
}
