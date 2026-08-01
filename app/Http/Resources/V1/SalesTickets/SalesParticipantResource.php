<?php

namespace App\Http\Resources\V1\SalesTickets;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Normalized representation of a single Sales Order participant.
 *
 * The wrapped value is a participant descriptor produced by
 * SalesOrder::resolveCreator() / resolveCurrentAssignee() / resolveParticipants().
 *
 * @phpstan-type ParticipantDescriptor array{model: Model, type: string, role: string, stage: ?string, participated_at: mixed}
 */
class SalesParticipantResource extends JsonResource
{
    /**
     * Participant models never expose a uniform `name` column. Sellers,
     * exhibitions, stockers, deliveries and customers are `employable`
     * records whose name lives on the related Employee, while dashboard
     * users and branches carry their own name.
     */
    public static function resolveName(?Model $participant): ?string
    {
        if (! $participant) {
            return null;
        }

        if ($participant instanceof User || $participant instanceof Branch) {
            return $participant->name;
        }

        return $participant->employee?->name;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Model $participant */
        $participant = $this->resource['model'];

        return [
            'id' => $participant->getKey(),
            'name' => self::resolveName($participant),
            'type' => $this->resource['type'],
            'role' => $this->resource['role'],
            'stage' => $this->resource['stage'] ?? null,
            'participated_at' => optional($this->resource['participated_at'] ?? null)?->toIso8601String(),
        ];
    }
}
