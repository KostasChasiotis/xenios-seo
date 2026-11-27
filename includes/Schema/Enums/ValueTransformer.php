<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Enums;

/**
 * Defines supported value transformers for mapping output.
 *
 * Source resolvers retrieve raw values. Transformers normalize those values
 * into schema-ready shapes.
 */
enum ValueTransformer: string
{
	case None = 'none';
	case Text = 'text';
	case CleanHtml = 'clean_html';
	case Number = 'number';
	case Integer = 'integer';
	case Boolean = 'boolean';
	case Url = 'url';
	case ImageUrl = 'image_url';
	case ImageUrls = 'image_urls';
	case PostUrl = 'post_url';
	case PostTitle = 'post_title';
	case Date = 'date';
	case DateW3C = 'date_w3c';
	case Time = 'time';
	case Currency = 'currency';
	case Price = 'price';
}
