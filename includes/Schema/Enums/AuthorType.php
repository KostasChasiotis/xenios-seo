<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

enum AuthorType: string
{
    case Person = 'Person';
    case Organization = 'Organization';
}
