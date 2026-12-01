<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

use XeniosSEO\Schema\Schemas\FAQPage;
use XeniosSEO\Schema\Schemas\Event;
use XeniosSEO\Schema\Schemas\EventOffer;
use XeniosSEO\Schema\Schemas\Place;
use XeniosSEO\Schema\Schemas\Performer;
use XeniosSEO\Schema\Schemas\VideoObject;
use XeniosSEO\Schema\Schemas\ProfileEntity;
use XeniosSEO\Schema\Schemas\ProfilePage;
use XeniosSEO\Schema\Schemas\InteractionCounter;
use XeniosSEO\Schema\Schemas\Clip;
use XeniosSEO\Schema\Schemas\BroadcastEvent;
use XeniosSEO\Schema\Schemas\SeekToAction;
use XeniosSEO\Schema\Schemas\VacationRental;
use XeniosSEO\Schema\Schemas\Accommodation;
use XeniosSEO\Schema\Schemas\Occupancy;
use XeniosSEO\Schema\Schemas\FloorSize;
use XeniosSEO\Schema\Schemas\BedDetails;
use XeniosSEO\Schema\Schemas\LocationFeatureSpecification;
use XeniosSEO\Schema\Schemas\RentalReview;
use XeniosSEO\Schema\Schemas\TouristDestination;
use XeniosSEO\Schema\Schemas\Article;
use XeniosSEO\Schema\Schemas\NewsArticle;
use XeniosSEO\Schema\Schemas\LocalBusiness;
use XeniosSEO\Schema\Schemas\TravelAgency;
use XeniosSEO\Schema\Schemas\Restaurant;
use XeniosSEO\Schema\Schemas\LodgingBusiness;
use XeniosSEO\Schema\Schemas\Hotel;
use XeniosSEO\Schema\Schemas\BreadcrumbList;
use XeniosSEO\Schema\Schemas\BreadcrumbItem;
use XeniosSEO\Schema\Schemas\ContactPoint;
use XeniosSEO\Schema\Schemas\QuantitativeValue;
use XeniosSEO\Schema\Schemas\OpeningHoursSpecification;
use XeniosSEO\Schema\Schemas\Author;
use XeniosSEO\Schema\Schemas\Rating;
use XeniosSEO\Schema\Schemas\ReviewedItem;
use XeniosSEO\Schema\Schemas\NestedReview;
use XeniosSEO\Schema\Schemas\Review;
use XeniosSEO\Schema\Schemas\Service;

use XeniosSEO\Schema\Schemas\Question;
use XeniosSEO\Schema\Schemas\Answer;
use XeniosSEO\Schema\Schemas\Brand;
use XeniosSEO\Schema\Schemas\Offer;
use XeniosSEO\Schema\Schemas\AggregateRating;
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
    // Cache class metadata, not schema instances or content. Reevaluate the
    // extension filter and invalidate the index when its result changes.
    private static ?array $filtered = null;
    private static array $classes = [];
    private static array $bySlug = [];
    private static array $referenceCache = [];
    /**
     * Return all registered schema class names.
     *
     * @return array<int, class-string<Schema>>
     */
    public static function all(): array
    {
        $classes = [
            FAQPage::class,
            Event::class,
            EventOffer::class,
            Place::class,
            Performer::class,
            VideoObject::class,
            ProfileEntity::class,
            ProfilePage::class,
            InteractionCounter::class,
            Clip::class,
            BroadcastEvent::class,
            SeekToAction::class,
            VacationRental::class,
            Accommodation::class,
            Occupancy::class,
            FloorSize::class,
            BedDetails::class,
            LocationFeatureSpecification::class,
            RentalReview::class,
            TouristDestination::class,
            Article::class,
            NewsArticle::class,
            LocalBusiness::class,
            TravelAgency::class,
            Restaurant::class,
            LodgingBusiness::class,
            Hotel::class,
            BreadcrumbList::class,
            BreadcrumbItem::class,
            ContactPoint::class,
            QuantitativeValue::class,
            OpeningHoursSpecification::class,
            Author::class,
            Rating::class,
            ReviewedItem::class,
            NestedReview::class,
            Review::class,
            Service::class,

            Question::class,
            Answer::class,
            Product::class,
            Offer::class,
            AggregateRating::class,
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
        $classes = is_array($classes) ? $classes : [];
        if (self::$filtered !== $classes) {
            $valid = array_values(array_filter($classes, static fn($class) => is_string($class) && is_subclass_of($class, Schema::class)));
            $index = [];
            foreach ($valid as $class) { $index[$class::slug()] ??= $class; }
            self::$filtered = $classes;
            self::$classes = $valid;
            self::$bySlug = $index;
            self::$referenceCache = [];
        }
        return self::$classes;
    }

    /** Match a schema or its subtype, including the two explicit union objects. */
    public static function accepts(string $expected, string $actual): bool
    {
        if ($expected === $actual) { return true; }
        // A standalone Review already has its own itemReviewed. Do not reuse it as a nested review of another item.
        if ($expected === NestedReview::slug()) { return false; }
        $base = self::get($expected);
        $candidate = self::get($actual);
        if (! $base || ! $candidate) { return false; }
        // Schema.org brand accepts Brand or Organization (including its subtypes).
        if ($base instanceof Brand) {
            return $candidate instanceof Brand || $candidate instanceof Organization;
        }
        if ($base instanceof \XeniosSEO\Schema\Schemas\Author || $base instanceof ProfileEntity) {
            return $candidate instanceof Person || $candidate instanceof Organization;
        }
        if ($base instanceof Performer) { return $candidate instanceof Person; }
        if ($base instanceof Place) { return $candidate instanceof TouristAttraction || $candidate instanceof TouristDestination || $candidate instanceof LocalBusiness; }
        if ($base instanceof WebPage && $candidate instanceof ProfilePage) { return true; }
        if ($base instanceof \XeniosSEO\Schema\Schemas\ReviewedItem) {
            return $candidate instanceof Organization || \XeniosSEO\Schema\Enums\ReviewedType::tryFrom($candidate::type()) !== null;
        }
        return is_a($candidate, get_class($base));
    }

    public static function referenceSlugs(string $expected): array
    {
        self::all();
        return self::$referenceCache[$expected] ??= array_values(array_map(static fn($class) => $class::slug(), array_filter(self::adminSelectable(), static fn($class) => self::accepts($expected, $class::slug()))));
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
        self::all();
        $class = self::$bySlug[$slug] ?? null;
        return $class !== null ? new $class() : null;
    }
}
