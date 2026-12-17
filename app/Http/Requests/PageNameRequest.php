<?php

namespace App\Http\Requests;

use App\Models\Page;
use App\Rules\NotReservedPageName;
use App\Rules\UniquePageName;
use Illuminate\Foundation\Http\FormRequest;

class PageNameRequest extends FormRequest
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
        // Set on the rename route only; a new page has no row to leave out.
        $page = $this->route('page');

        return [
            'name' => [
                'required',
                'max:255',
                'regex:/^([A-Za-z0-9\_\-\.]*)$/',
                new UniquePageName($page instanceof Page ? $page : null),
                new NotReservedPageName,
            ],
        ];
    }
}
