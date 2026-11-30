<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Enums;

enum EventAttendanceMode: string
{
    case OfflineEventAttendanceMode = 'https://schema.org/OfflineEventAttendanceMode';
    case OnlineEventAttendanceMode = 'https://schema.org/OnlineEventAttendanceMode';
    case MixedEventAttendanceMode = 'https://schema.org/MixedEventAttendanceMode';
}
