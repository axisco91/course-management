<?php

namespace App\Http\Requests;

use App\Helpers\GeneralHelpers;
use App\Rules\UniqueTaxIdentifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class CompanyRequests extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }



    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {

        return [
            'nif' => ['bail', 'required', 'string', new UniqueTaxIdentifier(
                'companies', 'nif',
                GeneralHelpers::urlObtainCompanyId($this->header('origin'), Auth::id()),
                $this->route('id')
            )],
            'name' => 'required|string',
            'province_id' => 'required|exists:provinces,id',
        ];
    }
}
