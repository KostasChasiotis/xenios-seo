<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

use XeniosSEO\Schema\Schemas\FAQPage;
use XeniosSEO\Schema\Schemas\Question;
use XeniosSEO\Schema\Schemas\Answer;
use XeniosSEO\Schema\Schemas\Brand;
use XeniosSEO\Schema\Schemas\Offer;
use XeniosSEO\Schema\Schemas\Organization;
use XeniosSEO\Schema\Schemas\Product;
use XeniosSEO\Schema\Schemas\BlogPosting;
use XeniosSEO\Schema\Schemas\GeoCoordinates;
use XeniosSEO\Schema\Schemas\Person;
use XeniosSEO\Schema\Schemas\PostalAddress;
use XeniosSEO\Schema\Schemas\WebPage;
use XeniosSEO\Schema\Schemas\ItemList;
use XeniosSEO\Schema\Schemas\ListItem;
use XeniosSEO\Schema\Schemas\TouristAttraction;
use XeniosSEO\Schema\Schemas\TouristTrip;
use XeniosSEO\Schema\Schemas\WebSite;
use XeniosSEO\Schema\Schemas\CollectionPage;

/**
 * Central registry for all schema classes.
 *
 * This keeps schema discovery in one place and allows the schema manager
 * to dynamically determine which schemas are selectable in the admin UI.
 */
final class SchemaRegistry
{
    /**
     * Return all registered schema class names.
     *
     * @return array<int, class-string<Schema>>
     */
    public static function all(): array
    {
        $classes = [
            FAQPage::class,
            Question::class,
            Answer::class,
            Product::class,
            Offer::class,
            Organization::class,
            Brand::class,
            BlogPosting::class,
            Person::class,
            WebPage::class,
            PostalAddress::class,
            GeoCoordinates::class,
            TouristAttraction::class,
            ItemList::class,
            ListItem::class,
            TouristTrip::class,
            WebSite::class,
            CollectionPage::class,
        ];
        $classes = apply_filters('xseo_schema_classes', $classes);
        return array_values(array_filter(is_array($classes) ? $classes : [], static fn($class) => is_string($class) && is_subclass_of($class, Schema::class)));
    }

    /**
     * Return admin-selectable schema class names only.
     *
     * @return array<int, class-string<Schema>>
     */
    public static function adminSelectable(): array
    {
        return array_values(
            array_filter(
                self::all(),
                static fn(string $class): bool => $class::isAdminSelectable()
            )
        );
    }

    /**
     * Return schema labels keyed by slug for admin UI usage.
     *
     * @return array<string, string>
     */
    public static function selectableLabels(): array
    {
        $labels = [];

        foreach (self::adminSelectable() as $class) {
            $labels[$class::slug()] = $class::label();
        }

        return $labels;
    }

    /**
     * Return schema instances keyed by slug.
     *
     * @return array<string, Schema>
     */
    public static function builders(): array
    {
        $builders = [];

        foreach (self::all() as $class) {
            $instance = new $class();
            $builders[$class::slug()] = $instance;
        }

        return $builders;
    }

    /**
     * Return a schema instance by slug.
     *
     * @param string $slug
     * @return Schema|null
     */
    public static function get(string $slug): ?Schema
    {
        foreach (self::all() as $class) {
            if ($class::slug() === $slug) {
                return new $class();
            }
        }

        return null;
    }
}
