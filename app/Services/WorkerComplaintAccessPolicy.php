<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use UnexpectedValueException;

class WorkerComplaintAccessPolicy
{
    private const CAPABILITIES = [
        'read_list', 'read_detail', 'read_description', 'read_reporter_identity',
        'read_history', 'read_history_notes', 'download_evidence', 'add_note', 'change_status',
    ];

    private const SCOPES = ['company_ids', 'complaint_ids'];
    private const MAX_SCOPE_IDS = 500;

    public function grant(User $actor): ?array
    {
        if (Gate::forUser($actor)->denies('access-government')) {
            return null;
        }

        return [
            'capabilities' => self::CAPABILITIES,
            'company_ids' => CompanyProfile::query()->orderBy('id')->limit(self::MAX_SCOPE_IDS)->pluck('id')->all(),
        ];
    }

    final public function authorize(User $actor, string $capability): array
    {
        abort_unless(config('worker_complaint_monitoring.enabled') === true, 503);

        $grant = $this->grant($actor);
        abort_if($grant === null, 403);

        $capabilities = $grant['capabilities'] ?? null;
        $scopes = array_intersect_key($grant, array_flip(self::SCOPES));
        if (! is_array($capabilities) || ! array_is_list($capabilities)
            || $scopes === [] || array_diff_key($grant, $scopes, ['capabilities' => true]) !== []) {
            throw new UnexpectedValueException('Invalid worker complaint grant.');
        }

        foreach ($capabilities as $value) {
            if (! in_array($value, self::CAPABILITIES, true)) {
                throw new UnexpectedValueException('Invalid worker complaint capability.');
            }
        }

        foreach ($scopes as $name => $ids) {
            if (! is_array($ids) || ! array_is_list($ids) || count($ids) > 1000) {
                throw new UnexpectedValueException('Invalid worker complaint scope.');
            }
            foreach ($ids as $id) {
                if (! is_int($id) || $id < 1) {
                    throw new UnexpectedValueException('Invalid worker complaint scope identifier.');
                }
            }

            $scopes[$name] = array_values(array_unique($ids));
            if (count($scopes[$name]) > self::MAX_SCOPE_IDS) {
                throw new UnexpectedValueException('Worker complaint scope exceeds the limit.');
            }
        }

        abort_if(in_array([], $scopes, true) || ! in_array($capability, $capabilities, true), 403);

        return ['capabilities' => array_values(array_unique($capabilities))] + $scopes;
    }
}
