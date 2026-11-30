<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\Schema;
use XeniosSEO\Schema\Core\SchemaBlueprint;
use XeniosSEO\Schema\Core\SchemaField;
use XeniosSEO\Schema\Enums\FieldPlacement;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;

/**
 * Defines and assembles a Schema.org Question node for FAQPage.
 */
final class Question extends Schema
{
    public static function slug(): string
    {
        return 'question';
    }

    public static function type(): string
    {
        return 'Question';
    }

    public static function label(): string
    {
        return __('Question', 'xenios-seo');
    }

    public static function isAdminSelectable(): bool
    {
        return false;
    }

    public static function blueprint(): SchemaBlueprint
    {
        return new SchemaBlueprint(
            slug: self::slug(),
            type: self::type(),
            label: self::label(),
            adminSelectable: false,
            fields: [
                new SchemaField(
                    key: 'name',
                    label: __('Question', 'xenios-seo'),
                    type: FieldValueType::Text,
                    google: Importance::Optional,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Primary,
                    description: __('The visible FAQ question text.', 'xenios-seo')
                ),
                new SchemaField(
                    key: 'acceptedAnswer',
                    label: __('Accepted Answer', 'xenios-seo'),
                    type: FieldValueType::Object,
                    google: Importance::Optional,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Primary,
                    schema: Answer::slug(),
                    children: Answer::blueprint()->fields,
                    description: __('The answer associated with this FAQ question.', 'xenios-seo')
                ),
            ]
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int, string>
     */
    public function validate(array $data): array
    {
        $errors = [];

        if ($this->cleanText($data['name'] ?? '') === '') {
            $errors[] = 'Question requires a name.';
        }

        if (empty($data['acceptedAnswer']) || ! is_array($data['acceptedAnswer'])) {
            $errors[] = 'Question requires an acceptedAnswer.';
        } else {
            foreach ((new Answer())->validate($data['acceptedAnswer']) as $error) {
                $errors[] = 'Accepted answer: ' . $error;
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function assemble(array $data): ?array
    {
        if ($this->validate($data) !== []) {
            return null;
        }

        $answer = $this->nested(new Answer(), $data['acceptedAnswer']);

        if ($answer === null) {
            return null;
        }

        return [
            '@type'          => self::type(),
            'name'           => $this->cleanText($data['name']),
            'acceptedAnswer' => $answer,
        ];
    }
}
