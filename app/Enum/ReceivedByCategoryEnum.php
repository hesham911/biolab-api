<?php

namespace App\Enum;

/**
 * Stable, environment-independent codes stored in `received_by_options.code`.
 * Report queries resolve these codes to option IDs at runtime instead of
 * hardcoding numeric IDs or relying on mutable labels.
 */
enum ReceivedByCategoryEnum: string
{
    case EmergencyCall = 'emergency_call';
    case Installation = 'installation';
    case Ppm = 'ppm';
    case Workshop = 'workshop';
    case OnCall = 'on_call';
}
