<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

enum FieldPlacement: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';
}
