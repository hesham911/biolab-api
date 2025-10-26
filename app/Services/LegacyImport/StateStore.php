<?php

namespace App\Services\LegacyImport;

use Illuminate\Support\Facades\DB;

class StateStore
{
    /**
     * Save or update import state for a section
     */
    public function saveState(string $section, int $lastLegacyId, ?array $idMap = null): void
    {
        DB::table('import_state')->updateOrInsert(
            ['section' => $section],
            [
                'last_legacy_id' => $lastLegacyId,
                'id_map' => $idMap ? json_encode($idMap) : null,
                'updated_at' => now(),
                'created_at' => DB::raw('COALESCE(created_at, NOW())'),
            ]
        );
    }

    /**
     * Get import state for a section
     */
    public function getState(string $section): ?object
    {
        $row = DB::table('import_state')
            ->where('section', $section)
            ->first();

        if ($row && $row->id_map) {
            $row->id_map = json_decode($row->id_map, true);
        }

        return $row;
    }

    /**
     * Get last legacy ID processed for a section
     */
    public function getLastLegacyId(string $section): int
    {
        $state = $this->getState($section);
        return $state->last_legacy_id ?? 0;
    }

    /**
     * Save ID mapping (legacy_id => new_id) for a section
     */
    public function saveMap(string $section, array $map): void
    {
        $existing = $this->getState($section);
        $existingMap = $existing && $existing->id_map ? $existing->id_map : [];
        
        // Use + operator instead of array_merge to preserve numeric keys
        $mergedMap = $map + $existingMap;

        DB::table('import_state')->updateOrInsert(
            ['section' => $section],
            [
                // Use JSON_FORCE_OBJECT to preserve numeric keys as strings
                'id_map' => json_encode($mergedMap, JSON_FORCE_OBJECT),
                'updated_at' => now(),
                'created_at' => DB::raw('COALESCE(created_at, NOW())'),
            ]
        );
    }

    /**
     * Get ID map for a section
     */
    public function getMap(string $section): array
    {
        $state = $this->getState($section);
        return $state && $state->id_map ? $state->id_map : [];
    }

    /**
     * Clear all import state (for fresh start)
     */
    public function clearAll(): void
    {
        DB::table('import_state')->truncate();
    }

    /**
     * Clear state for a specific section
     */
    public function clearSection(string $section): void
    {
        DB::table('import_state')->where('section', $section)->delete();
    }
}

