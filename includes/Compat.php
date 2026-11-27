<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Compat
{
    /** Known SEO providers take precedence over Xenios output. */
    public static function conflicting_seo_active(): bool
    {
        return defined('WPSEO_VERSION') || class_exists('WPSEO_Frontend')
            || defined('RANK_MATH_VERSION') || class_exists('RankMath')
            || defined('SEOPRESS_VERSION') || class_exists('SEOPRESS_Core')
            || defined('AIOSEO_VERSION') || class_exists('AIOSEO\\Support\\Helpers')
            || defined('THE_SEO_FRAMEWORK_VERSION') || defined('SEOPRESS_PRO_VERSION');
    }
}
