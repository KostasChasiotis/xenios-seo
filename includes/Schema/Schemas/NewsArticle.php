<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

final class NewsArticle extends Article
{
    public static function slug(): string { return 'news_article'; }
    public static function type(): string { return 'NewsArticle'; }
}
