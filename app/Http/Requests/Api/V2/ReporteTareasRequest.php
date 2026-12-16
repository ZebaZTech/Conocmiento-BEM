<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\Api\V1\IndexTareaRequest as IndexTareaRequestV1;

class ReporteTareasRequest extends IndexTareaRequestV1
{
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['per_page']);

        return $rules;
    }
}
