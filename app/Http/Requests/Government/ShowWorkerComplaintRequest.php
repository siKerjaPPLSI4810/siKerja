<?php

namespace App\Http\Requests\Government;

use App\Services\WorkerComplaintAccessPolicy;

class ShowWorkerComplaintRequest extends ListWorkerComplaintRequest
{
    protected const CAPABILITY = 'read_detail';

    private int $complaintId;

    public function authorize(WorkerComplaintAccessPolicy $policy): bool
    {
        parent::authorize($policy);

        $this->complaintId = self::parseComplaintId($this->route('complaint'));

        abort_if(array_key_exists('history_page', $this->query())
            && ! in_array('read_history', $this->grant()['capabilities'], true), 403);

        return true;
    }

    public function complaintId(): int
    {
        return $this->complaintId;
    }

    public static function parseComplaintId(mixed $id): int
    {
        $maximum = (string) PHP_INT_MAX;
        abort_unless(is_string($id) && preg_match('/\A[1-9][0-9]*\z/', $id)
            && (strlen($id) < strlen($maximum) || (strlen($id) === strlen($maximum) && strcmp($id, $maximum) <= 0)), 404);

        return (int) $id;
    }

    public function rules(): array
    {
        return ['history_page' => $this->pageRules(10000)];
    }
}
