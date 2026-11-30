<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Enums;

enum RentalRoomType: string
{
    case EntirePlace = 'EntirePlace';
    case PrivateRoom = 'PrivateRoom';
    case SharedRoom = 'SharedRoom';
}
