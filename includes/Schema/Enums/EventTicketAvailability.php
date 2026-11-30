<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Enums;

enum EventTicketAvailability: string
{
    case InStock = 'https://schema.org/InStock';
    case SoldOut = 'https://schema.org/SoldOut';
    case PreOrder = 'https://schema.org/PreOrder';
}
