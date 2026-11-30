<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

enum FieldValueType: string
{
    case Text = 'text';
    case TextList = 'text_list';
    case Number = 'number';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case TextOrBoolean = 'text_or_boolean';
    case Url = 'url';
    case UrlList = 'url_list';
    case Date = 'date';
    case DateTime = 'datetime';
    case Time = 'time';
    case Image = 'image';
    case ImageList = 'image_list';
    case Object = 'object';
    case ObjectList = 'object_list';
}
