<?php

namespace App\Http\Requests;

use App\Helpers\GeneralHelpers;
use App\Rules\UniqueTaxIdentifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class StudentRequests extends FormRequest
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
            'name' => 'required|string',
            'surname' => 'required|string',
            'dni' => ['bail', 'required', 'string', new UniqueTaxIdentifier(
                'students', 'dni',
                GeneralHelpers::urlObtainCompanyId($this->header('origin'), Auth::id()),
                $this->route('id')
            )],
            'telephone' => 'required|string',
            'email' => 'email|required',
            'company_id' => 'nullable|exists:companies,id',
            'user' => 'required|string',
            'password' => 'required|string',
            'level_study_id' => 'nullable|exists:level_studies,id',
            'disabled' => 'required|numeric',
            'active' => 'required|numeric'
        ];
    }
}
