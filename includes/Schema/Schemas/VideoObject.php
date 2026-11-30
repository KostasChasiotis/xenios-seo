<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class VideoObject extends DefinedSchema
{
    public static function slug(): string { return 'video_object'; }
    public static function type(): string { return 'VideoObject'; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Video title', T::Text, I::Required), static::field('thumbnailUrl', 'Thumbnails', T::ImageList, I::Required),
            static::field('uploadDate', 'Upload date', T::DateTime, I::Required), static::field('description', 'Description', T::Text, I::Recommended),
            static::field('contentUrl', 'Video file URL', T::Url, I::Recommended), static::field('embedUrl', 'Video player URL', T::Url, I::Recommended),
            static::child('creator', 'Creator', ProfileEntity::class, I::Recommended), static::child('author', 'Author', ProfileEntity::class, I::Recommended),
            static::field('duration', 'Duration (ISO 8601)', T::Text, I::Recommended), static::field('expires', 'Expiry', T::DateTime, I::Recommended),
            static::child('hasPart', 'Key moments (clips)', Clip::class, I::Recommended, list: true, single: true),
            static::child('potentialAction', 'Seek-to action', SeekToAction::class, I::Recommended),
            static::field('ineligibleRegion', 'Blocked country codes', T::TextList, I::Recommended), static::field('regionsAllowed', 'Allowed country codes', T::TextList, I::Recommended),
            static::child('interactionStatistic', 'Video statistics', InteractionCounter::class, I::Recommended, list: true, single: true),
            static::child('publication', 'Live broadcasts', BroadcastEvent::class, I::Recommended, list: true, single: true),
            static::field('url', 'Watch page URL', T::Url), static::field('transcript', 'Transcript'),
        ];
    }
    public function validate(array $data): array
    {
        $n = new ValueNormalizer(); $errors = [];
        if ($this->cleanText($data['name'] ?? '') === '') { $errors[] = 'VideoObject requires a name.'; }
        if (!$n->normalize($data['thumbnailUrl'] ?? null, 'image_urls')) { $errors[] = 'VideoObject requires a thumbnail.'; }
        if (!$n->normalize($data['uploadDate'] ?? null, 'date_w3c')) { $errors[] = 'VideoObject requires an upload date.'; }
        if (!empty($data['regionsAllowed']) && !empty($data['ineligibleRegion'])) { $errors[] = 'Choose either allowed or blocked video regions, not both.'; }
        return $errors;
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node === null) { return null; }
        if (isset($node['duration']) && !preg_match('/^P(?=\d|T\d)(?:\d+W|(?:\d+D)?(?:T(?=\d)(?:\d+H)?(?:\d+M)?(?:\d+(?:\.\d+)?S)?)?)$/D', $node['duration'])) { unset($node['duration']); }
        foreach (['regionsAllowed','ineligibleRegion'] as $key) {
            if (!isset($node[$key])) { continue; }
            $node[$key] = array_values(array_unique(array_filter(array_map('strtoupper', $node[$key]), static fn($code) => preg_match('/^[A-Z]{2,3}$/D', $code))));
            if (!$node[$key]) { unset($node[$key]); }
        }
        if (isset($node['hasPart'])) {
            $single = !array_is_list($node['hasPart']); $seen = []; $clips = [];
            foreach ($single ? [$node['hasPart']] : $node['hasPart'] as $clip) { $key = (string) $clip['startOffset']; if (!isset($seen[$key])) { $seen[$key] = true; $clips[] = $clip; } }
            $node['hasPart'] = $single ? $clips[0] : $clips;
            // Explicit clips take precedence when both key-moment modes are mapped.
            unset($node['potentialAction']);
        }
        return $node;
    }
}
