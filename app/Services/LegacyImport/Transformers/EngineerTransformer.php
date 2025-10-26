<?php

namespace App\Services\LegacyImport\Transformers;

class EngineerTransformer
{
    public function fromLegacyUser(array $r): array
    {
        return [
            'name' => $r['usr_name'],
            'username' => $r['usr_phone'],
            'email' => $r['usr_phone'] . '@biolab.local',
            'password' => $r['usr_pass'], // Already hashed
            'is_active' => (bool)$r['status'],
            'type' => 'engineer',
            // 'current_branch_id' => $r['usr_branch'], // سيتم تحديثه لاحقاً
        ];
    }
}
