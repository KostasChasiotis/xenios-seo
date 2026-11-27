<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

enum FieldValueType: string
{
    case Text = 'text';
    case Number = 'number';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Url = 'url';
    case UrlList = 'url_list';
    case Date = 'date';
    case Time = 'time';
    case Image = 'image';
    case ImageList = 'image_list';
    case Object = 'object';
    case ObjectList = 'object_list';
}
