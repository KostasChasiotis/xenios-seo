<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

final class BlogPosting extends Article
{
    public static function slug(): string { return 'blog_posting'; }
    public static function type(): string { return 'BlogPosting'; }
}
