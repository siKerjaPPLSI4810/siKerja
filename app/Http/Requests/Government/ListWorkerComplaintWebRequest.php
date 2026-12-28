<?php

namespace App\Http\Requests\Government;

class ListWorkerComplaintWebRequest extends ListWorkerComplaintRequest
{
    public function validationData(): array
    {
        $input = parent::validationData();
        foreach (['status', 'complaint_type'] as $field) {
            if (array_key_exists($field, $input) && in_array($input[$field], ['', null], true)) {
                unset($input[$field]);
            }
        }

        return $input;
    }
}
