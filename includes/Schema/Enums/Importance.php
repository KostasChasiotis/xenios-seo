<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

enum Importance: string
{
    case Required = 'required';
    case Recommended = 'recommended';
    case Optional = 'optional';
}
